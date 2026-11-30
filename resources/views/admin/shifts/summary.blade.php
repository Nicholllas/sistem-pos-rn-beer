@extends('layouts.admin')

@section('title', 'Laporan Penutupan Shift & Rekonsiliasi Kas #' . $shift->id)
@section('page-title', 'Laporan Penutupan Shift & Rekonsiliasi Kas')
@section('page-subtitle', 'Ringkasan penerimaan kas, hasil perhitungan uang fisik, dan status penyelesaian selisih.')

@section('page-actions')
    <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-primary">
        Kembali ke POS
    </a>
    @if (auth()->user()->isSupervisorOrAdmin())
        <a href="{{ route('admin.shifts.index') }}" class="btn btn-outline-secondary">
            Daftar Shift
        </a>
    @endif
@endsection

@section('content')
    @php
        $diff = (float) ($shift->cash_discrepancy ?? 0);
        $isShortage = $diff < 0;
        $statusClass = $diff == 0 ? 'is-success' : ($isShortage ? 'is-danger' : 'is-warning');
        $statusLabel = $diff == 0 ? 'Sesuai (Rp 0)' : ($isShortage ? 'Kurang (-Rp ' . number_format(abs($diff), 0, ',', '.') . ')' : 'Lebih (+Rp ' . number_format($diff, 0, ',', '.') . ')');
        $statusShortLabel = $diff == 0 ? 'Sesuai' : ($isShortage ? 'Kurang' : 'Lebih');
    @endphp

    <div class="crud-page">
        <div class="shift-report-layout">
            {{-- Kolom Kiri: Dokumen Laporan Resmi Penutupan Shift --}}
            <div class="shift-report-main">
                <section class="crud-panel" id="shiftReportArea">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Laporan Penutupan Shift #{{ $shift->id }}</h2>
                            <p>
                                Buka: {{ $shift->opened_at?->format('d/m/Y H:i') ?? '-' }}
                                · Tutup: {{ $shift->closed_at?->format('d/m/Y H:i') ?? '-' }}
                            </p>
                        </div>
                        <span class="crud-status {{ $statusClass }}">
                            {{ $statusLabel }}
                        </span>
                    </div>

                    <div class="crud-panel-body">
                        {{-- Identitas & Otorisasi Shift --}}
                        <div class="receipt-meta-grid mb-4">
                            <div class="receipt-meta-tile">
                                <span>Kasir Bertugas</span>
                                <strong>{{ $shift->user?->name ?? '-' }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Ditutup Oleh</span>
                                <strong>{{ $shift->closedBy?->name ?? ($shift->user?->name ?? '-') }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Otorisasi Supervisor</span>
                                <strong>{{ $shift->closedSupervisor?->name ?? 'Tidak Perlu' }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Status Shift</span>
                                <strong>DITUTUP</strong>
                            </div>
                        </div>

                        {{-- Bagian A: Rekapitulasi Penjualan Shift --}}
                        <div class="mb-4">
                            <h3 class="shift-report-section-title">Rekapitulasi Penjualan Shift</h3>
                            <div class="shift-report-table-box">
                                <table class="table crud-table is-dense">
                                    <tbody>
                                        <tr>
                                            <td>Penjualan Tunai Bersih (Cash)</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->total_cash_sales, 0, ',', '.') }}</td>
                                        </tr>
                                        <tr>
                                            <td>Penjualan QRIS (Non-Tunai)</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->total_qris_sales, 0, ',', '.') }}</td>
                                        </tr>
                                        <tr>
                                            <td>Penjualan Transfer Bank</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->total_transfer_sales, 0, ',', '.') }}</td>
                                        </tr>
                                        @if ((float) $shift->total_cash_refund > 0)
                                            <tr>
                                                <td class="text-danger">Info Void / Refund Tunai</td>
                                                <td class="text-end tnum text-danger">Rp {{ number_format((float) $shift->total_cash_refund, 0, ',', '.') }}</td>
                                            </tr>
                                        @endif
                                        <tr class="shift-report-total-row">
                                            <td>Total Penjualan Shift</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->total_sales, 0, ',', '.') }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Bagian B: Rekonsiliasi Laci Kas Fisik --}}
                        <div class="mb-4">
                            <h3 class="shift-report-section-title">Rekonsiliasi Uang Tunai di Laci</h3>
                            <div class="shift-report-table-box">
                                <table class="table crud-table is-dense">
                                    <tbody>
                                        <tr>
                                            <td>Modal Awal Kas (Starting Float)</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->starting_cash, 0, ',', '.') }}</td>
                                        </tr>
                                        <tr>
                                            <td>(+) Penerimaan Tunai Bersih</td>
                                            <td class="text-end tnum">Rp {{ number_format((float) $shift->total_cash_sales, 0, ',', '.') }}</td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold">Ekspektasi Uang Tunai di Laci</td>
                                            <td class="text-end tnum fw-semibold">Rp {{ number_format((float) $shift->expected_cash, 0, ',', '.') }}</td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold">Uang Fisik Dihitung (Actual Cash)</td>
                                            <td class="text-end tnum fw-semibold">Rp {{ number_format((float) ($shift->actual_cash ?? 0), 0, ',', '.') }}</td>
                                        </tr>
                                        <tr class="shift-report-total-row">
                                            <td>Selisih Kas</td>
                                            <td class="text-end tnum">{{ $statusLabel }}</td>
                                        </tr>
                                        @if ($shift->hasDiscrepancy())
                                            <tr>
                                                <td>Status Penyelesaian Selisih</td>
                                                <td class="text-end">
                                                    <span class="crud-status {{ $shift->discrepancy_status === 'resolved' ? 'is-success' : 'is-warning' }}">
                                                        {{ $shift->discrepancy_status === 'resolved' ? $shift->discrepancyResolutionLabel() : 'Pending Review' }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Catatan Penutupan & Penyelesaian --}}
                        @if ($shift->closing_notes)
                            <div class="crud-info-box mb-3">
                                <strong>Catatan Penutupan Shift</strong>
                                <p>{{ $shift->closing_notes }}</p>
                            </div>
                        @endif

                        @if ($shift->discrepancy_status === 'resolved' && $shift->resolution_notes)
                            <div class="crud-info-box mb-3">
                                <strong>Catatan Penyelesaian Selisih</strong>
                                <p>{{ $shift->resolution_notes }}</p>
                            </div>
                        @endif

                        {{-- Tanda Tangan Verifikasi --}}
                        <div class="shift-signature-grid">
                            <div class="shift-signature-box">
                                <span>Kasir Bertugas</span>
                                <div class="shift-signature-line"></div>
                                <strong>{{ $shift->user?->name ?? 'Kasir' }}</strong>
                            </div>
                            <div class="shift-signature-box">
                                <span>Verifikasi Supervisor / Admin</span>
                                <div class="shift-signature-line"></div>
                                <strong>{{ $shift->closedSupervisor?->name ?? ($shift->closedBy?->name ?? 'Supervisor / Admin') }}</strong>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Ringkasan, Aksi & Penyelesaian Cash Ledger --}}
            <aside class="shift-report-sidebar d-print-none">
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Aksi &amp; Ringkasan</h2>
                            <p>Shift #{{ $shift->id }} · {{ $shift->user?->name ?? '-' }}</p>
                        </div>
                        <span class="crud-status {{ $statusClass }}">
                            {{ $statusShortLabel }}
                        </span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="crud-kv-list mb-3">
                            <div class="crud-kv-row">
                                <span>Ekspektasi Kas</span>
                                <strong class="tnum">Rp {{ number_format((float) $shift->expected_cash, 0, ',', '.') }}</strong>
                            </div>
                            <div class="crud-kv-row">
                                <span>Kas Fisik</span>
                                <strong class="tnum">Rp {{ number_format((float) ($shift->actual_cash ?? 0), 0, ',', '.') }}</strong>
                            </div>
                            <div class="crud-kv-row">
                                <span>Selisih Kas</span>
                                <strong class="tnum">{{ $diff == 0 ? 'Rp 0' : ($isShortage ? '-Rp ' . number_format(abs($diff), 0, ',', '.') : '+Rp ' . number_format($diff, 0, ',', '.')) }}</strong>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <button type="button" class="btn btn-primary w-100" onclick="window.print()">
                                Cetak Laporan Penutupan
                            </button>
                            <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-primary w-100">
                                Buka Shift Baru
                            </a>
                            @if (auth()->user()->isSupervisorOrAdmin())
                                <a href="{{ route('admin.shifts.index') }}" class="btn btn-outline-secondary w-100">
                                    Daftar Shift &amp; Rekonsiliasi
                                </a>
                            @endif
                        </div>
                    </div>
                </section>

                @if (auth()->user()->isAdmin() && $shift->hasDiscrepancy())
                    <section class="crud-panel">
                        <div class="crud-panel-header">
                            <div>
                                <h2>Penyelesaian Selisih Kas</h2>
                                <p>Sinkronkan selisih kas ke Cash Ledger atau selesaikan secara administratif.</p>
                            </div>
                            @if ($shift->isPendingDiscrepancy())
                                <span class="crud-status is-warning">Pending</span>
                            @else
                                <span class="crud-status is-success">Selesai</span>
                            @endif
                        </div>

                        <div class="crud-panel-body">
                            @if ($shift->isPendingDiscrepancy())
                                @if (! $isShortage)
                                    <div class="purchase-process-info mt-0 mb-3">
                                        <strong>Barang terjual lupa diinput kasir di POS?</strong>
                                        <p class="small mb-2 mt-1">Catat penjualan susulan untuk memotong stok FIFO dan menambah pemasukan penjualan tanpa mengotori kas shift hari ini.</p>
                                        <a href="{{ route('admin.shifts.catchup-sale.create', $shift) }}" class="btn btn-sm btn-outline-primary w-100">
                                            Catat Penjualan Susulan (+Rp {{ number_format($diff, 0, ',', '.') }})
                                        </a>
                                    </div>
                                @endif

                                <form action="{{ route('admin.shifts.resolve-discrepancy', $shift) }}" method="POST">
                                    @csrf

                                    <div class="mb-3">
                                        <label for="resolution" class="form-label">Metode Penyelesaian <span class="crud-required">*</span></label>
                                        <select name="resolution" id="resolution" class="form-select crud-form-control @error('resolution') is-invalid @enderror" data-no-combobox required>
                                            <option value="ledger_adjustment" @selected(old('resolution', 'ledger_adjustment') === 'ledger_adjustment')>
                                                Sesuaikan ke Cash Ledger ({{ $isShortage ? 'Catat Pengeluaran Selisih Kurang' : 'Catat Pemasukan Selisih Lebih' }})
                                            </option>
                                            @if ($isShortage)
                                                <option value="cashier_covered" @selected(old('resolution') === 'cashier_covered')>
                                                    Diganti / Disetor oleh Kasir (Saldo Cash Ledger Tetap)
                                                </option>
                                            @endif
                                            <option value="manual_resolved" @selected(old('resolution') === 'manual_resolved')>
                                                Diselesaikan Manual Tanpa Penyesuaian Ledger
                                            </option>
                                        </select>
                                        @error('resolution')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3" id="summaryAccountWrapper">
                                        <label for="finance_account_id" class="form-label">Akun Cash Ledger <span class="crud-required">*</span></label>
                                        <select name="finance_account_id" id="finance_account_id" class="form-select crud-form-control @error('finance_account_id') is-invalid @enderror" data-no-combobox>
                                            @foreach ($financeAccounts as $account)
                                                <option value="{{ $account->id }}" @selected(old('finance_account_id', $financeAccounts->first()?->id) == $account->id)>
                                                    {{ $account->name }} ({{ strtoupper($account->type) }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('finance_account_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3">
                                        <label for="resolution_notes" class="form-label">Catatan Penyelesaian <span class="crud-required">*</span></label>
                                        <textarea name="resolution_notes" id="resolution_notes" rows="3"
                                            class="form-control crud-form-control @error('resolution_notes') is-invalid @enderror"
                                            placeholder="Contoh: Disetujui oleh owner sebagai selisih uang kembalian..." required>{{ old('resolution_notes') }}</textarea>
                                        @error('resolution_notes')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100">
                                        Simpan Penyelesaian Selisih
                                    </button>
                                </form>
                            @else
                                <div class="crud-kv-list">
                                    <div class="crud-kv-row">
                                        <span>Diselesaikan Oleh</span>
                                        <strong>{{ $shift->resolvedBy?->name ?? '-' }}</strong>
                                    </div>
                                    <div class="crud-kv-row">
                                        <span>Waktu Selesai</span>
                                        <strong>{{ $shift->resolved_at?->format('d/m/Y H:i') ?? '-' }}</strong>
                                    </div>
                                    <div class="crud-kv-row">
                                        <span>Metode</span>
                                        <strong>{{ $shift->discrepancyResolutionLabel() }}</strong>
                                    </div>
                                    @if ($shift->catchupSale)
                                        <div class="crud-kv-row">
                                            <span>Invoice Susulan</span>
                                            <strong>
                                                <a href="{{ route('admin.sales.receipt', $shift->catchupSale) }}">
                                                    {{ $shift->catchupSale->invoice_number }}
                                                </a>
                                            </strong>
                                        </div>
                                    @endif
                                    @if ($shift->financeTransaction)
                                        <div class="crud-kv-row">
                                            <span>Cash Ledger</span>
                                            <strong>
                                                <a href="{{ route('admin.finance.transactions.show', $shift->financeTransaction) }}">
                                                    {{ $shift->financeTransaction->transaction_number }}
                                                </a>
                                            </strong>
                                        </div>
                                    @endif
                                </div>

                                @if ($shift->resolution_notes)
                                    <div class="crud-info-box">
                                        <strong>Catatan Penyelesaian</strong>
                                        <p>{{ $shift->resolution_notes }}</p>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </section>
                @endif
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const resolutionSelect = document.getElementById('resolution');
            const accountWrapper = document.getElementById('summaryAccountWrapper');

            if (resolutionSelect && accountWrapper) {
                const toggleAccountField = () => {
                    const needsAccount = resolutionSelect.value === 'ledger_adjustment';
                    accountWrapper.classList.toggle('d-none', !needsAccount);
                };

                resolutionSelect.addEventListener('change', toggleAccountField);
                toggleAccountField();
            }
        });
    </script>
@endpush
