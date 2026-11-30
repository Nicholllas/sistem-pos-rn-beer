@extends('layouts.admin')

@section('title', 'Analitik & Pricing Produk')
@section('page-title', 'Analitik & Pricing Produk')
@section('page-subtitle', 'Evaluasi margin FIFO, pergerakan harga beli supplier, dan kecepatan penjualan untuk keputusan harga.')

@section('page-actions')
    <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">
        Daftar Produk
    </a>

    <a href="{{ route('admin.products.create') }}" class="btn btn-primary">
        Tambah Produk
    </a>
@endsection

@section('content')
    @php
        $alertOptions = [
            '' => 'Semua Produk Aktif',
            'needs_review' => 'Perlu Review Harga (Rugi / Modal Naik / Margin Tipis)',
            'cost_up' => 'Modal Beli Terakhir Naik',
            'thin_margin' => 'Rugi / Margin Tipis (Di bawah batas kategori)',
            'dead_stock' => 'Dead Stock (0 terjual / 30 hari)',
            'slow_moving' => 'Slow-Moving & Dead Stock (<=2 / 30 hari)',
            'healthy' => 'Margin Sehat (Sesuai standar kategori)',
        ];
    @endphp

    <div class="crud-page">
        {{-- Summary Strip --}}
        <section class="fifo-summary-grid">
            <article class="fifo-summary-card">
                <span>Perlu Review Harga</span>
                <strong class="{{ ($summary['needs_pricing_review_count'] ?? 0) > 0 ? 'is-warning' : 'is-success' }}">
                    {{ number_format($summary['needs_pricing_review_count'] ?? 0, 0, ',', '.') }}
                </strong>
                <small>Rugi, modal naik, atau di bawah batas kategori</small>
            </article>

            <article class="fifo-summary-card">
                <span>Dead Stock (30h)</span>
                <strong class="{{ ($summary['dead_stock_count'] ?? 0) > 0 ? 'is-warning' : 'is-success' }}">
                    {{ number_format($summary['dead_stock_count'] ?? 0, 0, ',', '.') }}
                </strong>
                <small>Berstok namun 0 terjual dalam 30 hari</small>
            </article>

            <article class="fifo-summary-card">
                <span>Slow-Moving (30h)</span>
                <strong>
                    {{ number_format($summary['slow_moving_count'] ?? 0, 0, ',', '.') }}
                </strong>
                <small>Penjualan 1&ndash;2 unit dalam 30 hari</small>
            </article>

            <article class="fifo-summary-card">
                <span>Margin Realisasi ({{ $periodDays }}h)</span>
                <strong class="is-success">
                    {{ number_format($summary['avg_realized_margin_pct'] ?? 0, 1, ',', '.') }}%
                </strong>
                <small class="tnum">
                    Laba kotor: Rp {{ number_format($summary['total_gross_profit'] ?? 0, 0, ',', '.') }}
                </small>
            </article>
        </section>

        {{-- Filter --}}
        <section class="crud-panel product-analytics-filter-panel">
            <div class="crud-panel-header">
                <div>
                    <h2>Filter Analitik &amp; Periode Penjualan</h2>
                    <p class="tnum">
                        Periode: {{ \Carbon\Carbon::parse($periodStart)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($periodEnd)->format('d M Y') }}
                        &middot; Standar sehat: Rokok &ge;8%, Alkohol &ge;18%, Minuman/Snack &ge;25% (saran kelipatan Rp 1.000).
                    </p>
                </div>

                @if (! empty($summary['star_product']))
                    <span class="crud-count-badge">
                        Andalan: {{ $summary['star_product']['product']->name }}
                    </span>
                @endif
            </div>

            <form method="GET" action="{{ route('admin.products.analytics') }}">
                <div class="crud-panel-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-3">
                            <label for="search" class="form-label">Cari Produk / SKU</label>
                            <input
                                type="search"
                                id="search"
                                name="search"
                                class="form-control crud-form-control"
                                value="{{ request('search') }}"
                                placeholder="Nama atau SKU..."
                            >
                        </div>

                        <div class="col-6 col-md-2">
                            <label for="period" class="form-label">Periode Performa</label>
                            <select name="period" id="period" class="form-select crud-form-control">
                                <option value="7" @selected($periodDays === 7)>7 Hari Terakhir</option>
                                <option value="30" @selected($periodDays === 30)>30 Hari Terakhir</option>
                                <option value="90" @selected($periodDays === 90)>90 Hari Terakhir</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="category_id" class="form-label">Kategori</label>
                            <select name="category_id" id="category_id" class="form-select crud-form-control">
                                <option value="">Semua kategori</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="alert" class="form-label">Fokus Evaluasi</label>
                            <select name="alert" id="alert" class="form-select crud-form-control">
                                @foreach ($alertOptions as $key => $label)
                                    <option value="{{ $key }}" @selected((string) $alertFilter === (string) $key)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 d-flex justify-content-end gap-2">
                            @if (request()->filled('search') || request()->filled('category_id') || request()->filled('alert') || $periodDays !== 30)
                                <a href="{{ route('admin.products.analytics') }}" class="btn btn-outline-secondary">
                                    Reset
                                </a>
                            @endif
                            <button type="submit" class="btn btn-primary">
                                Terapkan Filter
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </section>

        {{-- Table (Compact 6 Columns) --}}
        <section class="crud-panel">
            <div class="crud-panel-header">
                <div>
                    <h2>Audit Margin &amp; Pergerakan Produk</h2>
                    <p>Diurutkan berdasarkan urgensi evaluasi harga lalu volume penjualan tertinggi.</p>
                </div>

                <span class="crud-count-badge">
                    {{ number_format($items->total(), 0, ',', '.') }} produk
                </span>
            </div>

            <div class="crud-panel-body is-flush">
                <div class="table-responsive">
                    <table class="table crud-table is-dense align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Produk &amp; Kuadran</th>
                                <th>Modal &amp; Tren Beli</th>
                                <th>Harga &amp; Margin</th>
                                <th>Performa ({{ $periodDays }}h)</th>
                                <th>Perputaran &amp; Stok (30h)</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($items as $row)
                                @php
                                    /** @var \App\Models\Product $product */
                                    $product = $row['product'];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="crud-cell-stack">
                                            <strong>{{ $product->name }}</strong>
                                            <small class="text-muted">
                                                SKU {{ $product->sku ?? '-' }} &middot; {{ $product->category?->name ?? '-' }}
                                            </small>
                                            <small class="text-primary fw-semibold">
                                                {{ $row['quadrant']['label'] }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="crud-cell-stack tnum">
                                            <strong>
                                                @if ($row['fifo_qty'] > 0)
                                                    FIFO: Rp {{ number_format($row['fifo_avg_cost'], 0, ',', '.') }}
                                                @else
                                                    Master: Rp {{ number_format($row['master_cost'], 0, ',', '.') }}
                                                @endif
                                            </strong>

                                            @if ($row['latest_purchase_cost'] !== null)
                                                <small class="text-muted">
                                                    PO Terakhir: Rp {{ number_format($row['latest_purchase_cost'], 0, ',', '.') }}
                                                    @if ($row['purchase_change_pct'] !== null && abs($row['purchase_change_pct']) > 0)
                                                        <span class="{{ $row['purchase_change_pct'] > 0 ? 'text-danger fw-semibold' : 'text-success fw-semibold' }}">
                                                            ({{ $row['purchase_change_pct'] > 0 ? '+' : '' }}{{ number_format($row['purchase_change_pct'], 1, ',', '.') }}%)
                                                        </span>
                                                    @endif
                                                </small>
                                            @else
                                                <small class="text-muted">Belum ada riwayat PO</small>
                                            @endif
                                        </div>
                                    </td>

                                    <td>
                                        <div class="crud-cell-stack tnum">
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <strong>Rp {{ number_format($row['price'], 0, ',', '.') }}</strong>
                                                <span class="crud-status {{ $row['pricing_class'] }}">
                                                    {{ $row['pricing_label'] }}
                                                </span>
                                            </div>

                                            <small class="text-muted">
                                                Margin: Rp {{ number_format($row['margin_amount'], 0, ',', '.') }}
                                                ({{ number_format($row['margin_pct'], 1, ',', '.') }}%)
                                            </small>

                                            @if ($row['recommended_price'] > $row['price'])
                                                <small class="text-warning fw-semibold">
                                                    Saran {{ number_format($row['recommended_margin_pct'], 0) }}%: Rp {{ number_format($row['recommended_price'], 0, ',', '.') }}
                                                </small>
                                            @endif
                                        </div>
                                    </td>

                                    <td>
                                        <div class="crud-cell-stack tnum">
                                            <strong>
                                                {{ number_format($row['sold_qty'], 0, ',', '.') }} unit
                                                ({{ number_format($row['velocity_per_day'], 2, ',', '.') }}/hari)
                                            </strong>
                                            <small class="text-muted">
                                                Omzet: Rp {{ number_format($row['revenue'], 0, ',', '.') }}
                                            </small>
                                            <small class="text-success fw-semibold">
                                                Laba: Rp {{ number_format($row['gross_profit'], 0, ',', '.') }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="crud-cell-stack tnum">
                                            <span class="crud-status {{ $row['movement_class'] }}">
                                                {{ $row['movement_label'] }}
                                            </span>
                                            <small class="text-muted">
                                                Stok: {{ number_format($product->stock, 0, ',', '.') }} unit
                                                @if ($row['days_of_stock'] !== null)
                                                    &middot; Est. {{ number_format($row['days_of_stock'], 0, ',', '.') }} hari
                                                @endif
                                            </small>
                                            <small class="text-muted">
                                                Terjual 30h: {{ number_format($row['sold_30d'], 0, ',', '.') }} unit
                                            </small>
                                        </div>
                                    </td>

                                    <td class="text-end">
                                        <div class="crud-actions">
                                            <a
                                                href="{{ route('admin.products.edit', $product) }}#pricing-advisor"
                                                class="btn btn-sm btn-outline-primary"
                                            >
                                                Atur Harga
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <div class="crud-empty-state">
                                            <strong>Tidak ada produk yang cocok</strong>
                                            <p>Ubah filter fokus evaluasi atau kata kunci pencarian untuk melihat produk lain.</p>
                                            <a href="{{ route('admin.products.analytics') }}" class="btn btn-outline-primary btn-sm">
                                                Reset Filter
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($items->hasPages())
                <div class="crud-pagination">
                    <span>
                        Menampilkan {{ $items->firstItem() }}
                        sampai {{ $items->lastItem() }}
                        dari {{ $items->total() }} produk
                    </span>

                    {{ $items->links() }}
                </div>
            @endif
        </section>
    </div>
@endsection
