<?php

namespace Tests\Feature;

use App\Models\CafeOrder;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CafeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_order_aggregates_shared_recipe_stock_and_does_not_partially_decrement(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $milk = Ingredient::query()->create([
            'name' => 'Susu', 'base_unit' => 'ml', 'stock' => 200, 'minimum_stock' => 0, 'price_per_unit' => 1,
        ]);
        $first = $this->menuWithIngredient('Latte', 10000, $milk, 150);
        $second = $this->menuWithIngredient('Cokelat', 10000, $milk, 100);

        $response = $this->actingAs($cashier)->post(route('cashier.orders.store'), [
            'items' => [$first->id => 1, $second->id => 1],
            'payment_method' => 'Tunai',
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('cafe_orders', 0);
        $this->assertSame('200.000', $milk->fresh()->stock);
    }

    public function test_receipt_keeps_price_snapshot_and_cancellation_restores_stock(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $beans = Ingredient::query()->create([
            'name' => 'Biji Kopi', 'base_unit' => 'g', 'stock' => 100, 'minimum_stock' => 0, 'price_per_unit' => 2,
        ]);
        $menu = $this->menuWithIngredient('Kopi', 1000, $beans, 10);

        $response = $this->actingAs($cashier)->post(route('cashier.orders.store'), [
            'items' => [$menu->id => 1],
            'payment_method' => 'QRIS',
        ]);

        $order = CafeOrder::query()->firstOrFail();
        $response->assertRedirect(route('cashier.receipt', $order));
        $this->assertSame('50.00', $order->service_charge);
        $this->assertSame('105.00', $order->tax);
        $this->assertSame('1155.00', $order->total);
        $this->assertSame('90.000', $beans->fresh()->stock);

        $menu->update(['price' => 2000]);
        $this->assertSame('1000.00', $order->items()->firstOrFail()->unit_price);

        $this->actingAs($cashier)->patch(route('cashier.orders.cancel', $order))->assertRedirect();
        $this->assertSame('100.000', $beans->fresh()->stock);
        $this->assertSame('Dibatalkan', $order->fresh()->status);
    }

    public function test_manager_pages_are_not_available_to_cashier(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)->get(route('manager.home'))->assertForbidden();
    }

    public function test_customer_can_only_see_their_own_order_and_one_new_order_at_a_time(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $ingredient = Ingredient::query()->create([
            'name' => 'Kopi', 'base_unit' => 'g', 'stock' => 100, 'minimum_stock' => 0, 'price_per_unit' => 1,
        ]);
        $menu = $this->menuWithIngredient('Kopi Hitam', 10000, $ingredient, 10);

        $this->actingAs($customer)->post(route('customer.orders.store'), [
            'items' => [$menu->id => 1], 'payment_method' => 'Tunai', 'table_number' => 1,
        ])->assertRedirect();
        $order = CafeOrder::query()->firstOrFail();

        $this->actingAs($customer)->post(route('customer.orders.store'), [
            'items' => [$menu->id => 1], 'payment_method' => 'Tunai', 'table_number' => 1,
        ])->assertSessionHasErrors('order');

        $this->actingAs($otherCustomer)->get(route('customer.orders.show', $order->id))->assertNotFound();
    }

    public function test_manager_and_cashier_pages_render_for_their_roles(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($manager)->get(route('manager.home'))->assertOk()->assertSee('Daftar bahan');
        $this->actingAs($cashier)->get(route('cashier.home'))->assertOk()->assertSee('Pesanan baru');
    }

    public function test_csv_import_normalizes_units_and_skips_unknown_recipe_ingredients(): void
    {
        $directory = storage_path('framework/testing/cafe-import-'.Str::uuid());
        File::ensureDirectoryExists($directory);

        try {
            File::put($directory.'/bahan.csv', "Nama Bahan,Satuan,Stok,Harga\nSusu UHT,Liter,1.5,12000\nGula,g,200,100\n");
            File::put($directory.'/menu.csv', "Nama Menu,Kategori,Harga\nLatte,Minuman,28000\n");
            File::put($directory.'/resep.csv', "Menu,Bahan,Takaran\nLatte,Sus UHT,150\nLatte,Gula,10\nLatte,Bahan X,2\n");

            $this->assertSame(0, Artisan::call('cafe:import', ['directory' => $directory]));

            $milk = Ingredient::query()->where('name', 'Susu UHT')->firstOrFail();
            $this->assertSame('ml', $milk->base_unit);
            $this->assertSame('1500.000', $milk->stock);
            $this->assertSame('12.00', $milk->price_per_unit);
            $this->assertSame('0.000', $milk->minimum_stock);
            $this->assertSame(2, Menu::query()->where('name', 'Latte')->firstOrFail()->ingredients()->count());
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_official_cafe_csv_files_import_by_menu_code_and_normalize_columns(): void
    {
        $this->assertSame(0, Artisan::call('cafe:import', [
            'directory' => database_path('data-awal'),
        ]));

        $this->assertSame(20, Ingredient::query()->count());
        $this->assertSame(14, Menu::query()->count());
        $this->assertSame(63, DB::table('menu_ingredients')->count());

        $coffee = Ingredient::query()->where('name', 'Biji kopi arabika')->firstOrFail();
        $this->assertSame('g', $coffee->base_unit);
        $this->assertSame('5000.000', $coffee->stock);
        $this->assertSame('180.00', $coffee->price_per_unit);

        $flatWhite = Menu::query()->where('name', 'Flat White')->firstOrFail();
        $this->assertSame(4, $flatWhite->ingredients()->count());
        $this->assertTrue($flatWhite->ingredients()->where('ingredients.id', $coffee->id)->exists());
        $this->assertEquals(
            18,
            $flatWhite->ingredients()->where('ingredients.id', $coffee->id)->firstOrFail()->pivot->quantity
        );

        $this->assertFalse(Ingredient::query()->where('name', 'Susu oat')->exists());
        $this->assertFalse(Ingredient::query()->where('name', 'Sirup vanila')->exists());

        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\CafeDemoSeeder']);
        $this->assertSame('300.000', Ingredient::query()->where('name', 'Susu UHT')->firstOrFail()->stock);
    }

    public function test_supplier_refresh_uses_documented_endpoint_header_and_response_shape(): void
    {
        config([
            'cafe.supplier_url' => 'https://ukksmkn1katapang.nextit.co.id/kafe',
            'cafe.supplier_api_key' => 'local-test-key',
            'cafe.supplier_api_key_header' => 'X-API-Key',
        ]);
        Http::fake([
            'https://ukksmkn1katapang.nextit.co.id/kafe/harga-bahan' => Http::response([
                'diperbarui' => '2026-11-01',
                'data' => [
                    [
                        'kode' => 'BHN-003',
                        'nama' => 'Susu UHT',
                        'satuan_dasar' => 'ml',
                        'harga_per_satuan' => 18.54,
                    ],
                    [
                        'kode' => 'BHN-001',
                        'nama' => 'Biji kopi arabika',
                        'satuan_dasar' => 'g',
                        'harga_per_satuan' => 185.4,
                    ],
                ],
            ]),
        ]);
        Ingredient::query()->create([
            'name' => 'Susu UHT',
            'base_unit' => 'ml',
            'stock' => 300,
            'minimum_stock' => 0,
            'price_per_unit' => 18,
        ]);

        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)
            ->post(route('manager.supplier.refresh'))
            ->assertSessionHas('success', 'Harga Supplier diperbarui untuk 1 bahan.');

        $milk = Ingredient::query()->where('name', 'Susu UHT')->firstOrFail();
        $this->assertSame('18.54', $milk->price_per_unit);
        $this->assertSame('2026-11-01', $milk->price_updated_at->toDateString());
        Http::assertSent(fn ($request) => $request->url() === 'https://ukksmkn1katapang.nextit.co.id/kafe/harga-bahan'
            && $request->hasHeader('X-API-Key', 'local-test-key'));
    }

    public function test_supplier_authentication_failure_keeps_the_saved_price(): void
    {
        config([
            'cafe.supplier_url' => 'https://ukksmkn1katapang.nextit.co.id/kafe',
            'cafe.supplier_api_key' => 'local-test-key',
            'cafe.supplier_api_key_header' => 'X-API-Key',
        ]);
        Http::fake([
            'https://ukksmkn1katapang.nextit.co.id/kafe/harga-bahan' => Http::response([
                'error' => 'API key tidak valid',
            ], 401),
        ]);
        $ingredient = Ingredient::query()->create([
            'name' => 'Susu UHT',
            'base_unit' => 'ml',
            'stock' => 300,
            'minimum_stock' => 0,
            'price_per_unit' => 18,
        ]);
        $manager = User::factory()->create(['role' => 'manager']);

        $this->actingAs($manager)
            ->post(route('manager.supplier.refresh'))
            ->assertSessionHas('error');

        $this->assertSame('18.00', $ingredient->fresh()->price_per_unit);
    }

    private function menuWithIngredient(string $name, int $price, Ingredient $ingredient, int $quantity): Menu
    {
        $menu = Menu::query()->create(['name' => $name, 'category' => 'Minuman', 'price' => $price, 'is_active' => true]);
        $menu->ingredients()->attach($ingredient->id, ['quantity' => $quantity]);

        return $menu;
    }
}
