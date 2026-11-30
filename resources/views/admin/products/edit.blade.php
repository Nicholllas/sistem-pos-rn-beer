@extends('layouts.admin')

@section('title', 'Edit Produk')
@section('page-title', 'Edit Produk')
@section('page-subtitle', 'Perbarui identitas, harga, gambar, dan status produk.')

@section('page-actions')
    <a href="{{ route('admin.products.analytics') }}" class="btn btn-outline-primary">
        Analitik &amp; Pricing
    </a>

    <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">
        Kembali
    </a>
@endsection

@section('content')
    <div class="crud-page">
        <section class="crud-form-panel">
            <div class="crud-form-header">
                <div>
                    <h2>{{ $product->name }}</h2>

                    <p>
                        SKU {{ $product->sku }} ·
                        Stok {{ number_format($product->stock, 0, ',', '.') }}
                    </p>
                </div>
            </div>

            <form action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data"
                class="js-submit-form">
                @csrf
                @method('PUT')

                <div class="crud-form-body">
                    <div class="product-stock-card">
                        <div>
                            <span>Stok Saat Ini</span>

                            <strong>
                                {{ number_format($product->stock, 0, ',', '.') }}
                            </strong>

                            <small>
                                Stok tidak dapat diubah dari halaman produk.
                            </small>
                        </div>

                        <div class="product-stock-actions">
                            <a href="{{ route('admin.inventory.stock-in') }}" class="btn btn-sm btn-outline-primary">
                                Stok Masuk
                            </a>

                            <a href="{{ route('admin.inventory.adjustment') }}" class="btn btn-sm btn-outline-secondary">
                                Penyesuaian
                            </a>
                        </div>
                    </div>

                    <div class="product-form-layout">
                        <div class="product-form-main">
                            <section class="crud-form-section">
                                <div class="crud-form-section-header">
                                    <h3>Identitas Produk</h3>

                                    <p>
                                        Perubahan data akan memperbarui nama dan SKU produk.
                                    </p>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="category_id" class="form-label">
                                            Kategori
                                            <span class="crud-required">*</span>
                                        </label>

                                        <select name="category_id" id="category_id"
                                            class="form-select crud-form-control
                                                @error('category_id') is-invalid @enderror"
                                            required>
                                            <option value="">Pilih kategori</option>

                                            @foreach ($categories as $category)
                                                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>
                                                    {{ $category->name }}
                                                </option>
                                            @endforeach
                                        </select>

                                        @error('category_id')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6">
                                        <label for="brand" class="form-label">
                                            Brand
                                            <span class="crud-required">*</span>
                                        </label>

                                        <input type="text" name="brand" id="brand"
                                            class="form-control crud-form-control
                                                @error('brand') is-invalid @enderror"
                                            value="{{ old('brand', $product->brand) }}" required maxlength="100"
                                            autocomplete="off" autofocus data-character-counter="brandCounter">

                                        @error('brand')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror

                                        <div class="crud-field-help">
                                            <span>Disimpan dalam huruf kapital.</span>
                                            <span id="brandCounter">0/100</span>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="variant" class="form-label">
                                            Varian / Jenis
                                            <span class="crud-required">*</span>
                                        </label>

                                        <input type="text" name="variant" id="variant"
                                            class="form-control crud-form-control
                                                @error('variant') is-invalid @enderror"
                                            value="{{ old('variant', $product->variant) }}" required maxlength="150"
                                            autocomplete="off" data-character-counter="variantCounter">

                                        @error('variant')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror

                                        <div class="crud-field-help">
                                            <span>Contoh: ANGGUR MERAH, INTISARI, PILSENER, MILD.</span>
                                            <span id="variantCounter">0/150</span>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="packaging_type" class="form-label">
                                            Jenis Kemasan
                                        </label>

                                        <select name="packaging_type" id="packaging_type"
                                            class="form-select crud-form-control
                                                @error('packaging_type') is-invalid @enderror">
                                            <option value="">-- Tanpa Kemasan / Opsional --</option>
                                            <option value="BOTOL BESAR" @selected(old('packaging_type', $product->packaging_type) === 'BOTOL BESAR')>Botol Besar</option>
                                            <option value="BOTOL KECIL" @selected(old('packaging_type', $product->packaging_type) === 'BOTOL KECIL')>Botol Kecil</option>
                                            <option value="KALENG BESAR" @selected(old('packaging_type', $product->packaging_type) === 'KALENG BESAR')>Kaleng Besar</option>
                                            <option value="KALENG KECIL" @selected(old('packaging_type', $product->packaging_type) === 'KALENG KECIL')>Kaleng Kecil</option>
                                        </select>

                                        @error('packaging_type')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror

                                        <div class="crud-field-help">
                                            <span>Opsional. Kosongkan jika bukan produk kemasan minuman.</span>
                                        </div>
                                    </div>

                                    <div class="col-md-3">
                                        <label for="size" class="form-label">
                                            Ukuran
                                            <span class="crud-required">*</span>
                                        </label>

                                        <input type="number" name="size" id="size"
                                            class="form-control crud-form-control
                                                @error('size') is-invalid @enderror"
                                            value="{{ old('size', $product->size) }}" min="1" required>

                                        @error('size')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-3">
                                        <label for="unit" class="form-label">
                                            Satuan
                                            <span class="crud-required">*</span>
                                        </label>

                                        <select name="unit" id="unit"
                                            class="form-select crud-form-control
                                                @error('unit') is-invalid @enderror"
                                            required>
                                            <option value="">Pilih</option>
                                            <option value="ML" @selected(old('unit', $product->unit) === 'ML')>ML</option>
                                            <option value="L" @selected(old('unit', $product->unit) === 'L')>L</option>
                                            <option value="GR" @selected(old('unit', $product->unit) === 'GR')>GR</option>
                                            <option value="PCS" @selected(old('unit', $product->unit) === 'PCS')>PCS</option>
                                            <option value="PACK" @selected(old('unit', $product->unit) === 'PACK')>PACK</option>
                                            <option value="BTG" @selected(old('unit', $product->unit) === 'BTG')>BTG</option>
                                        </select>

                                        @error('unit')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6">
                                        <label for="barcode" class="form-label">
                                            Barcode
                                        </label>

                                        <input type="text" name="barcode" id="barcode"
                                            class="form-control crud-form-control
                                                @error('barcode') is-invalid @enderror"
                                            value="{{ old('barcode', $product->barcode) }}" placeholder="Opsional"
                                            maxlength="255" autocomplete="off">

                                        @error('barcode')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>
                                </div>
                            </section>

                            <section class="crud-form-section">
                                <div class="crud-form-section-header">
                                    <h3>Harga dan Persediaan</h3>

                                    <p>
                                        Harga jual tidak boleh lebih kecil dari harga modal.
                                    </p>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="cost_price" class="form-label">
                                            Harga Modal
                                            <span class="crud-required">*</span>
                                        </label>

                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>

                                            <input type="number" name="cost_price" id="cost_price"
                                                class="form-control crud-form-control js-currency-input
                                                    @error('cost_price') is-invalid @enderror"
                                                value="{{ old('cost_price', $product->cost_price) }}" min="0"
                                                step="1" required>
                                        </div>

                                        @error('cost_price')
                                            <div class="invalid-feedback d-block">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-4">
                                        <label for="price" class="form-label">
                                            Harga Jual
                                            <span class="crud-required">*</span>
                                        </label>

                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>

                                            <input type="number" name="price" id="price"
                                                class="form-control crud-form-control js-currency-input
                                                    @error('price') is-invalid @enderror"
                                                value="{{ old('price', $product->price) }}" min="0"
                                                step="1" required>
                                        </div>

                                        @error('price')
                                            <div class="invalid-feedback d-block">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-4">
                                        <label for="minimum_stock" class="form-label">
                                            Minimum Stok
                                            <span class="crud-required">*</span>
                                        </label>

                                        <input type="number" name="minimum_stock" id="minimum_stock"
                                            class="form-control crud-form-control
                                                @error('minimum_stock') is-invalid @enderror"
                                            value="{{ old('minimum_stock', $product->minimum_stock) }}"
                                            min="0" required>

                                        @error('minimum_stock')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror
                                    </div>
                                </div>
                            </section>

                            @php
                                $ctx = $pricingContext ?? [];
                                $profile = $ctx['margin_profile'] ?? \App\Services\Products\ProductPricingAnalyticsService::marginProfileForCategory($product->category?->name);
                                $calcConfig = [
                                    'masterCost' => (float) ($ctx['master_cost'] ?? $product->cost_price),
                                    'fifoCost' => (float) ($ctx['fifo_avg_cost'] ?? 0),
                                    'fifoQty' => (int) ($ctx['fifo_qty'] ?? 0),
                                    'latestPurchaseCost' => $ctx['latest_purchase_cost'] ?? null,
                                    'currentPrice' => (float) ($ctx['price'] ?? $product->price),
                                    'sold30d' => (int) ($ctx['sold_30d'] ?? 0),
                                    'defaultTargetMargin' => (float) ($profile['target'] ?? 25),
                                    'thinMarginThreshold' => (float) ($profile['thin'] ?? 15),
                                    'healthyMarginThreshold' => (float) ($profile['healthy'] ?? 25),
                                ];
                            @endphp
                            <section
                                id="pricing-advisor"
                                class="crud-form-section pricing-advisor-section"
                                x-data="productPricingCalculator(@js($calcConfig))"
                            >
                                <div class="crud-form-section-header">
                                    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                                        <div>
                                            <h3>Konteks Modal &amp; Kalkulator Pricing Live</h3>
                                            <p>
                                                Standar kategori <strong>{{ $profile['group_label'] }}</strong> (tipis &lt;{{ rtrim(rtrim(number_format($profile['thin'], 1, '.', ''), '0'), '.') }}%, sehat &ge;{{ rtrim(rtrim(number_format($profile['healthy'], 1, '.', ''), '0'), '.') }}%). Saran dibulatkan ke kelipatan Rp 1.000.
                                            </p>
                                        </div>
                                        @if (! empty($ctx['pricing_label']))
                                            <span class="crud-status {{ $ctx['pricing_class'] ?? 'is-muted' }}">
                                                {{ $ctx['pricing_label'] }}
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <div class="pricing-advisor-metrics tnum">
                                    <article class="pricing-advisor-tile">
                                        <span>Modal FIFO Aktif</span>
                                        <strong>
                                            @if (($ctx['fifo_qty'] ?? 0) > 0)
                                                Rp {{ number_format($ctx['fifo_avg_cost'], 0, ',', '.') }}
                                            @else
                                                -
                                            @endif
                                        </strong>
                                        <small>
                                            {{ ($ctx['fifo_qty'] ?? 0) > 0 ? number_format($ctx['fifo_qty'], 0, ',', '.').' unit sisa batch' : 'Belum ada batch aktif' }}
                                        </small>
                                    </article>

                                    <article class="pricing-advisor-tile">
                                        <span>PO Terakhir Supplier</span>
                                        <strong>
                                            @if (($ctx['latest_purchase_cost'] ?? null) !== null)
                                                Rp {{ number_format($ctx['latest_purchase_cost'], 0, ',', '.') }}
                                            @else
                                                -
                                            @endif
                                        </strong>
                                        <small>
                                            @if (! empty($ctx['latest_purchase_date']))
                                                {{ $ctx['latest_purchase_date'] }}
                                                @if (! empty($ctx['latest_supplier_name']))
                                                    &middot; {{ $ctx['latest_supplier_name'] }}
                                                @endif
                                            @else
                                                Belum ada riwayat pembelian
                                            @endif
                                        </small>
                                    </article>

                                    <article class="pricing-advisor-tile">
                                        <span>Terjual 30 Hari</span>
                                        <strong>{{ number_format($ctx['sold_30d'] ?? 0, 0, ',', '.') }} unit</strong>
                                        <small>
                                            @if (! empty($ctx['movement_label']))
                                                {{ $ctx['movement_label'] }}
                                            @endif
                                        </small>
                                    </article>

                                    <article class="pricing-advisor-tile">
                                        <span>Laba Kotor 30 Hari</span>
                                        <strong class="text-success">
                                            Rp {{ number_format($ctx['gross_profit'] ?? 0, 0, ',', '.') }}
                                        </strong>
                                        <small>
                                            Omzet: Rp {{ number_format($ctx['revenue'] ?? 0, 0, ',', '.') }}
                                        </small>
                                    </article>
                                </div>

                                <div class="pricing-calculator-box">
                                    <div class="row g-3 align-items-end">
                                        <div class="col-12 col-md-4">
                                            <label class="form-label">Basis Modal Perhitungan</label>
                                            <select x-model="costBasis" class="form-select form-select-sm">
                                                <option value="effective">
                                                    {{ ($ctx['fifo_qty'] ?? 0) > 0 ? 'Modal FIFO Aktif' : 'Modal Master' }}
                                                </option>
                                                @if (($ctx['latest_purchase_cost'] ?? null) !== null)
                                                    <option value="latest_purchase">
                                                        Harga Beli PO Terakhir
                                                    </option>
                                                @endif
                                            </select>
                                        </div>

                                        <div class="col-12 col-md-4">
                                            <label for="pricingTargetMargin" class="form-label">Target Margin (%)</label>
                                            <div class="input-group input-group-sm">
                                                <input
                                                    id="pricingTargetMargin"
                                                    type="number"
                                                    class="form-control tnum"
                                                    x-model.number="targetMargin"
                                                    min="1"
                                                    max="85"
                                                    step="1"
                                                >
                                                <span class="input-group-text">%</span>
                                            </div>
                                            <div class="pricing-margin-presets">
                                                @foreach ($profile['presets'] ?? [15, 20, 25, 30, 35] as $pctPreset)
                                                    <button
                                                        type="button"
                                                        class="pricing-preset-chip"
                                                        :class="{ 'is-active': Number(targetMargin) === {{ $pctPreset }} }"
                                                        @click="targetMargin = {{ $pctPreset }}"
                                                    >
                                                        {{ $pctPreset }}%
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>

                                        <div class="col-12 col-md-4">
                                            <div class="pricing-recommendation-card tnum">
                                                <span>Saran Harga (Kelipatan Rp 1.000)</span>
                                                <strong x-text="formatRupiah(suggestedPrice())">
                                                    Rp {{ number_format($ctx['recommended_price'] ?? $product->price, 0, ',', '.') }}
                                                </strong>
                                                <small>
                                                    Margin aktual: <strong x-text="formatNumber(suggestedMarginPct(), 1) + '%'"></strong>
                                                </small>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-primary mt-2 w-100"
                                                    @click="applySuggestedPrice()"
                                                    :disabled="suggestedPrice() <= 0"
                                                >
                                                    Pakai Harga Ini
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pricing-live-comparison tnum">
                                        <div>
                                            <span>Margin Input Saat Ini (vs Basis Aktif):</span>
                                            <strong
                                                :class="liveMarginPct() < thinMarginThreshold ? 'text-danger' : (liveMarginPct() >= healthyMarginThreshold ? 'text-success' : 'text-primary')"
                                                x-text="formatRupiah(liveMarginAmount()) + ' (' + formatNumber(liveMarginPct(), 1) + '%)'"
                                            ></strong>
                                        </div>
                                        <div x-show="sold30d > 0 && projectedMonthlyDelta() !== 0">
                                            <span>Proyeksi Dampak Laba/30 Hari dari Saran Harga:</span>
                                            <strong
                                                :class="projectedMonthlyDelta() >= 0 ? 'text-success' : 'text-danger'"
                                                x-text="(projectedMonthlyDelta() >= 0 ? '+' : '') + formatRupiah(projectedMonthlyDelta())"
                                            ></strong>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <section class="crud-form-section">
                                <div class="crud-form-section-header">
                                    <h3>Gambar dan Status</h3>

                                    <p>
                                        Kosongkan gambar jika tidak ingin menggantinya.
                                    </p>
                                </div>

                                <div class="product-image-upload">
                                    <div class="product-image-preview" id="productImagePreview">
                                        @if ($product->image)
                                            <img src="{{ asset('storage/' . $product->image) }}"
                                                alt="{{ $product->name }}">
                                        @else
                                            <span>
                                                {{ strtoupper(substr($product->name, 0, 1)) }}
                                            </span>
                                        @endif
                                    </div>

                                    <div class="product-image-input">
                                        <label for="image" class="form-label">
                                            Gambar Produk
                                        </label>

                                        <input type="file" name="image" id="image"
                                            class="form-control crud-form-control
                                                @error('image') is-invalid @enderror"
                                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                            data-image-preview-target="productImagePreview" data-max-size="2097152">

                                        @error('image')
                                            <div class="invalid-feedback">
                                                {{ $message }}
                                            </div>
                                        @enderror

                                        <div class="crud-field-help">
                                            <span>JPG, PNG, atau WEBP. Maksimal 2 MB.</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="product-status-switch">
                                    <div>
                                        <strong>Produk Aktif</strong>

                                        <small>
                                            Produk aktif dapat digunakan pada halaman kasir.
                                        </small>
                                    </div>

                                    <div class="form-check form-switch">
                                        <input type="checkbox" name="is_active" id="is_active" class="form-check-input"
                                            value="1"
                                            {{ old('is_active', $product->is_active) ? 'checked' : '' }}>

                                        <label for="is_active" class="form-check-label">
                                            Aktif
                                        </label>
                                    </div>
                                </div>
                            </section>

                            <div class="crud-audit-panel">
                                <div class="crud-audit-header">
                                    <h3>Riwayat Produk</h3>

                                    <p>
                                        Informasi pembuatan, perubahan data, dan stok.
                                    </p>
                                </div>

                                <div class="crud-audit-grid">
                                    <div class="crud-audit-item">
                                        <span>Nama Produk Saat Ini</span>
                                        <strong>{{ $product->name }}</strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>SKU Saat Ini</span>
                                        <strong>{{ $product->sku }}</strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Dibuat Oleh</span>

                                        <strong>
                                            {{ $product->createdBy?->name ?? '-' }}
                                        </strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Dibuat Pada</span>

                                        <strong>
                                            {{ $product->created_at?->format('d M Y H:i') ?? '-' }}
                                        </strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Terakhir Diubah Oleh</span>

                                        <strong>
                                            {{ $product->updatedBy?->name ?? '-' }}
                                        </strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Terakhir Diubah</span>

                                        <strong>
                                            {{ $product->updated_at?->format('d M Y H:i') ?? '-' }}
                                        </strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Stok Terakhir Diubah Oleh</span>

                                        <strong>
                                            {{ $product->lastStockUpdatedBy?->name ?? '-' }}
                                        </strong>
                                    </div>

                                    <div class="crud-audit-item">
                                        <span>Stok Terakhir Diubah</span>

                                        <strong>
                                            {{ $product->last_stock_updated_at?->format('d M Y H:i') ?? '-' }}
                                        </strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <aside class="product-preview-panel">
                            <span class="product-preview-label">
                                Pratinjau
                            </span>

                            <div class="product-preview-avatar" id="productPreviewAvatar">
                                {{ strtoupper(substr($product->name, 0, 1)) }}
                            </div>

                            <h3 id="productNamePreview">
                                {{ $product->name }}
                            </h3>

                            <p id="productSkuPreview">
                                SKU {{ $product->sku }}
                            </p>

                            <div class="product-preview-summary">
                                <div>
                                    <span>Harga Modal</span>

                                    <strong id="costPricePreview">
                                        Rp {{ number_format($product->cost_price, 0, ',', '.') }}
                                    </strong>
                                </div>

                                <div>
                                    <span>Harga Jual</span>

                                    <strong id="sellingPricePreview">
                                        Rp {{ number_format($product->price, 0, ',', '.') }}
                                    </strong>
                                </div>

                                <div>
                                    <span>Laba Kotor</span>

                                    <strong id="grossProfitPreview">
                                        Rp
                                        {{ number_format(max($product->price - $product->cost_price, 0), 0, ',', '.') }}
                                    </strong>
                                </div>

                                <div>
                                    <span>Margin Kotor</span>

                                    <strong id="grossMarginPreview">
                                        {{ $product->price > 0
                                            ? number_format((($product->price - $product->cost_price) / $product->price) * 100, 1, ',', '.')
                                            : 0 }}%
                                    </strong>
                                </div>
                            </div>
                        </aside>
                    </div>
                </div>

                <div class="crud-form-footer">
                    <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">
                        Batal
                    </a>

                    <button type="submit" class="btn btn-primary js-submit-button"
                        data-loading-text="Menyimpan perubahan...">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/pages/pricing-analytics.js'])
@endpush
