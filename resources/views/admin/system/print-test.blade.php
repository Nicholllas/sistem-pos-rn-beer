@extends('layouts.admin')

@section('title', 'Test Print Struk')
@section('page-title', 'Test Print Struk Browser')
@section('page-subtitle', 'Uji koneksi dialog cetak browser dan cek keselarasan layout struk sebelum transaksi kasir.')

@section('page-actions')
    <a href="{{ auth()->user()->role === 'cashier' ? route('admin.sales.pos') : route('admin.dashboard') }}"
        class="btn btn-outline-secondary">
        Kembali ke {{ auth()->user()->role === 'cashier' ? 'POS' : 'Dashboard' }}
    </a>
@endsection

@section('content')
    <div class="crud-page">
        <div class="receipt-detail-layout">
            {{-- Kolom Kiri: Panduan Uji Cetak & Tombol Aksi --}}
            <div class="receipt-detail-column no-print">
                <section class="crud-panel">
                    <div class="crud-panel-header">
                        <div>
                            <h2>Pengaturan &amp; Uji Cetak</h2>
                            <p>Cetak menggunakan dialog browser bawaan perangkat kasir.</p>
                        </div>
                        <span class="crud-status is-info">Browser Print</span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="receipt-meta-grid mb-3">
                            <div class="receipt-meta-tile">
                                <span>Operator</span>
                                <strong>{{ $operator?->name ?? '-' }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Waktu Uji</span>
                                <strong class="tnum">{{ $testedAt->format('d M Y H:i') }}</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Format Struk</span>
                                <strong>58mm Thermal</strong>
                            </div>
                            <div class="receipt-meta-tile">
                                <span>Metode Cetak</span>
                                <strong>Dialog Browser</strong>
                            </div>
                        </div>

                        <div class="mb-3">
                            <h3 class="h6 fw-semibold mb-2">Catatan Sebelum Mencetak</h3>
                            <ul class="mb-0 ps-3 text-muted small">
                                <li class="mb-1">Pastikan printer sudah menyala dan dipilih pada jendela dialog cetak browser.</li>
                                <li class="mb-1">Jika memakai kertas struk thermal 58mm, atur ukuran kertas sesuai printer dan nonaktifkan header/footer browser.</li>
                                <li>Periksa apakah garis putus-putus pada pratinjau terpotong rapi dalam satu baris saat hasil cetak keluar.</li>
                            </ul>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary" onclick="window.print()">
                                Cetak Halaman Uji
                            </button>

                            <a href="{{ route('admin.sales.pos') }}" class="btn btn-outline-secondary">
                                Buka Kasir POS
                            </a>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Pratinjau Struk Uji 58mm --}}
            <aside class="receipt-preview-column">
                <section class="crud-panel receipt-preview-panel">
                    <div class="crud-panel-header no-print">
                        <div>
                            <h2>Pratinjau Struk Uji</h2>
                            <p>Contoh tampilan cetak untuk validasi printer.</p>
                        </div>
                        <span class="crud-count-badge">58mm</span>
                    </div>

                    <div class="crud-panel-body">
                        <div class="receipt-preview-stage">
                            <div class="thermal-receipt" id="receiptArea">
                                <div class="receipt-header">
                                    <h4>RN BEER</h4>
                                    <p>HALAMAN UJI CETAK (TEST PRINT)</p>
                                </div>

                                <div class="receipt-line"></div>

                                <div class="receipt-info">
                                    <div>
                                        <span>Status</span>
                                        <span>UJI CETAK BROWSER</span>
                                    </div>
                                    <div>
                                        <span>Waktu</span>
                                        <span>{{ $testedAt->format('d/m/Y H:i:s') }}</span>
                                    </div>
                                    <div>
                                        <span>Operator</span>
                                        <span>{{ $operator?->name ?? '-' }}</span>
                                    </div>
                                </div>

                                <div class="receipt-line"></div>

                                <div class="receipt-items">
                                    <div class="receipt-item">
                                        <div class="item-name">[CONTOH ITEM BARIS 1]</div>
                                        <div class="item-detail">
                                            <span>1 x Rp 10.000</span>
                                            <span>Rp 10.000</span>
                                        </div>
                                    </div>
                                    <div class="receipt-item">
                                        <div class="item-name">[CONTOH ITEM BARIS 2]</div>
                                        <div class="item-detail">
                                            <span>2 x Rp 25.000</span>
                                            <span>Rp 50.000</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="receipt-line"></div>

                                <div class="receipt-summary">
                                    <div>
                                        <span>Total Contoh</span>
                                        <strong>Rp 60.000</strong>
                                    </div>
                                    <div>
                                        <span>Bayar</span>
                                        <span>Rp 100.000</span>
                                    </div>
                                    <div>
                                        <span>Kembali</span>
                                        <span>Rp 40.000</span>
                                    </div>
                                </div>

                                <div class="receipt-line"></div>

                                <div class="receipt-footer">
                                    <p>Hasil cetak contoh — bukan transaksi penjualan.</p>
                                    <p>Jika teks dan garis terbaca utuh, printer siap dipakai.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
