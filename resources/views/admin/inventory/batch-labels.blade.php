@extends('layouts.admin')

@section('title', 'Cetak Label QR Batch FIFO')
@section('page-title', 'Cetak Label QR Kardus FIFO')
@section('page-subtitle', isset($purchase) ? 'PO ' . $purchase->purchase_number . ' · Format kertas A4 (stiker 54mm siap potong).' : 'Format kertas A4 (stiker 54mm siap potong) untuk ditempel di kardus.')

@section('page-actions')
    @if ($labels->isNotEmpty())
        <button type="button" class="btn btn-primary" onclick="window.print()">
            Cetak Label A4
        </button>
    @endif

    @if (isset($purchase))
        <a href="{{ route('admin.purchases.show', $purchase) }}" class="btn btn-outline-secondary">
            Kembali ke Detail PO
        </a>
    @elseif (isset($batch))
        <a href="{{ route('admin.inventory.batches.show', $batch) }}" class="btn btn-outline-secondary">
            Kembali ke Detail Batch
        </a>
    @else
        <a href="{{ route('admin.inventory.batches') }}" class="btn btn-outline-secondary">
            Kembali ke Batch FIFO
        </a>
    @endif
@endsection

@section('content')
    <div class="crud-page">
        @if ($labels->isEmpty())
            <section class="crud-panel">
                <div class="crud-panel-body">
                    <div class="crud-empty-state">
                        <strong>Tidak ada label batch aktif</strong>
                        <p>Pembelian ini belum memiliki batch FIFO yang dapat dicetak.</p>
                    </div>
                </div>
            </section>
        @else
            <section class="crud-panel batch-labels-panel">
                <div class="crud-panel-header no-print">
                    <div>
                        <h2>Pratinjau Lembar Cetak A4 (Ukuran Stiker 54mm)</h2>
                        <p>Semua label dalam satu PO tertata rapi di kertas A4 dengan garis potong. Tanpa harga modal/HPP.</p>
                    </div>
                    <span class="crud-count-badge">{{ $labels->count() }} label</span>
                </div>

                <div class="crud-panel-body">
                    <div class="batch-a4-sheet" id="batchLabelsPrintArea">
                        <div class="batch-a4-header">
                            <div>
                                <strong>RN BEER · DAFTAR LABEL QR BATCH FIFO</strong>
                                <span>
                                    @if (isset($purchase))
                                        No. PO: {{ $purchase->purchase_number }}
                                        · Supplier: {{ $purchase->supplier?->name ?? '-' }}
                                        · Tgl Beli: {{ $purchase->purchase_date?->format('d/m/Y') ?? '-' }}
                                    @elseif (isset($batch))
                                        Batch Tunggal #{{ $batch->id }} · Tgl Masuk: {{ $batch->batch_date?->format('d/m/Y') ?? '-' }}
                                    @endif
                                </span>
                            </div>
                            <span class="batch-a4-count">Total: {{ $labels->count() }} Label Batch</span>
                        </div>

                        <div class="batch-labels-grid">
                            @foreach ($labels as $label)
                                @php
                                    $itemBatch = $label['batch'];
                                    $itemProduct = $label['product'];
                                    $itemPurchase = $label['purchase'];
                                @endphp
                                <article class="batch-sticker">
                                    <div class="batch-sticker-eyebrow">LABEL KARDUS FIFO · GUDANG</div>
                                    <div class="batch-sticker-id">BATCH #{{ $itemBatch->id }}</div>
                                    <div class="batch-sticker-product">{{ $itemProduct?->name ?? 'Produk' }}</div>
                                    <div class="batch-sticker-sku">SKU: {{ $itemProduct?->sku ?? '-' }}</div>

                                    <div class="batch-sticker-qr">
                                        {!! $label['qrSvg'] !!}
                                    </div>

                                    <div class="batch-sticker-meta">
                                        <div>
                                            <span>Tgl Masuk</span>
                                            <strong>{{ $itemBatch->batch_date?->format('d/m/Y') ?? '-' }}</strong>
                                        </div>
                                        <div>
                                            <span>Qty Dus</span>
                                            <strong>{{ number_format((int) $itemBatch->qty_in, 0, ',', '.') }} unit</strong>
                                        </div>
                                        @if ($itemPurchase)
                                            <div>
                                                <span>Ref. PO</span>
                                                <strong>{{ $itemPurchase->purchase_number }}</strong>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="batch-sticker-foot">Scan QR sebelum buka dus baru</div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>
        @endif
    </div>
@endsection
