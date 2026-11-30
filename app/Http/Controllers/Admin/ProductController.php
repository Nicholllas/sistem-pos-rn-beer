<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Services\Products\ProductPricingAnalyticsService;
use App\Support\DashboardCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request, ProductPricingAnalyticsService $pricingAnalyticsService)
    {
        $query = Product::query()
            ->with(['category', 'createdBy', 'updatedBy'])
            ->withCount(['saleItems', 'purchaseItems', 'stockMovements', 'stockBatches']);

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('variant', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('packaging_type')) {
            if ($request->packaging_type === 'none') {
                $query->whereNull('packaging_type');
            } else {
                $query->where('packaging_type', $request->packaging_type);
            }
        }

        if ($request->filled('stock_status')) {
            match ($request->stock_status) {
                'out_of_stock' => $query->where('stock', '<=', 0),
                'low_stock' => $query->where('stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock'),
                'in_stock' => $query->whereColumn('stock', '>', 'minimum_stock'),
                default => null,
            };
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $products = $query->latest()->paginate(10)->withQueryString();

        $categories = Category::orderBy('name')->get();
        $pricingAlerts = $pricingAnalyticsService->getIndexAlertSummary();

        return view('admin.products.index', compact('products', 'categories', 'pricingAlerts'));
    }

    public function analytics(Request $request, ProductPricingAnalyticsService $pricingAnalyticsService)
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['7', '30', '90'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'alert' => ['nullable', Rule::in(['needs_review', 'cost_up', 'thin_margin', 'dead_stock', 'slow_moving', 'healthy'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $periodDays = (int) ($validated['period'] ?? 30);
        $categoryId = ! empty($validated['category_id']) ? (int) $validated['category_id'] : null;
        $alertFilter = $validated['alert'] ?? null;
        $search = $validated['search'] ?? null;

        $analytics = $pricingAnalyticsService->analyze($periodDays, $categoryId, $alertFilter, $search);

        $allItems = $analytics['items'];
        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pagedItems = $allItems->forPage($currentPage, $perPage)->values();

        $items = new LengthAwarePaginator(
            $pagedItems,
            $allItems->count(),
            $perPage,
            $currentPage,
            [
                'path' => route('admin.products.analytics'),
                'query' => $request->query(),
            ]
        );

        $categories = Category::orderBy('name')->get(['id', 'name']);

        return view('admin.products.analytics', [
            'items' => $items,
            'summary' => $analytics['summary'],
            'periodDays' => $analytics['period_days'],
            'periodStart' => $analytics['period_start'],
            'periodEnd' => $analytics['period_end'],
            'categories' => $categories,
            'alertFilter' => $alertFilter,
        ]);
    }

    public function create()
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.products.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProduct($request);
        $sku = $this->generateSku(
            $validated['brand'],
            $validated['variant'],
            $validated['packaging_type'] ?? null,
            $validated['size'],
            $validated['unit']
        );

        if (Product::where('sku', $sku)->whereNull('deleted_at')->exists()) {
            return back()
                ->withErrors([
                    'brand' => "Produk dengan kombinasi identitas ini sudah ada (SKU: {$sku}).",
                ])
                ->withInput();
        }

        $created = Product::create([
            ...$this->productFields($request, $validated, $sku),
            'stock' => 0,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        ActivityLog::create([
            'user_id' => Auth::id(),
            'module' => 'Products',
            'action' => 'create',
            'description' => "Menambahkan produk baru {$created->name} (SKU: {$created->sku}, Harga: Rp ".number_format((float) $created->price, 0, ',', '.').')',
            'ip_address' => $request->ip(),
        ]);

        DashboardCache::flush();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk berhasil dibuat. Stok awal produk adalah 0.');
    }

    public function edit(Product $product, ProductPricingAnalyticsService $pricingAnalyticsService)
    {
        $product->load(['category', 'createdBy', 'updatedBy', 'lastStockUpdatedBy']);

        $categories = Category::orderBy('name')->get();
        $pricingContext = $pricingAnalyticsService->getProductPricingContext($product);

        return view('admin.products.edit', compact('product', 'categories', 'pricingContext'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $this->validateProduct($request, $product);
        $sku = $this->generateSku(
            $validated['brand'],
            $validated['variant'],
            $validated['packaging_type'] ?? null,
            $validated['size'],
            $validated['unit']
        );

        if (
            Product::where('sku', $sku)
                ->whereNull('deleted_at')
                ->where('id', '!=', $product->id)
                ->exists()
        ) {
            return back()
                ->withErrors([
                    'brand' => "Produk dengan kombinasi identitas ini sudah digunakan produk lain (SKU: {$sku}).",
                ])
                ->withInput();
        }

        $oldPrice = (float) $product->price;
        $product->update([
            ...$this->productFields($request, $validated, $sku, $product),
            'updated_by' => Auth::id(),
        ]);

        $priceChangeDesc = $oldPrice !== (float) $product->price
            ? ' (Harga diubah: Rp '.number_format($oldPrice, 0, ',', '.').' -> Rp '.number_format((float) $product->price, 0, ',', '.').')'
            : '';

        ActivityLog::create([
            'user_id' => Auth::id(),
            'module' => 'Products',
            'action' => 'update',
            'description' => "Memperbarui master produk {$product->name}{$priceChangeDesc}",
            'ip_address' => $request->ip(),
        ]);

        DashboardCache::flush();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk berhasil diubah.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->hasTransactionHistory()) {
            return redirect()
                ->route('admin.products.index')
                ->withErrors([
                    'delete' => 'Produk tidak bisa dihapus karena sudah memiliki histori transaksi, pembelian, batch FIFO, atau log stok. Silakan nonaktifkan produk jika tidak ingin digunakan lagi.',
                ]);
        }

        $product->update(['updated_by' => Auth::id()]);
        $product->delete();

        ActivityLog::create([
            'user_id' => Auth::id(),
            'module' => 'Products',
            'action' => 'delete',
            'description' => "Menghapus produk {$product->name} (ke trash)",
            'ip_address' => request()->ip(),
        ]);

        DashboardCache::flush();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk berhasil dipindahkan ke trash.');
    }

    public function trash()
    {
        $products = Product::onlyTrashed()
            ->with(['category', 'createdBy', 'updatedBy'])
            ->latest()
            ->paginate(10);

        return view('admin.products.trash', compact('products'));
    }

    public function restore(string $id): RedirectResponse
    {
        $product = Product::withTrashed()->findOrFail($id);

        $product->restore();
        $product->update(['updated_by' => Auth::id()]);

        DashboardCache::flush();

        return redirect()
            ->route('admin.products.trash')
            ->with('success', 'Produk berhasil direstore.');
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $request->merge([
            'brand' => $this->normalizeText($request->brand),
            'variant' => $this->normalizeText($request->variant),
            'packaging_type' => $this->normalizeText($request->packaging_type),
            'unit' => $this->normalizeText($request->unit),
            'barcode' => $this->normalizeText($request->barcode),
        ]);

        $barcodeUnique = Rule::unique('products', 'barcode')->whereNull('deleted_at');

        if ($product) {
            $barcodeUnique = $barcodeUnique->ignore($product->id);
        }

        return $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'brand' => ['required', 'string', 'max:100', 'regex:/^[A-Z0-9\s\-\.\+\/]+$/'],
            'variant' => ['required', 'string', 'max:150', 'regex:/^[A-Z0-9\s\-\.\+\/]+$/'],
            'packaging_type' => [
                'nullable',
                'string',
                'max:50',
                Rule::in(['BOTOL BESAR', 'BOTOL KECIL', 'KALENG BESAR', 'KALENG KECIL']),
            ],
            'size' => ['required', 'integer', 'min:1'],
            'unit' => ['required', 'string', 'max:20', 'regex:/^[A-Z]+$/'],
            'barcode' => ['nullable', 'string', 'max:255', 'regex:/^[A-Z0-9\-]+$/', $barcodeUnique],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'price' => ['required', 'numeric', 'min:0', 'gte:cost_price'],
            'minimum_stock' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->validationMessages());
    }

    private function productFields(
        Request $request,
        array $validated,
        string $sku,
        ?Product $product = null
    ): array {
        $imagePath = $product?->image;

        if ($request->hasFile('image')) {
            if ($product?->image) {
                Storage::disk('public')->delete($product->image);
            }

            $imagePath = $request->file('image')->store('products', 'public');
        }

        return [
            'category_id' => $validated['category_id'],
            'brand' => $validated['brand'],
            'variant' => $validated['variant'],
            'packaging_type' => $validated['packaging_type'] ?? null,
            'size' => $validated['size'],
            'unit' => $validated['unit'],
            'name' => $this->generateProductName(
                $validated['brand'],
                $validated['variant'],
                $validated['packaging_type'] ?? null,
                $validated['size'],
                $validated['unit']
            ),
            'sku' => $sku,
            'barcode' => $validated['barcode'] ?? null,
            'cost_price' => $validated['cost_price'],
            'price' => $validated['price'],
            'minimum_stock' => $validated['minimum_stock'],
            'image' => $imagePath,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function validationMessages(): array
    {
        return [
            'brand.regex' => 'Brand hanya boleh berisi huruf, angka, spasi, strip, titik, plus, dan garis miring.',
            'variant.regex' => 'Variant hanya boleh berisi huruf, angka, spasi, strip, titik, plus, dan garis miring.',
            'packaging_type.in' => 'Pilihan jenis kemasan tidak valid.',
            'unit.regex' => 'Satuan hanya boleh berisi huruf kapital.',
            'barcode.regex' => 'Barcode hanya boleh berisi huruf, angka, dan strip.',
            'price.gte' => 'Harga jual tidak boleh lebih kecil dari harga modal.',
        ];
    }

    private function normalizeText(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($value)));
    }

    private function generateProductName(
        string $brand,
        string $variant,
        ?string $packagingType,
        int $size,
        string $unit
    ): string {
        $parts = [$brand, $variant];
        if ($packagingType) {
            $parts[] = $packagingType;
        }
        $parts[] = $size;
        $parts[] = $unit;

        return trim(implode(' ', array_filter($parts)));
    }

    private function brandCode(string $brand): string
    {
        $clean = preg_replace('/[^A-Z0-9]/', '', $brand);

        return mb_substr($clean, 0, 3);
    }

    private function packagingCode(?string $packagingType): ?string
    {
        return match ($packagingType) {
            'BOTOL BESAR' => 'BB',
            'BOTOL KECIL' => 'BK',
            'KALENG BESAR' => 'KB',
            'KALENG KECIL' => 'KK',
            default => null,
        };
    }

    private function variantCode(string $variant): string
    {
        $words = array_values(array_filter(explode(' ', trim($variant))));

        if (empty($words)) {
            return 'VAR';
        }

        if (count($words) === 1) {
            $clean = preg_replace('/[^A-Z0-9]/', '', $words[0]);

            return mb_substr($clean, 0, 3);
        }

        $w1 = preg_replace('/[^A-Z0-9]/', '', $words[0]);
        $w2 = preg_replace('/[^A-Z0-9]/', '', $words[1]);

        if (str_starts_with($w1, 'ANG')) {
            $w2Char = mb_substr($w2, 0, 1);

            return 'AG'.$w2Char;
        }

        if ($w1 === 'BIR') {
            if (str_starts_with($w2, 'HIT')) {
                return 'BHT';
            }
            if (str_starts_with($w2, 'PUT')) {
                return 'BPT';
            }
            $w2Chars = mb_substr($w2, 0, 2);

            return 'B'.$w2Chars;
        }

        if (count($words) >= 3) {
            $w3 = preg_replace('/[^A-Z0-9]/', '', $words[2]);

            return mb_substr($w1, 0, 1).mb_substr($w2, 0, 1).mb_substr($w3, 0, 1);
        }

        return mb_substr($w1, 0, 2).mb_substr($w2, 0, 1);
    }

    private function generateSku(
        string $brand,
        string $variant,
        ?string $packagingType,
        int $size,
        string $unit
    ): string {
        $segments = [
            $this->brandCode($brand),
            $this->variantCode($variant),
        ];

        $pkgCode = $this->packagingCode($packagingType);
        if ($pkgCode) {
            $segments[] = $pkgCode;
        }

        $segments[] = "{$size}{$unit}";

        return implode('-', $segments);
    }
}
