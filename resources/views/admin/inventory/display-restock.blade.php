@extends('layouts.admin')

@section('title', 'Restock Display')
@section('page-title', 'Restock Display & Gudang')
@section('page-subtitle', 'Pantau stok display vs kardus gudang dan turunkan batch FIFO tertua dalam satu layar.')

@section('page-actions')
    <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-primary">
        Kasir / POS
    </a>

    @if (auth()->user()->isSupervisorOrAdmin())
        <a href="{{ route('admin.inventory.batches') }}" class="btn btn-outline-secondary">
            Daftar Batch FIFO
        </a>
    @endif
@endsection

@section('content')
    @php
        $focusLabels = [
            'with_warehouse' => 'Punya Stok di Kardus Gudang',
            'needs_display' => 'Display Kosong (0 unit)',
            'low_display' => 'Display Kosong / Menipis',
            'all' => 'Semua Produk Berstok',
        ];
    @endphp

    <div class="crud-page">
        {{-- Summary --}}
        <section class="fifo-summary-grid">
            <article class="fifo-summary-card">
                <span>Perlu Isi Display</span>
                <strong class="{{ $needsDisplayCount > 0 ? 'is-warning' : 'is-success' }}">
                    {{ number_format($needsDisplayCount, 0, ',', '.') }}
                </strong>
                <small>Produk display kosong (ada di gudang)</small>
            </article>

            <article class="fifo-summary-card">
                <span>Display Menipis</span>
                <strong class="is-warning">
                    {{ number_format($lowDisplayCount, 0, ',', '.') }}
                </strong>
                <small>Di bawah atau sama batas minimum</small>
            </article>

            <article class="fifo-summary-card">
                <span>Total Unit di Display</span>
                <strong class="is-success">
                    {{ number_format($totalDisplayUnits, 0, ',', '.') }}
                </strong>
                <small>Siap dijual langsung di kasir</small>
            </article>

            <article class="fifo-summary-card">
                <span>Total Unit di Gudang</span>
                <strong>
                    {{ number_format($totalWarehouseUnits, 0, ',', '.') }}
                </strong>
                <small>Masih tersegel/tersisa di kardus</small>
            </article>
        </section>

        {{-- Filter --}}
        <section class="crud-panel display-restock-filter-panel">
            <div class="crud-panel-header">
                <div>
                    <h2>Filter Antrean Restock Display</h2>
                    <p>Produk diurutkan dari display kosong dan stok display paling sedikit.</p>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.inventory.display-restock') }}">
                <div class="crud-panel-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="search" class="form-label">Cari Produk / SKU</label>
                            <input
                                type="text"
                                id="search"
                                name="search"
                                class="form-control crud-form-control"
                                value="{{ request('search') }}"
                                placeholder="Nama produk atau SKU..."
                            >
                        </div>

                        <div class="col-12 col-md-4">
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
                            <label for="focus" class="form-label">Tampilkan</label>
                            <select name="focus" id="focus" class="form-select crud-form-control">
                                @foreach ($focusLabels as $key => $label)
                                    <option value="{{ $key }}" @selected($focus === $key)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 d-flex justify-content-end gap-2">
                            @if (request()->filled('search') || request()->filled('category_id') || $focus !== 'with_warehouse')
                                <a href="{{ route('admin.inventory.display-restock') }}" class="btn btn-outline-secondary">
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

        {{-- Compact 5-Column Restock Table --}}
        <section class="crud-panel">
            <div class="crud-panel-header">
                <div>
                    <h2>Daftar Produk &amp; Batch FIFO Prioritas</h2>
                    <p>Sistem otomatis memilih batch FIFO paling lama yang masih memiliki sisa di kardus gudang.</p>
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
                                <th>Produk</th>
                                <th>Posisi Stok</th>
                                <th>Batch Prioritas FIFO</th>
                                <th>Turunkan ke Display</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($items as $row)
                                @php
                                    /** @var \App\Models\Product $product */
                                    $product = $row['product'];
                                    /** @var \App\Models\StockBatch|null $priorityBatch */
                                    $priorityBatch = $row['priority_batch'];
                                    $boxQty = (int) $row['priority_box_qty'];

                                    if ($row['is_empty_display']) {
                                        $statusClass = 'is-danger';
                                        $statusLabel = 'Display Kosong';
                                    } elseif ($row['is_low_display']) {
                                        $statusClass = 'is-warning';
                                        $statusLabel = 'Display Menipis';
                                    } elseif ($row['warehouse_stock'] > 0) {
                                        $statusClass = 'is-info';
                                        $statusLabel = 'Siap Restock';
                                    } else {
                                        $statusClass = 'is-success';
                                        $statusLabel = 'Semua di Display';
                                    }
                                @endphp
                                <tr>
                                    <td>
                                        <div class="crud-cell-stack">
                                            <strong>{{ $product->name }}</strong>
                                            <small class="text-muted">
                                                SKU {{ $product->sku ?? '-' }} &middot; {{ $product->category?->name ?? 'Tanpa kategori' }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="crud-cell-stack tnum">
                                            <span class="crud-status {{ $statusClass }}">{{ $statusLabel }}</span>
                                            <small class="text-muted">
                                                Display: <strong>{{ number_format($row['display_stock'], 0, ',', '.') }}</strong>
                                                &middot;
                                                Gudang: <strong>{{ number_format($row['warehouse_stock'], 0, ',', '.') }}</strong>
                                                &middot;
                                                Total: {{ number_format($row['total_stock'], 0, ',', '.') }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        @if ($priorityBatch)
                                            <div class="crud-cell-stack tnum">
                                                <strong>Batch #{{ $priorityBatch->id }}</strong>
                                                <small class="text-muted">
                                                    Tgl {{ $priorityBatch->batch_date?->format('d/m/Y') ?? '-' }}
                                                    &middot; Sisa kardus: <strong>{{ number_format($boxQty, 0, ',', '.') }} unit</strong>
                                                    @if ($row['warehouse_batches_count'] > 1)
                                                        (+{{ $row['warehouse_batches_count'] - 1 }} dus antrean)
                                                    @endif
                                                </small>
                                            </div>
                                        @else
                                            <span class="crud-status is-muted">Tidak ada dus di gudang</span>
                                        @endif
                                    </td>

                                    <td>
                                        @if ($priorityBatch && $boxQty > 0)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.inventory.batches.transfer-to-display', $priorityBatch) }}"
                                                class="restock-inline-form"
                                            >
                                                @csrf
                                                <input type="hidden" name="redirect_to" value="display-restock">

                                                <div class="restock-inline-controls">
                                                    <input
                                                        type="number"
                                                        name="qty"
                                                        class="form-control form-control-sm tnum restock-inline-qty"
                                                        min="1"
                                                        max="{{ $boxQty }}"
                                                        step="1"
                                                        value="{{ min(4, $boxQty) }}"
                                                        required
                                                        aria-label="Jumlah diturunkan ke display untuk {{ $product->name }}"
                                                    >

                                                    <button type="submit" class="btn btn-sm btn-primary">
                                                        Turunkan
                                                    </button>
                                                </div>

                                                <div class="restock-inline-presets">
                                                    @foreach ([1, 4, 6, 12] as $preset)
                                                        @if ($preset <= $boxQty)
                                                            <button
                                                                type="button"
                                                                class="restock-preset-chip js-inline-qty-preset"
                                                                data-qty="{{ $preset }}"
                                                            >
                                                                +{{ $preset }}
                                                            </button>
                                                        @endif
                                                    @endforeach
                                                    <button
                                                        type="button"
                                                        class="restock-preset-chip is-all js-inline-qty-preset"
                                                        data-qty="{{ $boxQty }}"
                                                    >
                                                        Semua ({{ $boxQty }})
                                                    </button>
                                                </div>
                                            </form>
                                        @else
                                            <span class="text-muted small">Semua stok sudah berada di display.</span>
                                        @endif
                                    </td>

                                    <td class="text-end">
                                        @if ($priorityBatch)
                                            <div class="crud-actions">
                                                <a
                                                    href="{{ route('admin.inventory.batches.show', $priorityBatch) }}"
                                                    class="btn btn-sm btn-outline-secondary"
                                                >
                                                    Detail Batch
                                                </a>

                                                @if (auth()->user()->isSupervisorOrAdmin())
                                                    <a
                                                        href="{{ route('admin.inventory.batches.print-label', $priorityBatch) }}"
                                                        class="btn btn-sm btn-outline-primary"
                                                    >
                                                        Label QR
                                                    </a>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="crud-empty-state">
                                            <strong>Tidak ada produk pada filter ini</strong>
                                            <p>Coba ubah filter tampilan ke Semua Produk Berstok atau reset pencarian.</p>
                                            <a href="{{ route('admin.inventory.display-restock', ['focus' => 'all']) }}" class="btn btn-outline-primary btn-sm">
                                                Tampilkan Semua Produk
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

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.js-inline-qty-preset').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const form = btn.closest('.restock-inline-form');
                    const qtyInput = form ? form.querySelector('.restock-inline-qty') : null;
                    if (qtyInput) {
                        qtyInput.value = btn.dataset.qty || '1';
                    }
                });
            });
        });
    </script>
@endpush
