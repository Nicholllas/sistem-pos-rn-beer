<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\User;
use App\Support\DashboardCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SystemStatusAndPrintTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_is_redirected_from_system_health_and_print_test(): void
    {
        $this->get(route('admin.system.health'))
            ->assertRedirect(route('login'));

        $this->get(route('admin.system.print-test'))
            ->assertRedirect(route('login'));
    }

    public function test_cashier_supervisor_and_admin_can_check_server_health_and_open_print_test(): void
    {
        $users = [
            User::factory()->cashier()->create(),
            User::factory()->supervisor()->create(),
            User::factory()->admin()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->getJson(route('admin.system.health'))
                ->assertOk()
                ->assertJson([
                    'status' => 'ok',
                    'database' => true,
                    'user' => $user->name,
                ])
                ->assertJsonStructure(['checked_at']);

            $this->actingAs($user)
                ->get(route('admin.system.print-test'))
                ->assertOk()
                ->assertSee('Test Print Struk Browser')
                ->assertSee('HALAMAN UJI CETAK (TEST PRINT)')
                ->assertSee($user->name)
                ->assertSee('data-health-url="'.route('admin.system.health').'"', false)
                ->assertSee('sidebar-footer is-online', false)
                ->assertSee('Server terhubung')
                ->assertSee('data-initial-time=', false)
                ->assertSee('Test Print')
                ->assertDontSee('Sistem aktif');
        }
    }

    public function test_dashboard_cache_is_populated_and_flushed_after_sale_checkout(): void
    {
        DashboardCache::flush();

        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->cashier()->create();
        $category = Category::firstOrCreate(['name' => 'CACHE TEST CAT']);

        FinanceCategory::firstOrCreate(
            ['code' => 'SALES'],
            ['name' => 'PENJUALAN', 'type' => 'income', 'is_system' => true, 'is_active' => true]
        );

        $cashAccount = FinanceAccount::firstOrCreate(
            ['type' => 'cash'],
            [
                'code' => '1001',
                'name' => 'Kas Toko Kasir',
                'sales_payment_method' => 'cash',
                'opening_balance' => 1000000,
                'current_balance' => 1000000,
                'is_active' => true,
            ]
        );

        $cashAccount->update([
            'sales_payment_method' => 'cash',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'CACHE TEST BEER',
            'sku' => 'CACHE-BEER-001',
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 20000,
            'price' => 35000,
            'stock' => 10,
            'minimum_stock' => 2,
            'is_active' => true,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'source_type' => 'purchase',
            'qty_in' => 10,
            'qty_remaining' => 10,
            'qty_taken_from_box' => 0,
            'cost_price' => 20000,
            'batch_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ]);

        CashierShift::create([
            'user_id' => $cashier->id,
            'starting_cash' => 100000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        // 1. Buka dashboard & daftar produk untuk mengisi static cache keys
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        // Hit kedua (warm cache) harus tetap 200 OK meski serializable_classes = false
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk();

        $this->assertTrue(Cache::has(DashboardCache::KEY_DAILY_AGGREGATES));
        $this->assertTrue(Cache::has(DashboardCache::KEY_TRAFFIC_7D));
        $this->assertTrue(Cache::has(DashboardCache::KEY_PRICING_SUMMARY));

        // 2. Kasir melakukan checkout -> static cache wajib langsung dibersihkan
        $this->actingAs($cashier)
            ->postJson(route('admin.sales.checkout'), [
                'items' => [
                    ['product_id' => $product->id, 'qty' => 2],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 70000],
                ],
            ])
            ->assertOk();

        $this->assertFalse(Cache::has(DashboardCache::KEY_DAILY_AGGREGATES));
        $this->assertFalse(Cache::has(DashboardCache::KEY_TRAFFIC_7D));
        $this->assertFalse(Cache::has(DashboardCache::KEY_PRICING_SUMMARY));
    }
}
