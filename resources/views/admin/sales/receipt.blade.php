@extends('layouts.admin')

@section('title', 'Struk Penjualan')
@section('page-title', 'Detail & Struk Penjualan')
@section('page-subtitle', ($sale->invoice_number ?? '-') . ' · ' . ($sale->created_at?->format('d M Y H:i') ?? '-'))

@section('page-actions')
    <a href="{{ route('admin.sales.history') }}" class="btn btn-outline-secondary">
        Riwayat Penjualan
    </a>
@endsection

@section('content')
    @php
        $isCompleted = $sale->status === 'completed';

        $paymentMethod = strtolower((string) $sale->payment_method);
        $isCash = $paymentMethod === 'cash';
        $isSplit = $paymentMethod === 'split';

        $changeAmount = (float) $sale->change_amount;

        $paymentAmounts = $sale->payments
            ->groupBy(fn ($payment) => strtolower((string) $payment->payment_method))
            ->map(fn ($payments) => (float) $payments->sum('amount'));

        $cashAmount = (float) $paymentAmounts->get('cash', 0);
        $hasCashPayment = $cashAmount > 0;

        $activeNonCashMethods = collect([
            'qris' => 'QRIS',
            'transfer' => 'Transfer',
        ])
            ->filter(fn ($label, $method) => (float) $paymentAmounts->get($method, 0) > 0)
            ->values()
            ->implode(' dan ');

        $totalQty = (int) $sale->items->sum('qty');
    @endphp

    <div class="crud-page">
        <div class="receipt-detail-layout">
            {{-- Kolom Kiri: Detail Transaksi, Item Terjual & Aksi --}}
            <div class="receipt-detail-column no-print">
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Rincian Transaksi</h2>
                            <p>
                                Kasir: {{ $sale->soldBy?->name ?? '-' }}
                                @if ($sale->cashier_shift_id)
                                    · Shift #{{ $sale->cashier_shift_id }}
                                @endif
                                @if ($sale->settledShift)
                                    · Penjualan Susulan Shift #{{ $sale->settledShift->id }}
                                @endif
                            </p>
                        </div>
                        <span class="crud-status {{ $isCompleted ? 'is-success' : 'is-danger' }}">
                            {{ $isCompleted ? 'Selesai' : 'Dibatalkan' }}
                        </span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="receipt-meta-grid">
                            <div class="receipt-meta-tile">
                                <span>Total Item</span>
                                <strong>{{ number_format($totalQty, 0, ',', '.') }} pcs</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Metode Bayar</span>
                                <strong>{{ strtoupper($sale->payment_method ?? '-') }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Total Belanja</span>
                                <strong>Rp {{ number_format($sale->total, 0, ',', '.') }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Kembalian</span>
                                <strong>Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                    </div>

                    <div class="crud-panel-body is-flush">
                        <table class="table crud-table is-dense">
                            <thead>
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Harga Satuan</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sale->items as $item)
                                    <tr>
                                        <td>
                                            <div class="crud-cell-stack">
                                                <strong>{{ $item->product?->name ?? '-' }}</strong>
                                                @if ($item->product?->sku)
                                                    <small class="text-muted">{{ $item->product->sku }}</small>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-center tnum">{{ number_format($item->qty, 0, ',', '.') }}</td>
                                        <td class="text-end tnum">Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                                        <td class="text-end tnum fw-semibold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card receipt-action-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="receipt-action-heading">
                            <h3 class="card-title">Pembayaran &amp; Aksi</h3>
                            <small>{{ $sale->invoice_number }}</small>
                        </div>
                        <span class="crud-status {{ $isCompleted ? 'is-success' : 'is-danger' }}">
                            {{ $isCompleted ? 'Selesai' : 'Dibatalkan' }}
                        </span>
                    </div>

                    <div class="card-body">
                        <div class="payment-overview">
                            <div class="payment-overview-row">
                                <span>Metode Pembayaran</span>
                                <strong class="payment-method">{{ strtoupper($sale->payment_method ?? '-') }}</strong>
                            </div>

                            @if ($isSplit)
                                <div class="payment-breakdown">
                                    <div class="payment-breakdown-title">Rincian Pembayaran</div>
                                    @foreach (['cash' => 'Cash', 'qris' => 'QRIS', 'transfer' => 'Transfer'] as $method => $label)
                                        @php
                                            $methodAmount = (float) $paymentAmounts->get($method, 0);
                                        @endphp
                                        @if ($methodAmount > 0)
                                            <div class="payment-breakdown-row">
                                                <span>{{ $label }}</span>
                                                <strong>Rp {{ number_format($methodAmount, 0, ',', '.') }}</strong>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            <div class="payment-overview-row">
                                <span>Total Belanja</span>
                                <strong>Rp {{ number_format($sale->total, 0, ',', '.') }}</strong>
                            </div>

                            <div class="payment-overview-row">
                                <span>{{ $isSplit ? 'Total Pembayaran' : 'Uang Diterima' }}</span>
                                <strong>Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</strong>
                            </div>

                            <div class="payment-overview-row payment-change-row">
                                <span>Kembalian</span>
                                <strong>Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</strong>
                            </div>
                        </div>

                        {{-- Reminder Kasir --}}
                        @if ($isCompleted && ($isCash || ($isSplit && $hasCashPayment)) && $changeAmount > 0)
                            <div class="cashier-reminder cashier-reminder-warning" role="alert">
                                <div>
                                    <strong>Jangan lupa berikan kembalian</strong>
                                    <div class="cashier-reminder-amount">
                                        Rp {{ number_format($sale->change_amount, 0, ',', '.') }}
                                    </div>
                                    @if ($isSplit && $activeNonCashMethods !== '')
                                        <small class="mb-1">Pastikan pembayaran {{ $activeNonCashMethods }} sudah berhasil.</small>
                                    @endif
                                    <small>Pastikan jumlah kembalian sesuai sebelum pelanggan meninggalkan kasir.</small>
                                </div>
                            </div>
                        @elseif ($isCompleted && $isSplit)
                            <div class="cashier-reminder cashier-reminder-info">
                                <div>
                                    <strong>Pastikan seluruh pembayaran split berhasil</strong>
                                    @if ($activeNonCashMethods !== '')
                                        <small>Periksa status pembayaran {{ $activeNonCashMethods }}.</small>
                                    @endif
                                    @if ($hasCashPayment)
                                        <small>Pastikan uang tunai yang diterima sudah sesuai.</small>
                                    @endif
                                </div>
                            </div>
                        @elseif ($isCompleted && $isCash)
                            <div class="cashier-reminder cashier-reminder-success">
                                <div>
                                    <strong>Uang diterima pas</strong>
                                    <small>Transaksi ini tidak memiliki kembalian.</small>
                                </div>
                            </div>
                        @elseif ($isCompleted)
                            <div class="cashier-reminder cashier-reminder-info">
                                <div>
                                    <strong>Pastikan pembayaran sudah berhasil</strong>
                                    <small>Periksa status pembayaran {{ strtoupper($sale->payment_method) }} sebelum menyelesaikan pelayanan pelanggan.</small>
                                </div>
                            </div>
                        @endif

                        {{-- Aksi Utama (1 Primary + 2 Secondary sesuai hirarki tactile) --}}
                        <div class="receipt-cta-row">
                            <button type="button" class="btn btn-primary" onclick="window.print()">
                                Print Struk
                            </button>

                            <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-primary"
                                @if ($isCompleted && $isCash && $changeAmount > 0) onclick="return confirm('Pastikan kembalian Rp {{ number_format($sale->change_amount, 0, ',', '.') }} sudah diberikan kepada pelanggan. Lanjut ke transaksi baru?')" @endif>
                                Transaksi Baru
                            </a>

                            <a href="{{ route('admin.sales.history') }}" class="btn btn-outline-secondary">
                                Riwayat Penjualan
                            </a>
                        </div>

                        @if ($isCompleted)
                            <details class="void-action" {{ $errors->has('void_reason') || $errors->has('supervisor_pin') ? 'open' : '' }}>
                                <summary>Batalkan Transaksi</summary>

                                <div class="void-action-body">
                                    <div class="void-warning">
                                        Gunakan hanya jika terjadi kesalahan transaksi.
                                        Stok produk akan dikembalikan secara otomatis.
                                    </div>

                                    <form action="{{ route('admin.sales.void', $sale) }}" method="POST"
                                        onsubmit="return confirm('Yakin ingin membatalkan transaksi {{ $sale->invoice_number }}? Stok produk akan dikembalikan.')">
                                        @csrf
                                        @method('PUT')

                                        <div class="mb-3">
                                            <label for="void_reason" class="form-label">Alasan Void</label>
                                            <textarea name="void_reason" id="void_reason" class="form-control @error('void_reason') is-invalid @enderror"
                                                rows="3" placeholder="Contoh: Salah input item atau salah metode pembayaran" required>{{ old('void_reason') }}</textarea>
                                            @error('void_reason')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        @if (!auth()->user()->canAuthorizeCashier())
                                            <div class="mb-3">
                                                <label for="supervisor_pin" class="form-label">
                                                    PIN Supervisor <span class="text-danger">*</span>
                                                </label>
                                                <input type="password" name="supervisor_pin" id="supervisor_pin"
                                                    class="form-control @error('supervisor_pin') is-invalid @enderror"
                                                    placeholder="Masukkan PIN Supervisor untuk otorisasi" maxlength="10" required autocomplete="off">
                                                @error('supervisor_pin')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                                <small class="text-muted d-block mt-1">
                                                    Kasir memerlukan otorisasi PIN dari supervisor/admin untuk membatalkan transaksi.
                                                </small>
                                            </div>
                                        @endif

                                        <button type="submit" class="btn btn-danger w-100">
                                            Void / Batalkan Transaksi
                                        </button>
                                    </form>
                                </div>
                            </details>
                        @else
                            <div class="void-information">
                                <strong>Transaksi telah dibatalkan</strong>
                                <div class="void-information-row">
                                    <span>Oleh</span>
                                    <span>{{ $sale->voidedBy?->name ?? '-' }}</span>
                                </div>
                                <div class="void-information-row">
                                    <span>Pada</span>
                                    <span>{{ $sale->voided_at?->format('d M Y H:i') ?? '-' }}</span>
                                </div>
                                <div class="void-information-reason">
                                    <span>Alasan</span>
                                    <p>{{ $sale->void_reason ?? '-' }}</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Pratinjau Struk Thermal 58mm --}}
            <aside class="receipt-preview-column">
                <section class="crud-panel receipt-preview-panel">
                    <div class="crud-panel-header no-print">
                        <div>
                            <h2>Pratinjau Struk</h2>
                            <p>Format siap cetak printer thermal.</p>
                        </div>
                        <span class="crud-count-badge">58mm</span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="receipt-preview-stage">
                            <div class="thermal-receipt" id="receiptArea">
                            <div class="receipt-header">
                                <h4>RN BEER</h4>
                                <p>Struk Penjualan</p>
                            </div>

                            @if ($sale->status === 'void')
                                <div class="receipt-line"></div>
                                <div class="text-center">
                                    <strong>*** VOID ***</strong>
                                </div>
                                <div class="receipt-line"></div>
                            @endif

                            <div class="receipt-info">
                                <div>
                                    <span>Invoice</span>
                                    <span>{{ $sale->invoice_number }}</span>
                                </div>
                                <div>
                                    <span>Tanggal</span>
                                    <span>{{ $sale->created_at?->format('d/m/Y H:i') ?? '-' }}</span>
                                </div>
                                <div>
                                    <span>Kasir</span>
                                    <span>{{ $sale->soldBy?->name ?? '-' }}</span>
                                </div>
                                <div>
                                    <span>Bayar</span>
                                    <span>{{ strtoupper($sale->payment_method) }}</span>
                                </div>
                                <div>
                                    <span>Status</span>
                                    <span>{{ $sale->status === 'completed' ? 'COMPLETED' : 'VOID' }}</span>
                                </div>
                                @if ($sale->settledShift)
                                    <div>
                                        <span>Keterangan</span>
                                        <span>SUSULAN SHIFT #{{ $sale->settledShift->id }}</span>
                                    </div>
                                @endif
                            </div>

                            <div class="receipt-line"></div>

                            <div class="receipt-items">
                                @foreach ($sale->items as $item)
                                    <div class="receipt-item">
                                        <div class="item-name">{{ $item->product?->name ?? '-' }}</div>
                                        <div class="item-detail">
                                            <span>{{ $item->qty }} x Rp {{ number_format($item->price, 0, ',', '.') }}</span>
                                            <span>Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="receipt-line"></div>

                            <div class="receipt-summary">
                                <div>
                                    <span>Total</span>
                                    <strong>Rp {{ number_format($sale->total, 0, ',', '.') }}</strong>
                                </div>
                                <div>
                                    <span>Bayar</span>
                                    <span>Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
                                </div>
                                <div>
                                    <span>Kembali</span>
                                    <span>Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</span>
                                </div>
                            </div>

                            @if ($sale->status === 'void')
                                <div class="receipt-line"></div>
                                <div class="receipt-info">
                                    <div>
                                        <span>Void Oleh</span>
                                        <span>{{ $sale->voidedBy?->name ?? '-' }}</span>
                                    </div>
                                    <div>
                                        <span>Void Pada</span>
                                        <span>{{ $sale->voided_at?->format('d M Y H:i') ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="mt-1">
                                    <strong>Alasan Void:</strong>
                                    <br>
                                    {{ $sale->void_reason ?? '-' }}
                                </div>
                            @endif

                            <div class="receipt-line"></div>

                            <div class="receipt-footer">
                                @if ($sale->status === 'completed')
                                    <p>Terima kasih sudah berbelanja.</p>
                                    <p>Barang yang sudah dibeli tidak dapat dikembalikan.</p>
                                @else
                                    <p>Struk ini adalah bukti transaksi yang sudah dibatalkan.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

@if (request()->boolean('print'))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(function() {
                    window.print();
                }, 250);
            });
        </script>
    @endpush
@endif
