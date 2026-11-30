<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Products\ProductPricingAnalyticsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProductPricingAnalyticsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $supervisor;

    protected User $cashier;

    protected Category $category;

    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->cashier = User::factory()->cashier()->create();
        $this->category = Category::firstOrCreate(['name' => 'PRICING ANALYTICS TEST']);
        $this->supplier = Supplier::create([
            'name' => 'PT SUPPLIER ANALITIK TEST',
            'phone' => '081299998888',
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
    }

    public function test_only_admin_can_access_product_pricing_analytics_page(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('admin.products.analytics'))
            ->assertForbidden();

        $this->actingAs($this->supervisor)
            ->get(route('admin.products.analytics'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.products.analytics'))
            ->assertOk()
            ->assertSee('Analitik &amp; Pricing Produk', false);
    }

    public function test_analytics_detects_cost_up_thin_margin_dead_stock_slow_moving_and_rounding(): void
    {
        $this->assertSame(27000, ProductPricingAnalyticsService::roundUpToThousand(20000 / 0.75));
        $this->assertSame(20000, ProductPricingAnalyticsService::roundUpToThousand(15000 / 0.75));

        // 1. Product A: Supplier cost went up vs master cost, sold 2 units in 30d (slow-moving)
        $costUpProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'BIR MODAL NAIK',
            'sku' => 'PRICE-UP-01',
            'size' => 330,
            'unit' => 'ML',
            'cost_price' => 18000,
            'price' => 27000,
            'stock' => 10,
            'minimum_stock' => 2,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        StockBatch::create([
            'product_id' => $costUpProduct->id,
            'source_type' => 'purchase',
            'qty_in' => 10,
            'qty_remaining' => 10,
            'qty_taken_from_box' => 10,
            'cost_price' => 18000,
            'batch_date' => now()->subDays(5)->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $purchase = Purchase::create([
            'purchase_number' => 'PO-TEST-PRICING-01',
            'supplier_id' => $this->supplier->id,
            'purchase_date' => now()->subDay()->toDateString(),
            'total' => 240000,
            'status' => 'completed',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $costUpProduct->id,
            'qty' => 10,
            'cost_price' => 24000,
            'subtotal' => 240000,
        ]);

        $saleSlow = Sale::create([
            'invoice_number' => 'INV-TEST-SLOW-01',
            'sold_by' => $this->admin->id,
            'total' => 54000,
            'paid_amount' => 54000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $saleSlow->id,
            'product_id' => $costUpProduct->id,
            'qty' => 2,
            'price' => 27000,
            'cost_price' => 18000,
            'subtotal' => 54000,
        ]);

        // 2. Product B: Thin margin (<15%) and Dead Stock (0 sold in 30d with stock > 0)
        $deadProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'BIR DEAD STOCK',
            'sku' => 'PRICE-DEAD-02',
            'size' => 500,
            'unit' => 'ML',
            'cost_price' => 20000,
            'price' => 22000,
            'stock' => 8,
            'minimum_stock' => 2,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // 3. Product C: Healthy margin (>=25%) and Fast-Moving (>=15 sold in 30d)
        $starProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'BIR ANDALAN STAR',
            'sku' => 'PRICE-STAR-03',
            'size' => 620,
            'unit' => 'ML',
            'cost_price' => 15000,
            'price' => 25000,
            'stock' => 30,
            'minimum_stock' => 5,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $saleFast = Sale::create([
            'invoice_number' => 'INV-TEST-FAST-01',
            'sold_by' => $this->admin->id,
            'total' => 450000,
            'paid_amount' => 450000,
            'change_amount' => 0,
            'payment_method' => 'qris',
            'status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $saleFast->id,
            'product_id' => $starProduct->id,
            'qty' => 18,
            'price' => 25000,
            'cost_price' => 15000,
            'subtotal' => 450000,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.products.analytics', [
            'category_id' => $this->category->id,
        ]));

        $response->assertOk();
        $response->assertSee('BIR MODAL NAIK');
        $response->assertSee('Modal Naik');
        $response->assertSee('Slow-Moving (&lt;=2 / 30h)', false);
        $response->assertSee('BIR DEAD STOCK');
        $response->assertSee('Dead Stock (0 / 30h)');
        $response->assertSee('Margin Tipis (&lt;18%)', false);
        $response->assertSee('BIR ANDALAN STAR');
        $response->assertSee('Andalan (Star)');
        $response->assertSee('Saran 30%: Rp 35.000'); // ceil(24000 / 0.70) = 35000
        $response->assertSee('Saran 30%: Rp 29.000'); // ceil(20000 / 0.70) = 29000

        $editResponse = $this->actingAs($this->admin)->get(route('admin.products.edit', $costUpProduct));
        $editResponse->assertOk();
        $editResponse->assertSee('Konteks Modal &amp; Kalkulator Pricing Live', false);
        $editResponse->assertSee('Rp 18.000');
        $editResponse->assertSee('Rp 24.000');
        $editResponse->assertSee('PT SUPPLIER ANALITIK TEST');

        $indexResponse = $this->actingAs($this->admin)->get(route('admin.products.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Ringkasan Keputusan Harga &amp; Stok (30 Hari Terakhir)', false);
        $indexResponse->assertSee('Buka Analitik Pricing');
    }

    public function test_cigarette_and_alcohol_categories_use_realistic_category_aware_margin_thresholds(): void
    {
        $rokokCategory = Category::firstOrCreate(['name' => 'ROKOK']);
        $birCategory = Category::firstOrCreate(['name' => 'BIR']);

        // Cigarette at 8.6% margin => Sehat (>=8%), NOT flagged as Margin Tipis
        $healthyCigarette = Product::create([
            'category_id' => $rokokCategory->id,
            'name' => 'ROKOK SEHAT TEST 12',
            'sku' => 'TEST-RKK-86',
            'size' => 12,
            'unit' => 'BTG',
            'cost_price' => 26500,
            'price' => 29000,
            'stock' => 20,
            'minimum_stock' => 5,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // Cigarette at 5.5% margin (<6%) => Margin Tipis (<6%), suggests 10% rounded to Rp 1.000 = Rp 58.000
        $thinCigarette = Product::create([
            'category_id' => $rokokCategory->id,
            'name' => 'ROKOK TIPIS TEST 20',
            'sku' => 'TEST-RKK-55',
            'size' => 20,
            'unit' => 'BTG',
            'cost_price' => 52000,
            'price' => 55000,
            'stock' => 15,
            'minimum_stock' => 5,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // Beer at 20% margin => Sehat (>=18%)
        Product::create([
            'category_id' => $birCategory->id,
            'name' => 'BIR SEHAT TEST 620',
            'sku' => 'TEST-BIR-20',
            'size' => 620,
            'unit' => 'ML',
            'cost_price' => 32000,
            'price' => 40000,
            'stock' => 12,
            'minimum_stock' => 4,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $rokokResponse = $this->actingAs($this->admin)->get(route('admin.products.analytics', [
            'category_id' => $rokokCategory->id,
            'search' => 'TEST-RKK-',
        ]));

        $rokokResponse->assertOk();
        $rokokResponse->assertSee('ROKOK SEHAT TEST 12');
        $rokokResponse->assertSee('Sehat (&gt;=8%)', false);
        $rokokResponse->assertSee('ROKOK TIPIS TEST 20');
        $rokokResponse->assertSee('Margin Tipis (&lt;6%)', false);
        $rokokResponse->assertSee('Saran 10%: Rp 58.000');

        $birResponse = $this->actingAs($this->admin)->get(route('admin.products.analytics', [
            'category_id' => $birCategory->id,
            'search' => 'TEST-BIR-20',
        ]));
        $birResponse->assertOk();
        $birResponse->assertSee('BIR SEHAT TEST 620');
        $birResponse->assertSee('Sehat (&gt;=18%)', false);

        $editCigResponse = $this->actingAs($this->admin)->get(route('admin.products.edit', $healthyCigarette));
        $editCigResponse->assertOk();
        $editCigResponse->assertSee('Rokok (Cukai Tinggi)');
        $editCigResponse->assertSee('8%');
        $editCigResponse->assertSee('10%');

        $editThinCigResponse = $this->actingAs($this->admin)->get(route('admin.products.edit', $thinCigarette));
        $editThinCigResponse->assertOk();
        $editThinCigResponse->assertSee('Margin Tipis (&lt;6%)', false);
    }
}
