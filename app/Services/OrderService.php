<?php

namespace App\Services;

use App\Models\CafeOrder;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function create(User $actor, array $requestedItems, string $paymentMethod, ?int $tableNumber = null): CafeOrder
    {
        if (! in_array($actor->role, ['cashier', 'customer'], true)) {
            abort(403);
        }

        return DB::transaction(function () use ($actor, $requestedItems, $paymentMethod, $tableNumber) {
            if ($actor->role === 'customer') {
                User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

                if (CafeOrder::query()->where('customer_id', $actor->id)->where('status', 'Baru')->exists()) {
                    throw ValidationException::withMessages([
                        'order' => 'Anda masih memiliki pesanan berstatus Baru.',
                    ]);
                }
            }

            $quantities = collect($requestedItems)
                ->mapWithKeys(fn ($quantity, $menuId) => [(int) $menuId => (int) $quantity])
                ->filter(fn ($quantity) => $quantity > 0);

            if ($quantities->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Pilih setidaknya satu menu.']);
            }

            $menus = Menu::query()
                ->with('ingredients')
                ->whereIn('id', $quantities->keys())
                ->get()
                ->keyBy('id');

            if ($menus->count() !== $quantities->count()) {
                throw ValidationException::withMessages(['items' => 'Salah satu menu tidak ditemukan.']);
            }

            $usage = [];
            $subtotal = 0;

            foreach ($quantities as $menuId => $quantity) {
                $menu = $menus->get($menuId);

                if (! $menu->is_active || $menu->ingredients->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => "{$menu->name} tidak aktif atau belum memiliki resep.",
                    ]);
                }

                $subtotal += (float) $menu->price * $quantity;

                foreach ($menu->ingredients as $ingredient) {
                    $usage[$ingredient->id] = ($usage[$ingredient->id] ?? 0)
                        + (float) $ingredient->pivot->quantity * $quantity;
                }
            }

            $ingredients = Ingredient::query()
                ->whereIn('id', array_keys($usage))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $shortages = [];

            foreach ($usage as $ingredientId => $required) {
                $ingredient = $ingredients->get($ingredientId);

                if (! $ingredient || (float) $ingredient->stock < $required) {
                    $shortages[] = sprintf(
                        '%s (perlu %s %s, tersedia %s %s)',
                        $ingredient?->name ?? 'Bahan tidak diketahui',
                        rtrim(rtrim(number_format($required, 3, ',', '.'), '0'), ','),
                        $ingredient?->base_unit ?? '',
                        $ingredient?->stock ?? '0',
                        $ingredient?->base_unit ?? ''
                    );
                }
            }

            if ($shortages !== []) {
                throw ValidationException::withMessages([
                    'items' => 'Stok tidak cukup: '.implode('; ', $shortages).'.',
                ]);
            }

            $service = round($subtotal * 0.05, 2);
            $tax = round(($subtotal + $service) * 0.10, 2);
            $order = CafeOrder::query()->create([
                'cashier_id' => $actor->role === 'cashier' ? $actor->id : null,
                'customer_id' => $actor->role === 'customer' ? $actor->id : null,
                'table_number' => $tableNumber,
                'payment_method' => $paymentMethod,
                'status' => 'Baru',
                'subtotal' => $subtotal,
                'service_charge' => $service,
                'tax' => $tax,
                'total' => $subtotal + $service + $tax,
            ]);

            foreach ($quantities as $menuId => $quantity) {
                $menu = $menus->get($menuId);
                $order->items()->create([
                    'menu_id' => $menu->id,
                    'menu_name' => $menu->name,
                    'quantity' => $quantity,
                    'unit_price' => $menu->price,
                    'line_total' => (float) $menu->price * $quantity,
                ]);
            }

            foreach ($usage as $ingredientId => $required) {
                $ingredient = $ingredients->get($ingredientId);
                $ingredient->decrement('stock', $required);
                $order->ingredientUsages()->create([
                    'ingredient_id' => $ingredient->id,
                    'ingredient_name' => $ingredient->name,
                    'quantity' => $required,
                ]);
            }

            return $order->load('items');
        });
    }

    public function updateStatus(CafeOrder $order, string $status): void
    {
        $next = ['Baru' => 'Diproses', 'Diproses' => 'Selesai'];

        if (($next[$order->status] ?? null) !== $status) {
            throw ValidationException::withMessages([
                'status' => 'Status pesanan hanya dapat berubah Baru → Diproses → Selesai.',
            ]);
        }

        $order->update(['status' => $status]);
    }

    public function cancel(CafeOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $lockedOrder = CafeOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== 'Baru') {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan hanya dapat dibatalkan saat statusnya Baru.',
                ]);
            }

            $usages = $lockedOrder->ingredientUsages()->with('ingredient')->get();

            foreach ($usages as $usage) {
                if ($usage->ingredient) {
                    $usage->ingredient->increment('stock', $usage->quantity);
                }
            }

            $lockedOrder->update(['status' => 'Dibatalkan']);
        });
    }
}
