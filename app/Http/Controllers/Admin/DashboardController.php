<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBatch;
use App\Services\Sales\SalesTrafficAnalyticsService;
use App\Support\DashboardCache;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        SalesTrafficAnalyticsService $trafficAnalyticsService
    ) {
        $today = Carbon::today();
        $todayStart = $today->copy()->startOfDay();
        $todayEnd = $today->copy()->endOfDay();
        $todayDateStr = $today->toDateString();

        $dailyMetrics = DashboardCache::rememberForToday(
            DashboardCache::KEY_DAILY_AGGREGATES,
            300,
            function () use ($todayStart, $todayEnd, $todayDateStr): array {
                /*
                |--------------------------------------------------------------------------
                | Sales Summary
                |--------------------------------------------------------------------------
                */
                $salesAggregates = Sale::query()
                    ->whereBetween('created_at', [$todayStart, $todayEnd])
                    ->selectRaw("
                        COUNT(CASE WHEN status = 'completed' THEN 1 END) as today_transactions,
                        COALESCE(SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END), 0) as today_sales,
                        COUNT(CASE WHEN status = 'void' THEN 1 END) as today_void_transactions,
                        COALESCE(SUM(CASE WHEN status = 'void' THEN total ELSE 0 END), 0) as today_void_amount
                    ")
                    ->first();

                $todayTransactions = (int) ($salesAggregates->today_transactions ?? 0);
                $todaySales = (float) ($salesAggregates->today_sales ?? 0);
                $todayVoidTransactions = (int) ($salesAggregates->today_void_transactions ?? 0);
                $todayVoidAmount = (float) ($salesAggregates->today_void_amount ?? 0);

                $todayGrossProfit = SaleItem::join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->whereBetween('sales.created_at', [$todayStart, $todayEnd])
                    ->where('sales.status', 'completed')
                    ->selectRaw('COALESCE(SUM(sale_items.subtotal - (sale_items.qty * sale_items.cost_price)), 0) as gross_profit')
                    ->value('gross_profit') ?? 0;

                $averageTransaction = $todayTransactions > 0
                    ? $todaySales / $todayTransactions
                    : 0;

                /*
                |--------------------------------------------------------------------------
                | Purchase Summary
                |--------------------------------------------------------------------------
                */
                $purchaseAggregates = Purchase::query()
                    ->where('purchase_date', $todayDateStr)
                    ->selectRaw("
                        COUNT(CASE WHEN status = 'completed' THEN 1 END) as today_purchase_transactions,
                        COALESCE(SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END), 0) as today_purchase_amount,
                        COUNT(CASE WHEN status = 'void' THEN 1 END) as today_void_purchase_transactions,
                        COALESCE(SUM(CASE WHEN status = 'void' THEN total ELSE 0 END), 0) as today_void_purchase_amount
                    ")
                    ->first();

                $todayPurchaseTransactions = (int) ($purchaseAggregates->today_purchase_transactions ?? 0);
                $todayPurchaseAmount = (float) ($purchaseAggregates->today_purchase_amount ?? 0);
                $todayVoidPurchaseTransactions = (int) ($purchaseAggregates->today_void_purchase_transactions ?? 0);
                $todayVoidPurchaseAmount = (float) ($purchaseAggregates->today_void_purchase_amount ?? 0);

                $todayPurchaseQty = Purchase::join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
                    ->where('purchases.purchase_date', $todayDateStr)
                    ->where('purchases.status', 'completed')
                    ->sum('purchase_items.qty');

                /*
                |--------------------------------------------------------------------------
                | Inventory Summary
                |--------------------------------------------------------------------------
                */
                $productStats = Product::where('is_active', true)
                    ->selectRaw('
                        COUNT(*) as total_products,
                        COUNT(CASE WHEN stock <= minimum_stock THEN 1 END) as low_stock_products,
                        COUNT(CASE WHEN stock = 0 THEN 1 END) as out_of_stock_products
                    ')
                    ->first();

                $totalProducts = (int) ($productStats->total_products ?? 0);
                $lowStockProducts = (int) ($productStats->low_stock_products ?? 0);
                $outOfStockProducts = (int) ($productStats->out_of_stock_products ?? 0);

                $fifoStats = StockBatch::where('qty_remaining', '>', 0)
                    ->selectRaw('
                        COALESCE(SUM(qty_remaining), 0) as total_qty,
                        COALESCE(SUM(qty_remaining * cost_price), 0) as total_value
                    ')
                    ->first();

                $totalFifoStockQty = (int) ($fifoStats->total_qty ?? 0);
                $totalFifoStockValue = (float) ($fifoStats->total_value ?? 0);

                $splitPaymentBreakdown = SalePayment::query()
                    ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                    ->whereBetween('sales.created_at', [$todayStart, $todayEnd])
                    ->where('sales.status', 'completed')
                    ->where('sales.payment_method', 'split')
                    ->selectRaw("
                        sale_payments.payment_method,
                        SUM(
                            CASE
                                WHEN sale_payments.payment_method = 'cash'
                                    THEN sale_payments.amount - sales.change_amount
                                ELSE sale_payments.amount
                            END
                        ) as total_amount
                    ")
                    ->groupBy('sale_payments.payment_method')
                    ->pluck('total_amount', 'payment_method')
                    ->toArray();

                return [
                    'todayTransactions' => $todayTransactions,
                    'todaySales' => $todaySales,
                    'todayGrossProfit' => (float) $todayGrossProfit,
                    'todayVoidTransactions' => $todayVoidTransactions,
                    'todayVoidAmount' => $todayVoidAmount,
                    'averageTransaction' => (float) $averageTransaction,
                    'todayPurchaseTransactions' => $todayPurchaseTransactions,
                    'todayPurchaseAmount' => $todayPurchaseAmount,
                    'todayPurchaseQty' => (int) $todayPurchaseQty,
                    'todayVoidPurchaseTransactions' => $todayVoidPurchaseTransactions,
                    'todayVoidPurchaseAmount' => $todayVoidPurchaseAmount,
                    'totalProducts' => $totalProducts,
                    'lowStockProducts' => $lowStockProducts,
                    'outOfStockProducts' => $outOfStockProducts,
                    'totalFifoStockQty' => $totalFifoStockQty,
                    'totalFifoStockValue' => $totalFifoStockValue,
                    'splitPaymentBreakdown' => $splitPaymentBreakdown,
                ];
            }
        );

        $lowStockList = Product::with([
            'category',
            'lastStockUpdatedBy',
        ])
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->orderBy('stock', 'asc')
            ->take(10)
            ->get();

        $latestSales = Sale::with(['soldBy', 'payments'])
            ->latest()
            ->take(10)
            ->get();

        $latestPurchases = Purchase::with(['supplier', 'createdBy'])
            ->latest('purchase_date')
            ->latest('id')
            ->take(5)
            ->get();

        $paymentSummary = Sale::query()
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->where('status', 'completed')
            ->select('payment_method')
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('SUM(total) as total_amount')
            ->groupBy('payment_method')
            ->orderByRaw("
                CASE payment_method
                    WHEN 'cash' THEN 1
                    WHEN 'qris' THEN 2
                    WHEN 'transfer' THEN 3
                    WHEN 'split' THEN 4
                    ELSE 5
                END")
            ->get();

        $topProductsToday = SaleItem::select(
            'products.name as product_name',
            DB::raw('SUM(sale_items.qty) as total_qty'),
            DB::raw('SUM(sale_items.subtotal) as total_sales')
        )
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereBetween('sales.created_at', [$todayStart, $todayEnd])
            ->where('sales.status', 'completed')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total_qty')
            ->take(5)
            ->get();

        $todayShiftIdsOrdered = CashierShift::query()
            ->whereBetween('opened_at', [$todayStart, $todayEnd])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->pluck('id')
            ->values();

        $todayShiftCount = $todayShiftIdsOrdered->count();

        $openShifts = CashierShift::open()
            ->with('user:id,name,role')
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get()
            ->map(function (CashierShift $shift) use ($todayShiftIdsOrdered) {
                $dailyIndex = $todayShiftIdsOrdered->search($shift->id);
                $dailySequence = $dailyIndex !== false ? ($dailyIndex + 1) : null;
                $openedAt = $shift->opened_at;
                $isCrossDay = $openedAt ? ! $openedAt->isToday() : false;

                $durationLabel = '-';
                if ($openedAt) {
                    $diff = $openedAt->diff(now());
                    if ($diff->days > 0) {
                        $durationLabel = "{$diff->days} hr {$diff->h} jam";
                    } elseif ($diff->h > 0) {
                        $durationLabel = "{$diff->h} jam {$diff->i} mnt";
                    } else {
                        $durationLabel = max(0, (int) $diff->i).' mnt';
                    }
                }

                $roleLabel = match ($shift->user?->role) {
                    'admin' => 'Administrator',
                    'supervisor' => 'Supervisor',
                    default => 'Kasir',
                };

                return [
                    'id' => $shift->id,
                    'cashier_name' => $shift->user?->name ?? 'Kasir',
                    'cashier_role_label' => $roleLabel,
                    'opened_time' => $openedAt?->format('H:i') ?? '-',
                    'opened_date' => $openedAt?->translatedFormat('d M Y') ?? '-',
                    'duration_label' => $durationLabel,
                    'daily_sequence' => $dailySequence,
                    'is_cross_day' => $isCrossDay,
                    'shift_label' => $dailySequence !== null
                        ? "Shift ke-{$dailySequence} · #{$shift->id}"
                        : "Shift Lintas Hari · #{$shift->id}",
                ];
            });

        $canViewTrafficAnalytics = $request->user()?->isSupervisorOrAdmin() ?? false;
        $salesTraffic = null;

        if ($canViewTrafficAnalytics) {
            $trafficPeriod = (string) $request->query('traffic_period', '7d');
            $trafficStartDate = $request->query('traffic_start_date');
            $trafficEndDate = $request->query('traffic_end_date');

            $trafficCacheKey = (! is_string($trafficStartDate) || $trafficStartDate === '')
                && (! is_string($trafficEndDate) || $trafficEndDate === '')
                ? DashboardCache::trafficKeyForPeriod($trafficPeriod)
                : null;

            if ($trafficCacheKey !== null) {
                $salesTraffic = DashboardCache::rememberForToday(
                    $trafficCacheKey,
                    300,
                    fn (): array => $trafficAnalyticsService->analyze($trafficPeriod, null, null)
                );
            } else {
                $salesTraffic = $trafficAnalyticsService->analyze(
                    $trafficPeriod,
                    is_string($trafficStartDate) ? $trafficStartDate : null,
                    is_string($trafficEndDate) ? $trafficEndDate : null
                );
            }
        }

        return view('admin.dashboard', [
            ...$dailyMetrics,
            'lowStockList' => $lowStockList,
            'latestSales' => $latestSales,
            'latestPurchases' => $latestPurchases,
            'paymentSummary' => $paymentSummary,
            'topProductsToday' => $topProductsToday,
            'openShifts' => $openShifts,
            'todayShiftCount' => $todayShiftCount,
            'canViewTrafficAnalytics' => $canViewTrafficAnalytics,
            'salesTraffic' => $salesTraffic,
        ]);
    }
}
