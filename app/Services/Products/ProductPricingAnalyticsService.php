<?php

namespace App\Services\Products;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Support\DashboardCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ProductPricingAnalyticsService
{
    public const SLOW_MOVING_MAX_30D = 2;

    /**
     * Resolve category-aware margin thresholds and calculator target/presets.
     *
     * @return array{
     *     group: string,
     *     group_label: string,
     *     thin: float,
     *     healthy: float,
     *     target: float,
     *     presets: array<int, int>
     * }
     */
    public static function marginProfileForCategory(?string $categoryName): array
    {
        $normalized = strtoupper(trim((string) $categoryName));

        if ($normalized === 'ROKOK') {
            return [
                'group' => 'cigarette',
                'group_label' => 'Rokok (Cukai Tinggi)',
                'thin' => 6.0,
                'healthy' => 8.0,
                'target' => 10.0,
                'presets' => [6, 8, 10, 12, 15],
            ];
        }

        if (in_array($normalized, ['BIR', 'ANGGUR', 'VODKA', 'RUM', 'WHISKY', 'SPIRIT'], true)) {
            return [
                'group' => 'alcohol',
                'group_label' => 'Bir & Minuman Beralkohol',
                'thin' => 12.0,
                'healthy' => 18.0,
                'target' => 20.0,
                'presets' => [12, 15, 18, 20, 25],
            ];
        }

        if ($normalized === 'DAUR ULANG') {
            return [
                'group' => 'recycle',
                'group_label' => 'Daur Ulang',
                'thin' => 20.0,
                'healthy' => 40.0,
                'target' => 50.0,
                'presets' => [25, 35, 45, 50, 60],
            ];
        }

        return [
            'group' => 'beverage_snack',
            'group_label' => 'Minuman Ringan & Snack',
            'thin' => 18.0,
            'healthy' => 25.0,
            'target' => 30.0,
            'presets' => [20, 25, 30, 35, 40],
        ];
    }

    /**
     * Round a price upward to the nearest Rp 1.000 retail increment.
     */
    public static function roundUpToThousand(float $amount): int
    {
        if ($amount <= 0) {
            return 0;
        }

        return (int) (ceil($amount / 1000) * 1000);
    }

    /**
     * Build full catalog pricing & movement analytics for Admin decision-making.
     *
     * @return array<string, mixed>
     */
    public function analyze(
        int $periodDays = 30,
        ?int $categoryId = null,
        ?string $alertFilter = null,
        ?string $search = null
    ): array {
        $periodDays = in_array($periodDays, [7, 30, 90], true) ? $periodDays : 30;
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $periodEnd = $now->copy()->endOfDay();
        $periodStart = $now->copy()->subDays($periodDays - 1)->startOfDay();
        $window30Start = $now->copy()->subDays(29)->startOfDay();

        $products = Product::query()
            ->with('category')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $productIds = $products->pluck('id')->all();

        $fifoByProduct = $this->loadActiveFifoCosts($productIds);
        $purchaseHistoryByProduct = $this->loadPurchaseCostHistory($productIds);
        $periodSalesByProduct = $this->loadSalesPerformance($productIds, $periodStart, $periodEnd);
        $sales30dByProduct = $periodDays === 30
            ? $periodSalesByProduct
            : $this->loadSalesPerformance($productIds, $window30Start, $periodEnd);

        $rows = $products->map(function (Product $product) use (
            $fifoByProduct,
            $purchaseHistoryByProduct,
            $periodSalesByProduct,
            $sales30dByProduct,
            $periodDays
        ) {
            return $this->assembleProductRow(
                $product,
                $fifoByProduct->get($product->id),
                $purchaseHistoryByProduct->get($product->id),
                $periodSalesByProduct->get($product->id),
                $sales30dByProduct->get($product->id),
                $periodDays
            );
        });

        $needsPricingReviewCount = $rows->where('needs_pricing_review', true)->count();
        $deadStockCount = $rows->where('movement_status', 'dead_stock')->count();
        $slowMovingCount = $rows->where('movement_status', 'slow_moving')->count();
        $healthyMarginCount = $rows->where('pricing_status', 'healthy')->count();

        $totalRevenue = (float) $rows->sum('revenue');
        $totalGrossProfit = (float) $rows->sum('gross_profit');
        $avgRealizedMarginPct = $totalRevenue > 0
            ? round(($totalGrossProfit / $totalRevenue) * 100, 1)
            : 0.0;

        $starProduct = $rows
            ->filter(fn (array $row) => $row['sold_qty'] > 0)
            ->sortByDesc('gross_profit')
            ->first();

        $filtered = $rows
            ->filter(function (array $row) use ($categoryId, $alertFilter, $search) {
                /** @var Product $product */
                $product = $row['product'];

                if ($categoryId !== null && (int) $product->category_id !== $categoryId) {
                    return false;
                }

                if ($search !== null && trim($search) !== '') {
                    $needle = mb_strtolower(trim($search));
                    $matches = str_contains(mb_strtolower((string) $product->name), $needle)
                        || str_contains(mb_strtolower((string) ($product->sku ?? '')), $needle);

                    if (! $matches) {
                        return false;
                    }
                }

                return match ($alertFilter) {
                    'needs_review' => $row['needs_pricing_review'] === true,
                    'cost_up' => $row['pricing_status'] === 'cost_up',
                    'thin_margin' => in_array($row['pricing_status'], ['loss', 'thin_margin'], true),
                    'dead_stock' => $row['movement_status'] === 'dead_stock',
                    'slow_moving' => in_array($row['movement_status'], ['dead_stock', 'slow_moving'], true),
                    'healthy' => $row['pricing_status'] === 'healthy',
                    default => true,
                };
            })
            ->sortBy(function (array $row) {
                $urgencyRank = match ($row['pricing_status']) {
                    'loss' => 0,
                    'cost_up' => 1,
                    'thin_margin' => 2,
                    'moderate_margin' => 3,
                    default => 4,
                };

                return [
                    $urgencyRank,
                    -$row['sold_qty'],
                    $row['margin_pct'],
                ];
            })
            ->values();

        return [
            'period_days' => $periodDays,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'summary' => [
                'total_active_products' => $rows->count(),
                'needs_pricing_review_count' => $needsPricingReviewCount,
                'dead_stock_count' => $deadStockCount,
                'slow_moving_count' => $slowMovingCount,
                'healthy_margin_count' => $healthyMarginCount,
                'total_revenue' => round($totalRevenue, 0),
                'total_gross_profit' => round($totalGrossProfit, 0),
                'avg_realized_margin_pct' => $avgRealizedMarginPct,
                'star_product' => $starProduct,
            ],
            'items' => $filtered,
        ];
    }

    /**
     * Compact alert counts for the Products index page.
     *
     * @return array{needs_pricing_review_count: int, dead_stock_count: int, slow_moving_count: int}
     */
    public function getIndexAlertSummary(): array
    {
        return DashboardCache::rememberForToday(DashboardCache::KEY_PRICING_SUMMARY, 300, function (): array {
            $analysis = $this->analyze(periodDays: 30);

            return [
                'needs_pricing_review_count' => (int) ($analysis['summary']['needs_pricing_review_count'] ?? 0),
                'dead_stock_count' => (int) ($analysis['summary']['dead_stock_count'] ?? 0),
                'slow_moving_count' => (int) ($analysis['summary']['slow_moving_count'] ?? 0),
            ];
        });
    }

    /**
     * Build pricing context & 30-day performance metrics for a single product on Edit Product.
     *
     * @return array<string, mixed>
     */
    public function getProductPricingContext(Product $product): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $periodEnd = $now->copy()->endOfDay();
        $window30Start = $now->copy()->subDays(29)->startOfDay();

        $fifo = $this->loadActiveFifoCosts([$product->id])->get($product->id);
        $purchase = $this->loadPurchaseCostHistory([$product->id])->get($product->id);
        $sales30 = $this->loadSalesPerformance([$product->id], $window30Start, $periodEnd)->get($product->id);

        return $this->assembleProductRow($product, $fifo, $purchase, $sales30, $sales30, 30);
    }

    /**
     * @param  array<int, int>  $productIds
     * @return Collection<int, array{fifo_qty: int, fifo_avg_cost: float}>
     */
    protected function loadActiveFifoCosts(array $productIds): Collection
    {
        if (empty($productIds)) {
            return collect();
        }

        return StockBatch::query()
            ->whereIn('product_id', $productIds)
            ->where('qty_remaining', '>', 0)
            ->selectRaw('
                product_id,
                SUM(qty_remaining) as fifo_qty,
                COALESCE(SUM(qty_remaining * cost_price), 0) as fifo_value
            ')
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id')
            ->map(function ($row) {
                $qty = (int) ($row->fifo_qty ?? 0);
                $val = (float) ($row->fifo_value ?? 0);

                return [
                    'fifo_qty' => $qty,
                    'fifo_avg_cost' => $qty > 0 ? round($val / $qty, 2) : 0.0,
                ];
            });
    }

    /**
     * @param  array<int, int>  $productIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function loadPurchaseCostHistory(array $productIds): Collection
    {
        if (empty($productIds)) {
            return collect();
        }

        $items = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->whereIn('purchase_items.product_id', $productIds)
            ->where('purchases.status', 'completed')
            ->orderByDesc('purchases.purchase_date')
            ->orderByDesc('purchase_items.id')
            ->get([
                'purchase_items.product_id',
                'purchase_items.cost_price',
                'purchases.purchase_date',
                'purchases.purchase_number',
                'suppliers.name as supplier_name',
            ]);

        return $items
            ->groupBy('product_id')
            ->map(function (Collection $group) {
                $latest = $group->first();
                $previous = $group->skip(1)->first();

                $latestCost = (float) $latest->cost_price;
                $previousCost = $previous ? (float) $previous->cost_price : null;

                $changePct = ($previousCost !== null && $previousCost > 0)
                    ? round((($latestCost - $previousCost) / $previousCost) * 100, 1)
                    : null;

                return [
                    'latest_cost' => $latestCost,
                    'previous_cost' => $previousCost,
                    'change_pct' => $changePct,
                    'purchase_date' => $latest->purchase_date ? Carbon::parse($latest->purchase_date)->format('d M Y') : null,
                    'purchase_number' => $latest->purchase_number,
                    'supplier_name' => $latest->supplier_name,
                ];
            });
    }

    /**
     * @param  array<int, int>  $productIds
     * @return Collection<int, array{sold_qty: int, revenue: float, gross_profit: float}>
     */
    protected function loadSalesPerformance(array $productIds, Carbon $start, Carbon $end): Collection
    {
        if (empty($productIds)) {
            return collect();
        }

        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sale_items.product_id', $productIds)
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$start, $end])
            ->selectRaw('
                sale_items.product_id,
                COALESCE(SUM(sale_items.qty), 0) as sold_qty,
                COALESCE(SUM(sale_items.subtotal), 0) as revenue,
                COALESCE(SUM(sale_items.subtotal - (sale_items.qty * sale_items.cost_price)), 0) as gross_profit
            ')
            ->groupBy('sale_items.product_id')
            ->get()
            ->keyBy('product_id')
            ->map(function ($row) {
                return [
                    'sold_qty' => (int) ($row->sold_qty ?? 0),
                    'revenue' => (float) ($row->revenue ?? 0),
                    'gross_profit' => (float) ($row->gross_profit ?? 0),
                ];
            });
    }

    /**
     * @param  array<string, mixed>|null  $fifo
     * @param  array<string, mixed>|null  $purchase
     * @param  array<string, mixed>|null  $periodSales
     * @param  array<string, mixed>|null  $sales30d
     * @return array<string, mixed>
     */
    protected function assembleProductRow(
        Product $product,
        ?array $fifo,
        ?array $purchase,
        ?array $periodSales,
        ?array $sales30d,
        int $periodDays
    ): array {
        $profile = self::marginProfileForCategory($product->category?->name);
        $price = (float) $product->price;
        $masterCost = (float) $product->cost_price;
        $fifoQty = (int) ($fifo['fifo_qty'] ?? 0);
        $fifoAvgCost = (float) ($fifo['fifo_avg_cost'] ?? 0.0);

        $effectiveCost = $fifoQty > 0 ? $fifoAvgCost : $masterCost;

        $latestPurchaseCost = $purchase['latest_cost'] ?? null;
        $previousPurchaseCost = $purchase['previous_cost'] ?? null;
        $purchaseChangePct = $purchase['change_pct'] ?? null;

        $referenceCostForPricing = $latestPurchaseCost !== null
            ? max($effectiveCost, (float) $latestPurchaseCost)
            : $effectiveCost;

        $marginAmount = $price - $effectiveCost;
        $marginPct = $price > 0 ? round(($marginAmount / $price) * 100, 1) : 0.0;

        $latestCostMarginPct = ($price > 0 && $latestPurchaseCost !== null)
            ? round((($price - (float) $latestPurchaseCost) / $price) * 100, 1)
            : $marginPct;

        $isCostUp = $latestPurchaseCost !== null
            && (float) $latestPurchaseCost > $masterCost
            && $latestCostMarginPct < $profile['healthy'];

        $pricingStatus = match (true) {
            $price <= 0 || $price <= $effectiveCost => 'loss',
            $isCostUp => 'cost_up',
            $marginPct < $profile['thin'] => 'thin_margin',
            $marginPct < $profile['healthy'] => 'moderate_margin',
            default => 'healthy',
        };

        $pricingMeta = $this->pricingStatusMeta($pricingStatus, $profile);
        $needsPricingReview = in_array($pricingStatus, ['loss', 'cost_up', 'thin_margin'], true);

        $soldQty = (int) ($periodSales['sold_qty'] ?? 0);
        $revenue = (float) ($periodSales['revenue'] ?? 0.0);
        $grossProfit = (float) ($periodSales['gross_profit'] ?? 0.0);
        $realizedMarginPct = $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : null;

        $sold30d = (int) ($sales30d['sold_qty'] ?? 0);
        $stock = (int) $product->stock;
        $velocityPerDay = $periodDays > 0 ? round($soldQty / $periodDays, 2) : 0.0;
        $daysOfStock = ($stock > 0 && $velocityPerDay > 0)
            ? (int) ceil($stock / $velocityPerDay)
            : null;

        $movementStatus = match (true) {
            $stock <= 0 => 'empty',
            $sold30d === 0 => 'dead_stock',
            $sold30d <= self::SLOW_MOVING_MAX_30D => 'slow_moving',
            $sold30d >= 15 => 'fast_moving',
            default => 'steady',
        };

        $movementMeta = $this->movementStatusMeta($movementStatus);

        $targetMarginPct = (float) $profile['target'];
        $recommendedPrice = self::roundUpToThousand($referenceCostForPricing / (1 - ($targetMarginPct / 100)));
        $quadrant = $this->classifyQuadrant($movementStatus, $marginPct, (float) $profile['healthy']);

        return [
            'product' => $product,
            'margin_profile' => $profile,
            'price' => $price,
            'master_cost' => $masterCost,
            'fifo_qty' => $fifoQty,
            'fifo_avg_cost' => $fifoAvgCost,
            'effective_cost' => $effectiveCost,
            'reference_cost_for_pricing' => $referenceCostForPricing,
            'latest_purchase_cost' => $latestPurchaseCost,
            'previous_purchase_cost' => $previousPurchaseCost,
            'purchase_change_pct' => $purchaseChangePct,
            'latest_purchase_date' => $purchase['purchase_date'] ?? null,
            'latest_purchase_number' => $purchase['purchase_number'] ?? null,
            'latest_supplier_name' => $purchase['supplier_name'] ?? null,
            'margin_amount' => round($marginAmount, 0),
            'margin_pct' => $marginPct,
            'latest_cost_margin_pct' => $latestCostMarginPct,
            'pricing_status' => $pricingStatus,
            'pricing_label' => $pricingMeta['label'],
            'pricing_class' => $pricingMeta['class'],
            'needs_pricing_review' => $needsPricingReview,
            'recommended_margin_pct' => $targetMarginPct,
            'recommended_price' => $recommendedPrice,
            'sold_qty' => $soldQty,
            'sold_30d' => $sold30d,
            'revenue' => round($revenue, 0),
            'gross_profit' => round($grossProfit, 0),
            'realized_margin_pct' => $realizedMarginPct,
            'velocity_per_day' => $velocityPerDay,
            'days_of_stock' => $daysOfStock,
            'movement_status' => $movementStatus,
            'movement_label' => $movementMeta['label'],
            'movement_class' => $movementMeta['class'],
            'quadrant' => $quadrant,
        ];
    }

    /**
     * @param  array{thin: float, healthy: float}  $profile
     * @return array{label: string, class: string}
     */
    protected function pricingStatusMeta(string $status, array $profile): array
    {
        $thin = rtrim(rtrim(number_format($profile['thin'], 1, '.', ''), '0'), '.');
        $healthy = rtrim(rtrim(number_format($profile['healthy'], 1, '.', ''), '0'), '.');

        return match ($status) {
            'loss' => ['label' => 'Rugi / Impas', 'class' => 'is-danger'],
            'cost_up' => ['label' => 'Modal Naik', 'class' => 'is-danger'],
            'thin_margin' => ['label' => "Margin Tipis (<{$thin}%)", 'class' => 'is-warning'],
            'moderate_margin' => ['label' => "Wajar (<{$healthy}%)", 'class' => 'is-info'],
            default => ['label' => "Sehat (>={$healthy}%)", 'class' => 'is-success'],
        };
    }

    /**
     * @return array{label: string, class: string}
     */
    protected function movementStatusMeta(string $status): array
    {
        return match ($status) {
            'dead_stock' => ['label' => 'Dead Stock (0 / 30h)', 'class' => 'is-danger'],
            'slow_moving' => ['label' => 'Slow-Moving (<=2 / 30h)', 'class' => 'is-warning'],
            'fast_moving' => ['label' => 'Laku Cepat', 'class' => 'is-success'],
            'steady' => ['label' => 'Stabil', 'class' => 'is-muted'],
            default => ['label' => 'Stok Kosong', 'class' => 'is-muted'],
        };
    }

    /**
     * @return array{label: string, hint: string}
     */
    protected function classifyQuadrant(string $movementStatus, float $marginPct, float $healthyThreshold): array
    {
        $isHighVolume = in_array($movementStatus, ['fast_moving', 'steady'], true);
        $isHealthyMargin = $marginPct >= $healthyThreshold;

        if ($isHighVolume && $isHealthyMargin) {
            return [
                'label' => 'Andalan (Star)',
                'hint' => 'Jaga ketersediaan display & pertahankan harga.',
            ];
        }

        if ($isHighVolume && ! $isHealthyMargin) {
            return [
                'label' => 'Volume Driver',
                'hint' => 'Laku keras, evaluasi naikkan harga Rp 1.000 bertahap.',
            ];
        }

        if (! $isHighVolume && $isHealthyMargin) {
            return [
                'label' => 'Margin Tinggi',
                'hint' => 'Margin baik tapi perputaran lambat, cocok untuk promo/bundling.',
            ];
        }

        return [
            'label' => 'Perlu Evaluasi',
            'hint' => 'Perputaran lambat & margin rendah, tinjau harga atau promo.',
        ];
    }
}
