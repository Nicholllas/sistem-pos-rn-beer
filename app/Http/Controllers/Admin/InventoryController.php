<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockBatchTransfer;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\DashboardCache;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function stockIn()
    {
        $products = Product::with('category')->active()->orderBy('name')->get();

        return view('admin.inventory.stock-in', compact('products'));
    }

    public function storeStockIn(Request $request)
    {
        $request->merge(['note' => $this->normalizeNote($request->note)]);

        $validated = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'qty' => ['required', 'integer', 'min:1'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated) {
            $product = Product::whereKey($validated['product_id'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->firstOrFail();

            $qty = (int) $validated['qty'];
            $costPrice = (float) $validated['cost_price'];
            $previousStock = $product->stock;
            $newStock = $previousStock + $qty;

            $product->update([
                'stock' => $newStock,
                'cost_price' => $costPrice,
                'last_stock_updated_by' => Auth::id(),
                'last_stock_updated_at' => now(),
                'updated_by' => Auth::id(),
            ]);

            $stockBatch = StockBatch::create([
                'product_id' => $product->id,
                'source_type' => 'stock_in',
                'source_id' => null,
                'qty_in' => $qty,
                'qty_remaining' => $qty,
                'cost_price' => $costPrice,
                'batch_date' => now()->toDateString(),
                'created_by' => Auth::id(),
            ]);

            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'in',
                'qty' => $qty,
                'previous_stock' => $previousStock,
                'new_stock' => $newStock,
                'note' => ($validated['note'] ?? 'Stok masuk manual')
                    .' | Batch FIFO #'.$stockBatch->id
                    .' | Modal: Rp '.number_format($costPrice, 0, ',', '.'),
                'created_by' => Auth::id(),
            ]);

            ActivityLog::create([
                'user_id' => Auth::id(),
                'module' => 'Inventory',
                'action' => 'stock_in',
                'description' => "Stok masuk manual {$product->name} (+{$qty} unit, modal: Rp ".number_format($costPrice, 0, ',', '.').')',
                'ip_address' => request()->ip(),
            ]);
        });

        DashboardCache::flush();

        return redirect()->route('admin.inventory.stock-in')->with('success', 'Stok masuk berhasil disimpan dan batch FIFO sudah dibuat.');
    }

    public function adjustment()
    {
        $products = Product::with('category')->active()->orderBy('name')->get();

        return view('admin.inventory.adjustment', compact('products'));
    }

    public function storeAdjustment(Request $request)
    {
        $request->merge(['note' => $this->normalizeNote($request->note)]);

        $rules = [
            'product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'actual_stock' => ['required', 'integer', 'min:0'],
            'note' => ['required', 'string', 'max:1000'],
        ];

        $authorizedSupervisor = null;
        if (! Auth::user()->canAuthorizeCashier()) {
            $rules['supervisor_pin'] = ['required', 'string'];
        }

        $validated = $request->validate($rules, [
            'supervisor_pin.required' => 'PIN Supervisor wajib diisi untuk otorisasi penyesuaian stok oleh kasir.',
        ]);

        if (! Auth::user()->canAuthorizeCashier()) {
            $authorizedSupervisor = User::verifySupervisorPin($validated['supervisor_pin']);

            if (! $authorizedSupervisor) {
                throw ValidationException::withMessages([
                    'supervisor_pin' => 'PIN Supervisor tidak valid atau tidak memiliki hak akses otorisasi.',
                ]);
            }
        }

        $hasChanged = false;

        DB::transaction(function () use ($validated, $authorizedSupervisor, &$hasChanged) {
            $product = Product::whereKey($validated['product_id'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->firstOrFail();

            $previousStock = (int) $product->stock;
            $newStock = (int) $validated['actual_stock'];
            $difference = $newStock - $previousStock;

            if ($difference === 0) {
                return;
            }

            $hasChanged = true;

            if ($difference > 0) {
                $costPrice = (float) ($product->cost_price ?? 0);
                $stockBatch = StockBatch::create([
                    'product_id' => $product->id,
                    'source_type' => 'adjustment',
                    'source_id' => null,
                    'qty_in' => $difference,
                    'qty_remaining' => $difference,
                    'cost_price' => $costPrice,
                    'batch_date' => now()->toDateString(),
                    'created_by' => Auth::id(),
                ]);

                $movementNote = $validated['note']
                    .' | Penyesuaian stok tambah'
                    .' | Batch FIFO #'.$stockBatch->id
                    .' | Modal: Rp '.number_format($costPrice, 0, ',', '.');
            } else {
                $usedBatches = $this->reduceFifoBatchesForAdjustment($product, abs($difference));
                $batchNotes = collect($usedBatches)
                    ->map(fn ($b) => 'Batch FIFO #'.$b['stock_batch_id'].' qty '.$b['qty'])
                    ->implode(', ');

                $movementNote = $validated['note'].' | Penyesuaian stok kurang | '.$batchNotes;
            }

            $product->update([
                'stock' => $newStock,
                'last_stock_updated_by' => Auth::id(),
                'last_stock_updated_at' => now(),
                'updated_by' => Auth::id(),
            ]);

            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'adjustment',
                'qty' => $difference,
                'previous_stock' => $previousStock,
                'new_stock' => $newStock,
                'note' => $movementNote,
                'created_by' => Auth::id(),
            ]);

            $authNote = $authorizedSupervisor ? ' (Diotorisasi oleh Supervisor: '.$authorizedSupervisor->name.')' : '';

            ActivityLog::create([
                'user_id' => Auth::id(),
                'module' => 'Inventory',
                'action' => 'adjustment',
                'description' => "Penyesuaian stok {$product->name} dari {$previousStock} menjadi {$newStock} (selisih: {$difference}). Alasan: {$validated['note']}{$authNote}",
                'ip_address' => request()->ip(),
            ]);
        });

        DashboardCache::flush();

        $message = $hasChanged
            ? 'Penyesuaian stok berhasil disimpan dan batch FIFO sudah disesuaikan.'
            : 'Stok tidak berubah karena stok fisik sama dengan stok sistem.';

        return redirect()->route('admin.inventory.adjustment')->with('success', $message);
    }

    public function lowStock()
    {
        $products = Product::with(['category', 'lastStockUpdatedBy'])
            ->active()
            ->lowStock()
            ->orderBy('stock')
            ->paginate(10);

        return view('admin.inventory.low-stock', compact('products'));
    }

    public function logs(Request $request)
    {
        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'type' => [
                'nullable',
                Rule::in([
                    'in',
                    'out',
                    'adjustment',
                ]),
            ],

            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id'),
            ],

            'start_date' => [
                'nullable',
                'date',
            ],

            'end_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
        ]);

        $search = isset($validated['search'])
            ? trim($validated['search'])
            : null;

        $query = StockMovement::query()
            ->with([
                'product.category',
                'createdBy',
            ])

            /*
             * Pencarian produk, SKU, barcode,
             * catatan, atau ID log.
             */
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->where('note', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where(function ($productQuery) use ($search) {
                                $productQuery
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('sku', 'like', "%{$search}%")
                                    ->orWhere('barcode', 'like', "%{$search}%");
                            });
                        });

                    /*
                     * Izinkan pencarian berdasarkan ID log
                     * ketika input berupa angka.
                     */
                    if (ctype_digit($search)) {
                        $query->orWhereKey((int) $search);
                    }
                });
            })

            /*
             * Filter jenis pergerakan.
             *
             * Beberapa data lama mungkin menggunakan "adjust",
             * sedangkan data baru menggunakan "adjustment".
             */
            ->when(
                $validated['type'] ?? null,
                function ($query, string $type) {
                    if ($type === 'adjustment') {
                        $query->whereIn('type', [
                            'adjust',
                            'adjustment',
                        ]);

                        return;
                    }

                    $query->where('type', $type);
                }
            )

            /*
             * Filter user yang melakukan perubahan stok.
             */
            ->when(
                $validated['user_id'] ?? null,
                fn ($query, $userId) => $query->where(
                    'created_by',
                    $userId
                )
            )

            /*
             * Filter tanggal awal.
             */
            ->when(
                $validated['start_date'] ?? null,
                fn ($query, $startDate) => $query->where(
                    'created_at',
                    '>=',
                    Carbon::parse($startDate)->startOfDay()
                )
            )

            /*
             * Filter tanggal akhir.
             */
            ->when(
                $validated['end_date'] ?? null,
                fn ($query, $endDate) => $query->where(
                    'created_at',
                    '<=',
                    Carbon::parse($endDate)->endOfDay()
                )
            );

        $stockMovements = $query
            ->latest('created_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        /*
         * User aktif maupun nonaktif tetap ditampilkan
         * karena log lama mungkin dibuat oleh user nonaktif.
         */
        $users = User::query()
            ->select([
                'id',
                'name',
                'is_active',
            ])
            ->orderBy('name')
            ->get();

        return view('admin.inventory.logs', compact(
            'stockMovements',
            'users'
        ));
    }

    public function batches(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['nullable', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'source_type' => ['nullable', Rule::in(['initial_stock', 'stock_in', 'purchase', 'adjustment', 'sale_void'])],
            'status' => ['nullable', Rule::in(['active', 'empty'])],
        ]);

        $products = Product::with('category')->orderBy('name')->get();

        $sourceLabels = [
            'initial_stock' => 'Stok Awal',
            'stock_in' => 'Stok Masuk Manual',
            'purchase' => 'Pembelian Stok',
            'adjustment' => 'Penyesuaian Stok',
            'sale_void' => 'Void Penjualan',
        ];

        $query = StockBatch::with(['product.category', 'createdBy', 'boxUpdatedBy'])
            ->when(! empty($validated['product_id']), fn ($q) => $q->where('product_id', $validated['product_id']))
            ->when(! empty($validated['source_type']), fn ($q) => $q->where('source_type', $validated['source_type']))
            ->when(! empty($validated['status']), function ($q) use ($validated) {
                $validated['status'] === 'active'
                    ? $q->where('qty_remaining', '>', 0)
                    : $q->where('qty_remaining', '<=', 0);
            });

        $batchStats = (clone $query)
            ->selectRaw('
                COUNT(*) as total_batches,
                COUNT(CASE WHEN qty_remaining > 0 THEN 1 END) as active_batches,
                COUNT(CASE WHEN qty_remaining <= 0 THEN 1 END) as empty_batches,
                COALESCE(SUM(qty_remaining), 0) as total_remaining_qty,
                COALESCE(SUM(qty_remaining * cost_price), 0) as total_remaining_value
            ')
            ->first();

        $totalBatches = (int) ($batchStats->total_batches ?? 0);
        $activeBatches = (int) ($batchStats->active_batches ?? 0);
        $emptyBatches = (int) ($batchStats->empty_batches ?? 0);
        $totalRemainingQty = (int) ($batchStats->total_remaining_qty ?? 0);
        $totalRemainingValue = (float) ($batchStats->total_remaining_value ?? 0);

        $batches = $query->orderByDesc('batch_date')->orderByDesc('id')->paginate(15)->withQueryString();

        $batches->getCollection()
            ->where('source_type', 'purchase')
            ->load('purchaseItem.purchase');

        return view('admin.inventory.batches', compact(
            'batches',
            'products',
            'sourceLabels',
            'totalBatches',
            'activeBatches',
            'emptyBatches',
            'totalRemainingQty',
            'totalRemainingValue',
        ));
    }

    public function displayRestock(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'focus' => ['nullable', Rule::in(['with_warehouse', 'needs_display', 'low_display', 'all'])],
        ]);

        $focus = $validated['focus'] ?? 'with_warehouse';
        $search = trim((string) ($validated['search'] ?? ''));
        $categoryId = ! empty($validated['category_id']) ? (int) $validated['category_id'] : null;

        $categories = Category::orderBy('name')->get(['id', 'name']);

        $allActiveProducts = Product::with('category')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $batchesByProduct = StockBatch::query()
            ->whereIn('product_id', $allActiveProducts->pluck('id'))
            ->where('qty_remaining', '>', 0)
            ->orderBy('batch_date')
            ->orderBy('id')
            ->get()
            ->groupBy('product_id');

        $needsDisplayCount = 0;
        $lowDisplayCount = 0;
        $totalDisplayUnits = 0;
        $totalWarehouseUnits = 0;

        $rows = $allActiveProducts->map(function (Product $product) use (
            $batchesByProduct,
            &$needsDisplayCount,
            &$lowDisplayCount,
            &$totalDisplayUnits,
            &$totalWarehouseUnits
        ) {
            $batches = $batchesByProduct->get($product->id, collect());
            $displayStock = (int) $batches->sum(fn (StockBatch $batch) => $batch->qtyOnDisplay());
            $warehouseStock = (int) $batches->sum(fn (StockBatch $batch) => $batch->qtyInWarehouseBox());
            $warehouseBatches = $batches->filter(fn (StockBatch $batch) => $batch->qtyInWarehouseBox() > 0)->values();

            /** @var StockBatch|null $priorityBatch */
            $priorityBatch = $warehouseBatches->first();

            $totalDisplayUnits += $displayStock;
            $totalWarehouseUnits += $warehouseStock;

            $isEmptyDisplay = $displayStock === 0 && $warehouseStock > 0;
            $isLowDisplay = $displayStock > 0 && $displayStock <= (int) $product->minimum_stock && $warehouseStock > 0;

            if ($isEmptyDisplay) {
                $needsDisplayCount++;
            }

            if ($isLowDisplay) {
                $lowDisplayCount++;
            }

            return [
                'product' => $product,
                'total_stock' => (int) $product->stock,
                'display_stock' => $displayStock,
                'warehouse_stock' => $warehouseStock,
                'priority_batch' => $priorityBatch,
                'priority_box_qty' => $priorityBatch ? $priorityBatch->qtyInWarehouseBox() : 0,
                'warehouse_batches_count' => $warehouseBatches->count(),
                'is_empty_display' => $isEmptyDisplay,
                'is_low_display' => $isLowDisplay,
            ];
        });

        $filtered = $rows
            ->filter(function (array $row) use ($focus, $search, $categoryId) {
                /** @var Product $product */
                $product = $row['product'];

                if ($categoryId !== null && (int) $product->category_id !== $categoryId) {
                    return false;
                }

                if ($search !== '') {
                    $needle = mb_strtolower($search);
                    $haystackName = mb_strtolower((string) $product->name);
                    $haystackSku = mb_strtolower((string) ($product->sku ?? ''));

                    if (! str_contains($haystackName, $needle) && ! str_contains($haystackSku, $needle)) {
                        return false;
                    }
                }

                return match ($focus) {
                    'needs_display' => $row['is_empty_display'],
                    'low_display' => $row['warehouse_stock'] > 0 && ($row['is_empty_display'] || $row['is_low_display']),
                    'with_warehouse' => $row['warehouse_stock'] > 0,
                    default => $row['total_stock'] > 0 || $row['warehouse_stock'] > 0,
                };
            })
            ->sortBy(function (array $row) {
                $priorityRank = match (true) {
                    $row['is_empty_display'] => 0,
                    $row['is_low_display'] => 1,
                    $row['warehouse_stock'] > 0 => 2,
                    default => 3,
                };

                return [
                    $priorityRank,
                    $row['display_stock'],
                    mb_strtolower((string) $row['product']->name),
                ];
            })
            ->values();

        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pagedItems = $filtered->forPage($currentPage, $perPage)->values();

        $items = new LengthAwarePaginator(
            $pagedItems,
            $filtered->count(),
            $perPage,
            $currentPage,
            [
                'path' => route('admin.inventory.display-restock'),
                'query' => $request->query(),
            ]
        );

        return view('admin.inventory.display-restock', compact(
            'items',
            'categories',
            'focus',
            'needsDisplayCount',
            'lowDisplayCount',
            'totalDisplayUnits',
            'totalWarehouseUnits'
        ));
    }

    public function showBatch(StockBatch $batch)
    {
        $batch->load([
            'product.category',
            'createdBy',
            'boxUpdatedBy',
            'transfers.createdBy',
        ]);

        if ($batch->source_type === 'purchase' && $batch->source_id) {
            $batch->load('purchaseItem.purchase.supplier');
        }

        $blockingBatches = $batch->blockingOlderWarehouseBatches();

        $activeProductBatches = StockBatch::query()
            ->where('product_id', $batch->product_id)
            ->where('qty_remaining', '>', 0)
            ->orderBy('batch_date')
            ->orderBy('id')
            ->get();

        $canViewCost = Auth::user()->isSupervisorOrAdmin();

        return view('admin.inventory.batch-show', compact(
            'batch',
            'blockingBatches',
            'activeProductBatches',
            'canViewCost',
        ));
    }

    public function transferBatchToDisplay(Request $request, StockBatch $batch)
    {
        $request->merge(['note' => $this->normalizeNote($request->input('note'))]);

        $validated = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'qty.required' => 'Jumlah unit yang diambil ke display wajib diisi.',
            'qty.integer' => 'Jumlah unit harus berupa bilangan bulat.',
            'qty.min' => 'Minimal ambil 1 unit untuk dipindah ke display.',
        ]);

        $result = DB::transaction(function () use ($request, $batch, $validated) {
            $lockedBatch = StockBatch::query()
                ->with('product')
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Lock all active FIFO batches of the same product to prevent concurrent queue bypass
            StockBatch::query()
                ->where('product_id', $lockedBatch->product_id)
                ->where('qty_remaining', '>', 0)
                ->lockForUpdate()
                ->get();

            $blockingBatches = $lockedBatch->blockingOlderWarehouseBatches();

            if ($blockingBatches->isNotEmpty()) {
                $oldest = $blockingBatches->first();

                throw ValidationException::withMessages([
                    'qty' => sprintf(
                        'Blokir FIFO: Masih ada Batch #%d (Tgl %s, sisa %d unit di dalam kardus gudang). Habiskan dus batch tersebut terlebih dahulu sebelum membuka Batch #%d.',
                        $oldest->id,
                        $oldest->batch_date?->format('d/m/Y') ?? '-',
                        $oldest->qtyInWarehouseBox(),
                        $lockedBatch->id
                    ),
                ]);
            }

            $availableInBox = $lockedBatch->qtyInWarehouseBox();

            if ($availableInBox <= 0) {
                throw ValidationException::withMessages([
                    'qty' => "Dus Batch #{$lockedBatch->id} sudah habis. Seluruh unit telah dipindahkan ke display atau terjual.",
                ]);
            }

            $qty = (int) $validated['qty'];

            if ($qty > $availableInBox) {
                throw ValidationException::withMessages([
                    'qty' => "Jumlah pengambilan ({$qty} unit) melebihi sisa stok di dalam kardus ({$availableInBox} unit).",
                ]);
            }

            $newTaken = $lockedBatch->effectiveTakenFromBox() + $qty;
            $remainingInBox = max(0, (int) $lockedBatch->qty_in - $newTaken);

            $lockedBatch->update([
                'qty_taken_from_box' => $newTaken,
                'box_opened_at' => $lockedBatch->box_opened_at ?? now(),
                'box_emptied_at' => $remainingInBox === 0 ? now() : null,
                'box_updated_by' => Auth::id(),
            ]);

            StockBatchTransfer::create([
                'stock_batch_id' => $lockedBatch->id,
                'qty' => $qty,
                'direction' => 'to_display',
                'note' => $validated['note'] ?? null,
                'created_by' => Auth::id(),
            ]);

            ActivityLog::create([
                'user_id' => Auth::id(),
                'module' => 'Inventory',
                'action' => 'box_to_display',
                'description' => sprintf(
                    'Ambil %d unit %s dari Batch #%d ke display (Sisa kardus: %d unit)',
                    $qty,
                    $lockedBatch->product?->name ?? 'Produk',
                    $lockedBatch->id,
                    $remainingInBox
                ),
                'ip_address' => $request->ip(),
            ]);

            return [
                'qty' => $qty,
                'remaining_in_box' => $remainingInBox,
                'on_display' => $lockedBatch->qtyOnDisplay(),
            ];
        });

        $message = $result['remaining_in_box'] === 0
            ? "Berhasil mengambil {$result['qty']} unit ke display. Status dus Batch #{$batch->id} sekarang DUS HABIS."
            : "Berhasil mengambil {$result['qty']} unit ke display. Sisa di kardus: {$result['remaining_in_box']} unit, di display: {$result['on_display']} unit.";

        DashboardCache::flush();

        if ($request->input('redirect_to') === 'display-restock') {
            return redirect()
                ->to(url()->previous() ?: route('admin.inventory.display-restock'))
                ->with('success', $message);
        }

        return redirect()
            ->route('admin.inventory.batches.show', $batch)
            ->with('success', $message);
    }

    public function printBatchLabel(StockBatch $batch)
    {
        $batch->load(['product.category']);

        if ($batch->source_type === 'purchase' && $batch->source_id) {
            $batch->load('purchaseItem.purchase.supplier');
        }

        $purchase = $batch->sourcePurchase();

        $labels = collect([[
            'batch' => $batch,
            'product' => $batch->product,
            'purchase' => $purchase,
            'qrSvg' => StockBatch::generateQrSvg(route('admin.inventory.batches.show', $batch)),
        ]]);

        return view('admin.inventory.batch-labels', compact('labels', 'purchase', 'batch'));
    }

    private function reduceFifoBatchesForAdjustment(Product $product, int $qty): array
    {
        $remainingQty = $qty;
        $usedBatches = [];

        $batches = StockBatch::where('product_id', $product->id)
            ->where('qty_remaining', '>', 0)
            ->orderBy('batch_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            if ($remainingQty <= 0) {
                break;
            }

            $takenQty = min($remainingQty, (int) $batch->qty_remaining);

            $batch->update(['qty_remaining' => (int) $batch->qty_remaining - $takenQty]);

            $usedBatches[] = [
                'stock_batch_id' => $batch->id,
                'qty' => $takenQty,
                'cost_price' => (float) $batch->cost_price,
                'subtotal_cost' => $takenQty * (float) $batch->cost_price,
            ];

            $remainingQty -= $takenQty;
        }

        if ($remainingQty > 0) {
            throw ValidationException::withMessages([
                'actual_stock' => "Batch FIFO produk {$product->name} tidak cukup untuk penyesuaian stok. Silakan cek sinkronisasi stock_batches.",
            ]);
        }

        return $usedBatches;
    }

    private function normalizeNote(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', strip_tags($value)));

        return $value === '' ? null : $value;
    }
}
