<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PosQuickFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $cashier;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->cashier = User::factory()->cashier()->create();
        $this->category = Category::firstOrCreate(['name' => 'POS QUICK FLOW TEST']);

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
    }

    protected function createProductWithBatch(
        string $name,
        string $sku,
        int $qtyIn,
        int $qtyTakenFromBox,
        int $price = 30000
    ): Product {
        $product = Product::create([
            'category_id' => $this->category->id,
            'name' => $name,
            'sku' => $sku,
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 18000,
            'price' => $price,
            'stock' => $qtyIn,
            'minimum_stock' => 2,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'source_type' => 'purchase',
            'qty_in' => $qtyIn,
            'qty_remaining' => $qtyIn,
            'qty_taken_from_box' => $qtyTakenFromBox,
            'cost_price' => 18000,
            'batch_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        return $product;
    }

    public function test_pos_screen_displays_display_and_warehouse_stock_breakdown_and_latest_shift_receipt(): void
    {
        $shift = CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => now()->subHour(),
            'starting_cash' => 100000,
            'status' => 'open',
        ]);

        $partialProduct = $this->createProductWithBatch('BIR DISPLAY PARTIAL', 'POS-QF-01', 12, 4);
        $warehouseOnlyProduct = $this->createProductWithBatch('BIR BELUM TURUN', 'POS-QF-02', 12, 0);

        $latestSale = Sale::create([
            'invoice_number' => 'INV-TEST-LATEST-01',
            'cashier_shift_id' => $shift->id,
            'sold_by' => $this->cashier->id,
            'total' => 30000,
            'paid_amount' => 30000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->cashier)->get(route('admin.sales.pos'));

        $response->assertOk();
        $response->assertSee('data-id="'.$partialProduct->id.'"', false);
        $response->assertSee('data-display-stock="4"', false);
        $response->assertSee('data-warehouse-stock="8"', false);
        $response->assertSee('Display 4 &middot; Gudang 8', false);

        $response->assertSee('data-id="'.$warehouseOnlyProduct->id.'"', false);
        $response->assertSee('Perlu isi display', false);

        $response->assertSee('Struk: '.$latestSale->invoice_number);
        $response->assertSee(route('admin.sales.receipt', $latestSale), false);
    }

    public function test_ajax_checkout_returns_json_with_sale_summary_and_updated_display_warehouse_stocks(): void
    {
        CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => now()->subHour(),
            'starting_cash' => 100000,
            'status' => 'open',
        ]);

        // Initial: stock=12, takenFromBox=5 => display=5, warehouse=7
        $product = $this->createProductWithBatch('BIR AJAX CHECKOUT', 'POS-QF-03', 12, 5, 30000);

        $response = $this->actingAs($this->cashier)->postJson(route('admin.sales.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
            'payments' => [
                ['payment_method' => 'cash', 'amount' => 100000],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('sale.total', 60000)
            ->assertJsonPath('sale.paid_amount', 100000)
            ->assertJsonPath('sale.change_amount', 40000)
            ->assertJsonPath('sale.payment_method', 'cash')
            ->assertJsonPath('updated_stocks.'.$product->id.'.stock', 10)
            ->assertJsonPath('updated_stocks.'.$product->id.'.display_stock', 3)
            ->assertJsonPath('updated_stocks.'.$product->id.'.warehouse_stock', 7);

        $saleId = $response->json('sale.id');
        $this->assertNotNull($saleId);
        $this->assertStringContainsString('print=1', (string) $response->json('sale.print_url'));
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'total' => 60000,
            'change_amount' => 40000,
            'status' => 'completed',
        ]);
    }

    public function test_ajax_checkout_returns_422_when_shift_closed_or_stock_insufficient(): void
    {
        $product = $this->createProductWithBatch('BIR GUARD TEST', 'POS-QF-04', 5, 5, 25000);

        // No open shift
        $noShiftResponse = $this->actingAs($this->cashier)->postJson(route('admin.sales.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
            'payments' => [
                ['payment_method' => 'cash', 'amount' => 25000],
            ],
        ]);
        $noShiftResponse->assertStatus(422)->assertJsonValidationErrors(['items']);

        // Open shift, qty > stock
        CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => now()->subMinute(),
            'starting_cash' => 100000,
            'status' => 'open',
        ]);

        $overStockResponse = $this->actingAs($this->cashier)->postJson(route('admin.sales.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 9],
            ],
            'payments' => [
                ['payment_method' => 'cash', 'amount' => 225000],
            ],
        ]);
        $overStockResponse->assertStatus(422)->assertJsonValidationErrors(['items']);
    }

    public function test_receipt_page_with_print_query_includes_autoprint_script(): void
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-PRINT-01',
            'sold_by' => $this->cashier->id,
            'total' => 30000,
            'paid_amount' => 30000,
            'change_amount' => 0,
            'payment_method' => 'qris',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->cashier)->get(route('admin.sales.receipt', [
            'sale' => $sale,
            'print' => 1,
        ]));

        $response->assertOk();
        $response->assertSee('window.print()', false);
    }
}
