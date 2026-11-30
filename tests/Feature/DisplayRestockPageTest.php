<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DisplayRestockPageTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $supervisor;

    protected User $cashier;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->cashier = User::factory()->cashier()->create();
        $this->category = Category::firstOrCreate(['name' => 'DISPLAY RESTOCK TEST']);
    }

    public function test_cashier_supervisor_and_admin_can_access_display_restock_and_see_priority_fifo_batch(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'CORONA RESTOCK TEST',
            'sku' => 'RESTOCK-001',
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 20000,
            'price' => 35000,
            'stock' => 24,
            'minimum_stock' => 4,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $olderBatch = StockBatch::create([
            'product_id' => $product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'qty_taken_from_box' => 0,
            'cost_price' => 20000,
            'batch_date' => now()->subDays(3)->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'qty_taken_from_box' => 0,
            'cost_price' => 21000,
            'batch_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        foreach ([$this->cashier, $this->supervisor, $this->admin] as $user) {
            $response = $this->actingAs($user)->get(route('admin.inventory.display-restock', [
                'search' => 'RESTOCK-001',
            ]));

            $response->assertOk();
            $response->assertSee('CORONA RESTOCK TEST');
            $response->assertSee('Batch #'.$olderBatch->id);
            $response->assertSee('Display Kosong');
            $response->assertSee(route('admin.inventory.batches.transfer-to-display', $olderBatch), false);
        }
    }

    public function test_inline_transfer_from_display_restock_updates_stock_and_redirects_back(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'BINTANG INLINE RESTOCK',
            'sku' => 'RESTOCK-002',
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 18000,
            'price' => 28000,
            'stock' => 12,
            'minimum_stock' => 2,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'qty_taken_from_box' => 0,
            'cost_price' => 18000,
            'batch_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->cashier)
            ->from(route('admin.inventory.display-restock', ['focus' => 'needs_display']))
            ->post(route('admin.inventory.batches.transfer-to-display', $batch), [
                'qty' => 4,
                'redirect_to' => 'display-restock',
            ]);

        $response->assertRedirect(route('admin.inventory.display-restock', ['focus' => 'needs_display']));
        $response->assertSessionHas('success');

        $batch->refresh();
        $this->assertSame(4, $batch->qtyOnDisplay());
        $this->assertSame(8, $batch->qtyInWarehouseBox());
        $this->assertDatabaseHas('stock_batch_transfers', [
            'stock_batch_id' => $batch->id,
            'qty' => 4,
            'direction' => 'to_display',
            'created_by' => $this->cashier->id,
        ]);
    }

    public function test_audited_table_routes_render_cleanly_for_admin(): void
    {
        $routes = [
            'admin.inventory.display-restock',
            'admin.inventory.batches',
            'admin.inventory.low-stock',
            'admin.inventory.logs',
            'admin.products.index',
            'admin.products.trash',
            'admin.purchases.index',
            'admin.sales.history',
            'admin.finance.dashboard',
            'admin.finance.accounts.index',
            'admin.finance.categories.index',
            'admin.finance.transactions.index',
            'admin.finance.reconciliation.index',
            'admin.reports.sales',
            'admin.reports.purchases',
            'admin.reports.inventory',
            'admin.categories.index',
            'admin.suppliers.index',
            'admin.users.index',
            'admin.activity-logs.index',
            'admin.shifts.index',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($this->admin)->get(route($routeName));
            $response->assertOk();
        }
    }
}
