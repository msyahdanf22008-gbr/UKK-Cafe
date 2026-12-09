<?php

namespace App\Http\Controllers;

use App\Models\CafeOrder;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\StockPurchase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ManagerController extends Controller
{
    public function index(Request $request): View
    {
        $ingredients = Ingredient::query()->orderBy('name')->get();
        $menus = Menu::query()->with('ingredients')->orderBy('name')->get();
        $purchases = StockPurchase::query()->with('ingredient')->latest('purchased_on')->limit(10)->get();
        $start = $request->date('start')?->startOfDay() ?? now()->startOfMonth();
        $end = $request->date('end')?->endOfDay() ?? now()->endOfDay();
        $orders = CafeOrder::query()
            ->whereNotIn('status', ['Dibatalkan'])
            ->whereBetween('created_at', [$start, $end])
            ->with('items')
            ->get();
        $sales = $orders->flatMap(fn (CafeOrder $order) => $order->items)
            ->groupBy('menu_name')
            ->map(fn ($items) => [
                'quantity' => $items->sum('quantity'),
                'revenue' => $items->sum('line_total'),
            ])
            ->sortByDesc('quantity');
        $lowStock = $ingredients->filter(fn (Ingredient $ingredient) => (float) $ingredient->stock <= (float) $ingredient->minimum_stock);
        $lastPriceUpdate = $ingredients->max('price_updated_at');

        return view('manager.index', compact(
            'ingredients', 'menus', 'purchases', 'start', 'end', 'sales', 'lowStock', 'lastPriceUpdate'
        ));
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_unit' => ['required', 'in:g,ml,pcs'],
            'stock' => ['required', 'numeric', 'min:0'],
            'minimum_stock' => ['required', 'numeric', 'min:0'],
            'price_per_unit' => ['required', 'numeric', 'min:0'],
        ]);
        $data['name'] = trim($data['name']);
        $this->ensureUniqueIngredientName($data['name']);
        $data['price_updated_at'] = now();
        Ingredient::query()->create($data);

        return back()->with('success', 'Bahan berhasil ditambahkan.');
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_unit' => ['required', 'in:g,ml,pcs'],
            'minimum_stock' => ['required', 'numeric', 'min:0'],
            'price_per_unit' => ['required', 'numeric', 'min:0'],
        ]);
        $data['name'] = trim($data['name']);
        $this->ensureUniqueIngredientName($data['name'], $ingredient->id);
        $ingredient->update($data);

        return back()->with('success', 'Bahan berhasil diperbarui.');
    }

    public function deleteIngredient(Ingredient $ingredient): RedirectResponse
    {
        if ($ingredient->menus()->exists() || $ingredient->purchases()->exists()
            || DB::table('order_ingredient_usages')->where('ingredient_id', $ingredient->id)->exists()) {
            throw ValidationException::withMessages([
                'ingredient' => 'Bahan sudah digunakan; hapus atau ganti resep dan riwayat terkait terlebih dahulu.',
            ]);
        }

        $ingredient->delete();

        return back()->with('success', 'Bahan berhasil dihapus.');
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $data = $this->validatedMenu($request);
        $menu = Menu::query()->create([
            'name' => trim($data['name']),
            'category' => $data['category'],
            'price' => $data['price'],
            'is_active' => $request->boolean('is_active'),
        ]);
        $this->syncRecipe($menu, $data['ingredients']);

        return back()->with('success', 'Menu dan resep berhasil ditambahkan.');
    }

    public function updateMenu(Request $request, Menu $menu): RedirectResponse
    {
        $data = $this->validatedMenu($request, $menu);
        $menu->update([
            'name' => trim($data['name']),
            'category' => $data['category'],
            'price' => $data['price'],
            'is_active' => $request->boolean('is_active'),
        ]);
        $this->syncRecipe($menu, $data['ingredients']);

        return back()->with('success', 'Menu dan resep berhasil diperbarui.');
    }

    public function storePurchase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'purchased_on' => ['required', 'date'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        DB::transaction(function () use ($data) {
            $ingredient = Ingredient::query()->whereKey($data['ingredient_id'])->lockForUpdate()->firstOrFail();
            StockPurchase::query()->create($data);
            $ingredient->increment('stock', $data['quantity']);
        });

        return back()->with('success', 'Stok masuk berhasil dicatat.');
    }

    public function refreshSupplierPrices(): RedirectResponse
    {
        $url = config('cafe.supplier_url');
        $apiKey = config('cafe.supplier_api_key');
        $header = config('cafe.supplier_api_key_header');

        if (! $url || ! $apiKey) {
            return back()->with('error', 'Supplier belum dikonfigurasi. Harga tersimpan tetap digunakan.');
        }

        try {
            $response = Http::withHeaders([$header => $apiKey])
                ->acceptJson()
                ->timeout(8)
                ->get(rtrim($url, '/').'/harga-bahan')
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Gagal memperbarui harga Supplier; memakai harga tersimpan.', [
                'message' => $exception->getMessage(),
            ]);

            return back()->with('error', 'Supplier tidak dapat dihubungi. Harga terakhir yang tersimpan tetap digunakan.');
        }

        $validated = Validator::make($response->json() ?? [], [
            'diperbarui' => ['required', 'date'],
            'data' => ['required', 'array', 'min:1'],
            'data.*.kode' => ['nullable', 'string'],
            'data.*.nama' => ['required', 'string'],
            'data.*.satuan_dasar' => ['required', 'in:g,ml,pcs'],
            'data.*.harga_per_satuan' => ['required', 'numeric', 'min:0'],
        ])->validate();

        $updated = 0;
        foreach ($validated['data'] as $row) {
            $ingredient = Ingredient::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($row['nama']))])
                ->where('base_unit', $row['satuan_dasar'])
                ->first();

            if ($ingredient) {
                $ingredient->update([
                    'price_per_unit' => $row['harga_per_satuan'],
                    'price_updated_at' => $validated['diperbarui'],
                ]);
                $updated++;
            }
        }

        return back()->with('success', "Harga Supplier diperbarui untuk {$updated} bahan.");
    }

    private function validatedMenu(Request $request, ?Menu $menu = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:60'],
            'price' => ['required', 'numeric', 'min:0'],
            'ingredients' => ['required', 'array', 'min:1'],
            'ingredients.*.ingredient_id' => ['required', 'distinct', 'exists:ingredients,id'],
            'ingredients.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        $duplicate = Menu::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($data['name']))])
            ->when($menu, fn ($query) => $query->whereKeyNot($menu->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'Nama menu sudah digunakan.']);
        }

        return $data;
    }

    private function syncRecipe(Menu $menu, array $ingredients): void
    {
        $recipe = collect($ingredients)->mapWithKeys(
            fn (array $row) => [(int) $row['ingredient_id'] => ['quantity' => $row['quantity']]]
        );
        $menu->ingredients()->sync($recipe);
    }

    private function ensureUniqueIngredientName(string $name, ?int $exceptId = null): void
    {
        $exists = Ingredient::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Nama bahan sudah digunakan.']);
        }
    }
}
