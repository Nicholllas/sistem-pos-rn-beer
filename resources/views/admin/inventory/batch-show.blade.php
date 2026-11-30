@extends('layouts.admin')

@section('title', 'Batch FIFO #' . $batch->id)
@section('page-title', 'Detail Batch FIFO #' . $batch->id)
@section('page-subtitle', ($batch->product?->name ?? 'Produk') . ' · SKU ' . ($batch->product?->sku ?? '-'))

@section('page-actions')
    @if (auth()->user()->isSupervisorOrAdmin())
        <a href="{{ route('admin.inventory.batches.print-label', $batch) }}" class="btn btn-outline-primary">
            Cetak Label QR
        </a>
        <a href="{{ route('admin.inventory.batches') }}" class="btn btn-outline-secondary">
            Daftar Batch FIFO
        </a>
    @else
        <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-secondary">
            Kembali ke POS
        </a>
    @endif
@endsection

@section('content')
    @php
        $qtyIn = max(0, (int) $batch->qty_in);
        $qtyRemaining = max(0, (int) $batch->qty_remaining);
        $qtySold = $batch->qtySold();
        $qtyInBox = $batch->qtyInWarehouseBox();
        $qtyOnDisplay = $batch->qtyOnDisplay();
        $boxStatus = $batch->boxStatusMeta();
        $purchase = $batch->sourcePurchase();
        $isBlocked = $blockingBatches->isNotEmpty();
        $oldestBlocking = $blockingBatches->first();
    @endphp

    <div class="crud-page">
        <div class="shift-report-layout">
            {{-- Kolom Kiri: Status Fisik Kardus vs Display, Antrean FIFO, dan Log --}}
            <div class="shift-report-main">
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Posisi Stok Batch #{{ $batch->id }}</h2>
                            <p>
                                Tgl Masuk: {{ $batch->batch_date?->format('d/m/Y') ?? '-' }}
                                @if ($purchase)
                                    · Pembelian {{ $purchase->purchase_number }}
                                    @if ($purchase->supplier)
                                        ({{ $purchase->supplier->name }})
                                    @endif
                                @endif
                            </p>
                        </div>
                        <span class="crud-status {{ $boxStatus['status_class'] }}">
                            {{ $boxStatus['label'] }}
                        </span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="receipt-meta-grid mb-4">
                            <div class="receipt-meta-tile">
                                <span>Qty Awal Batch</span>
                                <strong>{{ number_format($qtyIn, 0, ',', '.') }} unit</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Sisa di Kardus</span>
                                <strong class="{{ $qtyInBox > 0 ? 'text-primary' : 'text-muted' }}">
                                    {{ number_format($qtyInBox, 0, ',', '.') }} unit
                                </strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Di Display (Belum Laku)</span>
                                <strong class="text-success">{{ number_format($qtyOnDisplay, 0, ',', '.') }} unit</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Terjual / Keluar POS</span>
                                <strong>{{ number_format($qtySold, 0, ',', '.') }} unit</strong>
                            </div>
                        </div>

                        <div class="crud-kv-list">
                            <div class="crud-kv-row">
                                <span>Produk &amp; SKU</span>
                                <strong>{{ $batch->product?->name ?? '-' }} ({{ $batch->product?->sku ?? '-' }})</strong>
                            </div>
                            <div class="crud-kv-row">
                                <span>Total Sisa Toko (Kardus + Display)</span>
                                <strong class="tnum">{{ number_format($qtyRemaining, 0, ',', '.') }} unit</strong>
                            </div>
                            @if ($canViewCost)
                                <div class="crud-kv-row">
                                    <span>Harga Modal / Unit</span>
                                    <strong class="tnum">Rp {{ number_format((float) $batch->cost_price, 0, ',', '.') }}</strong>
                                </div>
                            @endif
                            <div class="crud-kv-row">
                                <span>Pertama Dibuka</span>
                                <strong>{{ $batch->box_opened_at?->format('d/m/Y H:i') ?? 'Belum dibuka' }}</strong>
                            </div>
                            <div class="crud-kv-row">
                                <span>Status Dus Kosong</span>
                                <strong>
                                    @if ($batch->box_emptied_at)
                                        {{ $batch->box_emptied_at->format('d/m/Y H:i') }}
                                        @if ($batch->boxUpdatedBy)
                                            ({{ $batch->boxUpdatedBy->name }})
                                        @endif
                                    @elseif ($qtyInBox === 0)
                                        Sudah habis / terjual penuh
                                    @else
                                        Masih tersisa {{ number_format($qtyInBox, 0, ',', '.') }} unit di dus
                                    @endif
                                </strong>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Antrean FIFO Produk yang Sama --}}
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Antrean FIFO Produk Ini</h2>
                            <p>Urutan batch aktif dari yang paling lama masuk ke gudang. Habiskan dus teratas lebih dulu.</p>
                        </div>
                        <span class="crud-count-badge">{{ $activeProductBatches->count() }} batch aktif</span>
                    </div>

                    <div class="crud-panel-body is-flush">
                        <table class="table crud-table is-dense">
                            <thead>
                                <tr>
                                    <th>Batch &amp; Tgl</th>
                                    <th class="text-end">Di Kardus</th>
                                    <th class="text-end">Di Display</th>
                                    <th class="text-end">Status Dus</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($activeProductBatches as $queueBatch)
                                    @php
                                        $qBox = $queueBatch->qtyInWarehouseBox();
                                        $qDisplay = $queueBatch->qtyOnDisplay();
                                        $qMeta = $queueBatch->boxStatusMeta();
                                    @endphp
                                    <tr @class(['table-primary' => $queueBatch->id === $batch->id])>
                                        <td>
                                            <div class="crud-cell-stack">
                                                <a href="{{ route('admin.inventory.batches.show', $queueBatch) }}" class="fw-semibold text-decoration-none">
                                                    Batch #{{ $queueBatch->id }}
                                                    @if ($queueBatch->id === $batch->id)
                                                        (Sedang Dipindai)
                                                    @endif
                                                </a>
                                                <small class="text-muted">{{ $queueBatch->batch_date?->format('d/m/Y') ?? '-' }}</small>
                                            </div>
                                        </td>
                                        <td class="text-end tnum fw-semibold">{{ number_format($qBox, 0, ',', '.') }}</td>
                                        <td class="text-end tnum">{{ number_format($qDisplay, 0, ',', '.') }}</td>
                                        <td class="text-end">
                                            <span class="crud-status {{ $qMeta['status_class'] }}">{{ $qMeta['label'] }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-3 text-muted">Semua batch produk ini sudah habis terjual.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- Riwayat Pengambilan dari Kardus ke Display --}}
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Riwayat Penurunan ke Display</h2>
                            <p>Catatan setiap kali unit dikeluarkan dari kardus Batch #{{ $batch->id }}.</p>
                        </div>
                    </div>

                    <div class="crud-panel-body is-flush">
                        <table class="table crud-table is-dense">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Petugas</th>
                                    <th class="text-end">Qty Diambil</th>
                                    <th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($batch->transfers as $transfer)
                                    <tr>
                                        <td class="tnum">{{ $transfer->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                        <td>{{ $transfer->createdBy?->name ?? '-' }}</td>
                                        <td class="text-end tnum fw-semibold">+{{ number_format($transfer->qty, 0, ',', '.') }} unit</td>
                                        <td>{{ $transfer->note ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-3 text-muted">Belum ada catatan pengambilan dari kardus batch ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Panel Verifikasi FIFO & Form Isi Display --}}
            <aside class="shift-report-sidebar">
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Isi Stok ke Display</h2>
                            <p>Catat jumlah botol/pcs yang dikeluarkan dari kardus ke kulkas/rak depan.</p>
                        </div>
                    </div>

                    <div class="crud-panel-body">
                        @if ($isBlocked && $oldestBlocking)
                            <div class="alert alert-danger mb-3" role="alert">
                                <strong>BLOKIR FIFO: Belum boleh buka dus ini!</strong>
                                <p class="mb-2 mt-1 small">
                                    Masih ada <strong>Batch #{{ $oldestBlocking->id }}</strong>
                                    (Tgl {{ $oldestBlocking->batch_date?->format('d/m/Y') ?? '-' }}) dengan sisa
                                    <strong>{{ number_format($oldestBlocking->qtyInWarehouseBox(), 0, ',', '.') }} unit di kardus gudang</strong>.
                                    Habiskan dus batch lebih lama terlebih dahulu.
                                </p>
                                <a href="{{ route('admin.inventory.batches.show', $oldestBlocking) }}" class="btn btn-sm btn-danger w-100">
                                    Buka Batch #{{ $oldestBlocking->id }} (Prioritas Utama)
                                </a>
                            </div>
                        @elseif ($qtyInBox <= 0)
                            <div class="alert alert-secondary mb-0" role="alert">
                                <strong>Dus Batch #{{ $batch->id }} Sudah Habis</strong>
                                <p class="mb-0 mt-1 small">Seluruh {{ number_format($qtyIn, 0, ',', '.') }} unit dari kardus ini sudah berada di display atau terjual.</p>
                            </div>
                        @else
                            <div class="alert alert-success mb-3" role="alert">
                                <strong>BOLEH AMBIL (Prioritas FIFO Aktif)</strong>
                                <p class="mb-0 mt-1 small">
                                    Semua dus batch lebih lama di gudang sudah kosong. Sisa di kardus ini:
                                    <strong>{{ number_format($qtyInBox, 0, ',', '.') }} unit</strong>.
                                </p>
                            </div>

                            <form action="{{ route('admin.inventory.batches.transfer-to-display', $batch) }}" method="POST">
                                @csrf

                                <div class="mb-3">
                                    <label for="qty_to_display" class="form-label">
                                        Jumlah Diambil ke Display <span class="crud-required">*</span>
                                    </label>
                                    <input type="number" name="qty" id="qty_to_display"
                                        class="form-control crud-form-control @error('qty') is-invalid @enderror"
                                        min="1" max="{{ $qtyInBox }}" step="1"
                                        value="{{ old('qty', min(4, $qtyInBox)) }}" required>
                                    @error('qty')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror

                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach ([1, 4, 6, 12] as $preset)
                                            @if ($preset <= $qtyInBox)
                                                <button type="button" class="btn btn-sm btn-outline-secondary js-batch-qty-preset"
                                                    data-qty="{{ $preset }}">
                                                    +{{ $preset }}
                                                </button>
                                            @endif
                                        @endforeach
                                        <button type="button" class="btn btn-sm btn-outline-primary js-batch-qty-preset"
                                            data-qty="{{ $qtyInBox }}">
                                            Semua Sisa ({{ $qtyInBox }})
                                        </button>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="transfer_note" class="form-label">Catatan (Opsional)</label>
                                    <input type="text" name="note" id="transfer_note"
                                        class="form-control crud-form-control @error('note') is-invalid @enderror"
                                        value="{{ old('note') }}" maxlength="500"
                                        placeholder="Contoh: Isi kulkas showcase depan">
                                    @error('note')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <button type="submit" class="btn btn-primary w-100">
                                    Simpan Penurunan ke Display
                                </button>
                            </form>
                        @endif
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const qtyInput = document.getElementById('qty_to_display');
            if (!qtyInput) return;

            document.querySelectorAll('.js-batch-qty-preset').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    qtyInput.value = btn.dataset.qty;
                });
            });
        });
    </script>
@endpush
