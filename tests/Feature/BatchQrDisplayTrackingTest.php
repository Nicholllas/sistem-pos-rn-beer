<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Sales\SaleCheckoutService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BatchQrDisplayTrackingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $supervisor;

    protected User $cashier;

    protected Product $product;

    protected Supplier $supplier;

    protected FinanceAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->cashier = User::factory()->cashier()->create();

        $category = Category::firstOrCreate(['name' => 'BATCH QR TEST']);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'HEINEKEN TEST 330 ML',
            'sku' => 'TEST-HNK-330',
            'brand' => 'HEINEKEN',
            'variant' => 'LAGER',
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 18000,
            'price' => 28000,
            'stock' => 0,
            'minimum_stock' => 5,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $this->supplier = Supplier::create([
            'name' => 'PT DISTRIBUTOR TEST',
            'phone' => '081234567890',
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        FinanceCategory::firstOrCreate(
            ['code' => 'PURCHASE'],
            ['name' => 'PEMBELIAN STOK', 'type' => 'expense', 'is_system' => true, 'is_active' => true]
        );

        FinanceCategory::firstOrCreate(
            ['code' => 'SALES'],
            ['name' => 'PENJUALAN', 'type' => 'income', 'is_system' => true, 'is_active' => true]
        );

        $this->cashAccount = FinanceAccount::firstOrCreate(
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

        $this->cashAccount->update([
            'sales_payment_method' => 'cash',
            'is_active' => true,
            'current_balance' => max(1000000, (float) $this->cashAccount->current_balance),
        ]);
    }

    public function test_cashier_can_record_partial_box_to_display_and_tracks_box_vs_display_across_sales(): void
    {
        $batch = StockBatch::create([
            'product_id' => $this->product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'cost_price' => 18000,
            'batch_date' => now()->toDateString(),
            'created_by' => $this->supervisor->id,
        ]);
        $this->product->update(['stock' => 12]);

        // Cashier views QR batch page and sees no cost price
        $this->actingAs($this->cashier)
            ->get(route('admin.inventory.batches.show', $batch))
            ->assertOk()
            ->assertDontSee('Harga Modal / Unit');

        // Cashier opens carton of 12 and moves 4 units to display
        $this->actingAs($this->cashier)
            ->post(route('admin.inventory.batches.transfer-to-display', $batch), [
                'qty' => 4,
                'note' => 'Isi kulkas display pagi',
            ])
            ->assertRedirect(route('admin.inventory.batches.show', $batch));

        $batch->refresh();
        $this->assertEquals(4, $batch->qty_taken_from_box);
        $this->assertEquals(8, $batch->qtyInWarehouseBox());
        $this->assertEquals(4, $batch->qtyOnDisplay());
        $this->assertSame('partial_display', $batch->boxStatusMeta()['key']);

        // Customer buys 3 units at POS -> box still has 8, display drops from 4 to 1
        $shift = CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => now(),
            'starting_cash' => 100000,
            'status' => 'open',
        ]);

        $this->actingAs($this->cashier);
        DB::transaction(function () use ($shift) {
            app(SaleCheckoutService::class)->recordSale(
                [['product_id' => $this->product->id, 'qty' => 3]],
                [['payment_method' => 'cash', 'amount' => 84000]],
                $shift
            );
        });

        $batch->refresh();
        $this->assertEquals(9, $batch->qty_remaining);
        $this->assertEquals(8, $batch->qtyInWarehouseBox());
        $this->assertEquals(1, $batch->qtyOnDisplay());

        // Move remaining 8 units from box to display -> box becomes Dus Habis
        $this->actingAs($this->cashier)
            ->post(route('admin.inventory.batches.transfer-to-display', $batch), [
                'qty' => 8,
            ])
            ->assertRedirect(route('admin.inventory.batches.show', $batch));

        $batch->refresh();
        $this->assertEquals(0, $batch->qtyInWarehouseBox());
        $this->assertEquals(9, $batch->qtyOnDisplay());
        $this->assertNotNull($batch->box_emptied_at);
        $this->assertSame('empty_box', $batch->boxStatusMeta()['key']);
    }

    public function test_hard_fifo_block_prevents_taking_from_newer_batch_while_older_box_has_stock(): void
    {
        $olderBatch = StockBatch::create([
            'product_id' => $this->product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'cost_price' => 17000,
            'batch_date' => now()->subDays(2)->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $newerBatch = StockBatch::create([
            'product_id' => $this->product->id,
            'source_type' => 'purchase',
            'qty_in' => 12,
            'qty_remaining' => 12,
            'cost_price' => 18000,
            'batch_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $this->product->update(['stock' => 24]);

        // Even Admin/Supervisor/Cashier are hard-blocked from taking newerBatch while olderBatch still has units in its carton
        $this->actingAs($this->cashier)
            ->post(route('admin.inventory.batches.transfer-to-display', $newerBatch), [
                'qty' => 2,
            ])
            ->assertSessionHasErrors('qty');

        $this->actingAs($this->supervisor)
            ->post(route('admin.inventory.batches.transfer-to-display', $newerBatch), [
                'qty' => 2,
            ])
            ->assertSessionHasErrors('qty');

        $this->assertEquals(12, $newerBatch->fresh()->qtyInWarehouseBox());

        // Empty olderBatch carton to display (even though 0 units sold at POS yet!)
        $this->actingAs($this->cashier)
            ->post(route('admin.inventory.batches.transfer-to-display', $olderBatch), [
                'qty' => 12,
            ])
            ->assertRedirect(route('admin.inventory.batches.show', $olderBatch));

        $this->assertEquals(0, $olderBatch->fresh()->qtyInWarehouseBox());

        // Now newerBatch is unblocked!
        $this->actingAs($this->cashier)
            ->post(route('admin.inventory.batches.transfer-to-display', $newerBatch), [
                'qty' => 4,
            ])
            ->assertRedirect(route('admin.inventory.batches.show', $newerBatch));

        $this->assertEquals(8, $newerBatch->fresh()->qtyInWarehouseBox());
        $this->assertEquals(4, $newerBatch->fresh()->qtyOnDisplay());
    }

    public function test_supervisor_can_create_purchase_and_print_qr_labels_without_exposing_cost_price(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('admin.purchases.create'))
            ->assertForbidden();

        $this->actingAs($this->supervisor)
            ->get(route('admin.purchases.create'))
            ->assertOk();

        $response = $this->actingAs($this->supervisor)
            ->post(route('admin.purchases.store'), [
                'supplier_id' => $this->supplier->id,
                'finance_account_id' => $this->cashAccount->id,
                'purchase_date' => now()->toDateString(),
                'note' => 'Restok mingguan supervisor',
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'qty' => 12,
                        'cost_price' => 18500,
                    ],
                ],
            ]);

        $purchase = Purchase::latest('id')->firstOrFail();
        $response->assertRedirect(route('admin.purchases.show', $purchase));

        $batch = StockBatch::where('source_type', 'purchase')
            ->where('source_id', $purchase->items()->first()->id)
            ->firstOrFail();

        $labelResponse = $this->actingAs($this->supervisor)
            ->get(route('admin.purchases.print-labels', $purchase));

        $labelResponse->assertOk()
            ->assertSee('BATCH #'.$batch->id)
            ->assertSee($this->product->sku)
            ->assertSee('<svg', false)
            ->assertDontSee('18.500');

        // Also verify batches index, batch detail, and single batch label render cleanly without SQL errors
        $this->actingAs($this->supervisor)
            ->get(route('admin.inventory.batches'))
            ->assertOk()
            ->assertSee('Batch #'.$batch->id);

        $this->actingAs($this->supervisor)
            ->get(route('admin.inventory.batches.show', $batch))
            ->assertOk()
            ->assertSee($purchase->purchase_number);

        $this->actingAs($this->supervisor)
            ->get(route('admin.inventory.batches.print-label', $batch))
            ->assertOk()
            ->assertSee('BATCH #'.$batch->id)
            ->assertDontSee('18.500');

        // Cashier cannot access print-labels route
        $this->actingAs($this->cashier)
            ->get(route('admin.purchases.print-labels', $purchase))
            ->assertForbidden();
    }
}
