<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>
        @yield('title', 'Admin Dashboard') - {{ config('app.name', 'RNBeer POS') }}
    </title>

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Google Fonts: Roboto & Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200">

    @vite(['resources/css/app.css', 'resources/js/admin-core.js'])

    @stack('styles')
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    @php
        $authUser = auth()->user();

        $roleLabels = [
            'admin' => 'Administrator',
            'supervisor' => 'Supervisor',
            'cashier' => 'Kasir',
        ];

        $userRole = $roleLabels[$authUser->role] ?? 'User';

        $homeRoute = $authUser->role === 'cashier' ? route('admin.sales.pos') : route('admin.dashboard');

        $userInitials = collect(explode(' ', trim($authUser->name)))
            ->filter()
            ->take(2)
            ->map(fn($word) => strtoupper(substr($word, 0, 1)))
            ->implode('');

        $isDashboardActive = request()->routeIs('admin.dashboard');

        $isCategoryActive = request()->routeIs('admin.categories.*');
        $isProductActive = request()->routeIs('admin.products.index', 'admin.products.create', 'admin.products.edit', 'admin.products.trash');
        $isProductAnalyticsActive = request()->routeIs('admin.products.analytics');
        $isSupplierActive = request()->routeIs('admin.suppliers.*');
        $isUserActive = request()->routeIs('admin.users.*');
        $isActivityLogActive = request()->routeIs('admin.activity-logs.*');

        $isPosActive = request()->routeIs('admin.sales.pos');
        $isSalesHistoryActive = request()->routeIs('admin.sales.history', 'admin.sales.receipt');
        $isShiftActive = request()->routeIs('admin.shifts.*');

        $isPurchaseCreateActive = request()->routeIs('admin.purchases.create');

        $isPurchaseHistoryActive = request()->routeIs('admin.purchases.index', 'admin.purchases.show');

        $isStockInActive = request()->routeIs('admin.inventory.stock-in*');

        $isAdjustmentActive = request()->routeIs('admin.inventory.adjustment*');

        $isLowStockActive = request()->routeIs('admin.inventory.low-stock');

        $isStockLogActive = request()->routeIs('admin.inventory.logs');

        $isBatchActive = request()->routeIs('admin.inventory.batches');

        $isDisplayRestockActive = request()->routeIs('admin.inventory.display-restock');

        $isFinanceDashboardActive = request()->routeIs('admin.finance.dashboard');

        $isFinanceReconciliationActive = request()->routeIs('admin.finance.reconciliation.*');

        $isFinanceAccountActive = request()->routeIs('admin.finance.accounts.*');

        $isFinanceCategoryActive = request()->routeIs('admin.finance.categories.*');

        $isFinanceTransactionActive = request()->routeIs('admin.finance.transactions.*');

        $isSalesReportActive = request()->routeIs('admin.reports.sales');

        $isInventoryReportActive = request()->routeIs('admin.reports.inventory');

        $isPurchaseReportActive = request()->routeIs('admin.reports.purchases');
    @endphp

    <div class="app-wrapper">

        {{-- =====================================================
             TOP NAVBAR
        ====================================================== --}}
        <nav class="app-header navbar navbar-expand bg-body">
            <div class="container-fluid px-3">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn app-sidebar-toggle" data-lte-toggle="sidebar"
                        aria-label="Buka atau tutup sidebar">
                        <span class="material-symbols-outlined">menu</span>
                    </button>

                    <a href="{{ $homeRoute }}" class="app-header-brand d-flex align-items-center">
                        <span class="app-header-brand-name">
                            RNBeer
                        </span>

                        <span class="app-header-brand-module d-none d-sm-inline">
                            {{ $authUser->role === 'cashier' ? 'Kasir POS' : 'Admin Panel' }}
                        </span>
                    </a>
                </div>

                <div class="navbar-nav ms-auto">
                    <div class="nav-item dropdown">
                        <button type="button" class="btn app-user-menu" data-bs-toggle="dropdown"
                            aria-expanded="false">
                            <span class="app-user-avatar">
                                {{ $userInitials ?: 'U' }}
                            </span>

                            <span class="app-user-info d-none d-sm-flex">
                                <strong>{{ $authUser->name }}</strong>
                                <small>{{ $userRole }}</small>
                            </span>

                            <span class="material-symbols-outlined app-user-chevron">
                                expand_more
                            </span>
                        </button>

                        <div class="dropdown-menu dropdown-menu-end app-user-dropdown">
                            <div class="app-user-dropdown-header">
                                <span class="app-user-avatar app-user-avatar-large">
                                    {{ $userInitials ?: 'U' }}
                                </span>

                                <div>
                                    <strong>{{ $authUser->name }}</strong>
                                    <small>{{ $authUser->email }}</small>
                                </div>
                            </div>

                            <div class="dropdown-divider"></div>

                            <a href="{{ $homeRoute }}" class="dropdown-item d-flex align-items-center gap-2">
                                <span class="material-symbols-outlined" style="font-size: 18px;">home</span>
                                Halaman Utama
                            </a>

                            @if ($authUser->role === 'cashier')
                                <a href="{{ route('admin.sales.history') }}" class="dropdown-item d-flex align-items-center gap-2">
                                    <span class="material-symbols-outlined" style="font-size: 18px;">receipt_long</span>
                                    Riwayat Penjualan
                                </a>
                            @endif

                            <div class="dropdown-divider"></div>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf

                                <button type="submit" class="dropdown-item app-logout-button d-flex align-items-center gap-2">
                                    <span class="material-symbols-outlined" style="font-size: 18px;">logout</span>
                                    Keluar dari Sistem
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        {{-- =====================================================
             SIDEBAR
        ====================================================== --}}
        <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
            <div class="sidebar-brand">
                <a href="{{ $homeRoute }}" class="brand-link">
                    <span class="brand-mark">
                        RN
                    </span>

                    <span class="brand-content">
                        <strong>RNBeer</strong>
                        <small>Point of Sale</small>
                    </span>
                </a>
            </div>

            <div class="sidebar-wrapper" data-sidebar-scroll>
                <nav class="mt-2">
                    <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">
                        <li class="nav-header">
                            UTAMA
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('admin.dashboard') }}"
                                class="nav-link {{ $isDashboardActive ? 'active' : '' }}"
                                @if ($isDashboardActive) aria-current="page" @endif>
                                <span class="material-symbols-outlined nav-icon">dashboard</span>
                                <p>Dashboard Penjualan</p>
                            </a>
                        </li>

                        @if ($authUser->role === 'admin')
                            <li class="nav-header">
                                MASTER DATA
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.categories.index') }}"
                                    class="nav-link {{ $isCategoryActive ? 'active' : '' }}"
                                    @if ($isCategoryActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">category</span>
                                    <p>Kategori</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.products.index') }}"
                                    class="nav-link {{ $isProductActive ? 'active' : '' }}"
                                    @if ($isProductActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">inventory_2</span>
                                    <p>Produk</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.products.analytics') }}"
                                    class="nav-link {{ $isProductAnalyticsActive ? 'active' : '' }}"
                                    @if ($isProductAnalyticsActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">sell</span>
                                    <p>Analitik &amp; Pricing</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.suppliers.index') }}"
                                    class="nav-link {{ $isSupplierActive ? 'active' : '' }}"
                                    @if ($isSupplierActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">local_shipping</span>
                                    <p>Supplier</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.users.index') }}"
                                    class="nav-link {{ $isUserActive ? 'active' : '' }}"
                                    @if ($isUserActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">group</span>
                                    <p>Manajemen User</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.activity-logs.index') }}"
                                    class="nav-link {{ $isActivityLogActive ? 'active' : '' }}"
                                    @if ($isActivityLogActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">history_edu</span>
                                    <p>Log Aktivitas</p>
                                </a>
                            </li>
                        @endif

                        <li class="nav-header">
                            TRANSAKSI
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('admin.sales.pos') }}"
                                class="nav-link nav-link-primary {{ $isPosActive ? 'active' : '' }}"
                                @if ($isPosActive) aria-current="page" @endif>
                                <span class="material-symbols-outlined nav-icon">point_of_sale</span>

                                <p>
                                    Penjualan / Kasir
                                </p>

                                <span class="nav-link-badge">
                                    POS
                                </span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('admin.sales.history') }}"
                                class="nav-link {{ $isSalesHistoryActive ? 'active' : '' }}"
                                @if ($isSalesHistoryActive) aria-current="page" @endif>
                                <span class="material-symbols-outlined nav-icon">receipt_long</span>
                                <p>Riwayat Penjualan</p>
                            </a>
                        </li>

                        @if ($authUser->isSupervisorOrAdmin())
                            <li class="nav-item">
                                <a href="{{ route('admin.shifts.index') }}"
                                    class="nav-link {{ $isShiftActive ? 'active' : '' }}"
                                    @if ($isShiftActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">badge</span>
                                    <p>Shift & Rekonsiliasi Kas</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.purchases.create') }}"
                                    class="nav-link {{ $isPurchaseCreateActive ? 'active' : '' }}"
                                    @if ($isPurchaseCreateActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">shopping_bag</span>
                                    <p>Pembelian Stok</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.purchases.index') }}"
                                    class="nav-link {{ $isPurchaseHistoryActive ? 'active' : '' }}"
                                    @if ($isPurchaseHistoryActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">history</span>
                                    <p>Riwayat Pembelian Stok</p>
                                </a>
                            </li>

                        @endif

                        <li class="nav-header">
                            INVENTORY
                        </li>

                        <li class="nav-item">
                            <a href="{{ route('admin.inventory.display-restock') }}"
                                class="nav-link {{ $isDisplayRestockActive ? 'active' : '' }}"
                                @if ($isDisplayRestockActive) aria-current="page" @endif>
                                <span class="material-symbols-outlined nav-icon">kitchen</span>
                                <p>Restock Display</p>
                            </a>
                        </li>

                        @if ($authUser->isSupervisorOrAdmin())
                            <li class="nav-item">
                                <a href="{{ route('admin.inventory.stock-in') }}"
                                    class="nav-link {{ $isStockInActive ? 'active' : '' }}"
                                    @if ($isStockInActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">add_box</span>
                                    <p>Stok Masuk Manual</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.inventory.adjustment') }}"
                                    class="nav-link {{ $isAdjustmentActive ? 'active' : '' }}"
                                    @if ($isAdjustmentActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">tune</span>
                                    <p>Penyesuaian Stok</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.inventory.low-stock') }}"
                                    class="nav-link {{ $isLowStockActive ? 'active' : '' }}"
                                    @if ($isLowStockActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">warning</span>
                                    <p>Stok Menipis</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.inventory.logs') }}"
                                    class="nav-link {{ $isStockLogActive ? 'active' : '' }}"
                                    @if ($isStockLogActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">swap_vert</span>
                                    <p>Log Stok</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.inventory.batches') }}"
                                    class="nav-link {{ $isBatchActive ? 'active' : '' }}"
                                    @if ($isBatchActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">layers</span>
                                    <p>Batch FIFO</p>
                                </a>
                            </li>
                        @endif

                        @if ($authUser->role === 'admin')

                            <li class="nav-header">
                                FINANCE
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.finance.dashboard') }}"
                                    class="nav-link {{ $isFinanceDashboardActive ? 'active' : '' }}"
                                    @if ($isFinanceDashboardActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">account_balance</span>
                                    <p>Dashboard Finance</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.finance.transactions.index') }}"
                                    class="nav-link {{ $isFinanceTransactionActive ? 'active' : '' }}"
                                    @if ($isFinanceTransactionActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">receipt</span>

                                    <p>Cash Ledger</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.finance.reconciliation.index') }}"
                                    class="nav-link {{ $isFinanceReconciliationActive ? 'active' : '' }}"
                                    @if ($isFinanceReconciliationActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">account_balance_wallet</span>
                                    <p>Rekonsiliasi Finance</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.finance.accounts.index') }}"
                                    class="nav-link {{ $isFinanceAccountActive ? 'active' : '' }}"
                                    @if ($isFinanceAccountActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">payments</span>

                                    <p>Akun Kas & Bank</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.finance.categories.index') }}"
                                    class="nav-link {{ $isFinanceCategoryActive ? 'active' : '' }}"
                                    @if ($isFinanceCategoryActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">label</span>

                                    <p>Kategori Finance</p>
                                </a>
                            </li>

                            <li class="nav-header">
                                LAPORAN
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.reports.sales') }}"
                                    class="nav-link {{ $isSalesReportActive ? 'active' : '' }}"
                                    @if ($isSalesReportActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">bar_chart</span>
                                    <p>Laporan Penjualan</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.reports.inventory') }}"
                                    class="nav-link {{ $isInventoryReportActive ? 'active' : '' }}"
                                    @if ($isInventoryReportActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">inventory</span>
                                    <p>Laporan Stok</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('admin.reports.purchases') }}"
                                    class="nav-link {{ $isPurchaseReportActive ? 'active' : '' }}"
                                    @if ($isPurchaseReportActive) aria-current="page" @endif>
                                    <span class="material-symbols-outlined nav-icon">shopping_cart</span>
                                    <p>Laporan Pembelian Stok</p>
                                </a>
                            </li>
                        @endif
                    </ul>
                </nav>
            </div>

            @php
                $initialCheckedAt = now()->format('H:i:s');
            @endphp
            <div class="sidebar-footer is-online" data-sidebar-status
                data-health-url="{{ route('admin.system.health') }}"
                data-initial-time="{{ $initialCheckedAt }}">
                <button type="button" class="sidebar-status-trigger" data-status-refresh
                    aria-live="polite" title="Klik untuk cek ulang koneksi ke server &amp; database">
                    <span class="sidebar-footer-status" aria-hidden="true"></span>

                    <span class="sidebar-status-copy">
                        <strong data-status-label>Server terhubung</strong>
                        <small data-status-meta>DB aktif &middot; {{ $initialCheckedAt }}</small>
                    </span>
                </button>

                <div class="sidebar-footer-actions">
                    <a href="{{ route('admin.system.print-test') }}"
                        class="sidebar-print-shortcut {{ request()->routeIs('admin.system.print-test') ? 'is-active' : '' }}"
                        title="Buka halaman uji cetak struk lewat dialog browser">
                        <span class="material-symbols-outlined" aria-hidden="true">print</span>
                        <span class="sidebar-print-shortcut-label">Test Print</span>
                    </a>
                </div>
            </div>
        </aside>

        {{-- =====================================================
             MAIN CONTENT
        ====================================================== --}}
        <main class="app-main" id="main">
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="page-heading">
                        <div>
                            <h1>
                                @yield('page-title', 'Dashboard')
                            </h1>

                            @hasSection('page-subtitle')
                                <p>
                                    @yield('page-subtitle')
                                </p>
                            @endif
                        </div>

                        @hasSection('page-actions')
                            <div class="page-heading-actions">
                                @yield('page-actions')
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    @if (session('success'))
                        <div class="alert app-alert app-alert-success alert-dismissible fade show" role="alert">
                            <span class="material-symbols-outlined app-alert-icon">check_circle</span>

                            <div class="app-alert-content">
                                <strong>Berhasil</strong>
                                <span>{{ session('success') }}</span>
                            </div>

                            <button type="button" class="btn-close" data-bs-dismiss="alert"
                                aria-label="Tutup"></button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert app-alert app-alert-danger alert-dismissible fade show" role="alert">
                            <span class="material-symbols-outlined app-alert-icon">error</span>

                            <div class="app-alert-content">
                                <strong>Periksa kembali input</strong>

                                <span>
                                    Ada data yang belum sesuai.
                                </span>

                                <ul>
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>

                            <button type="button" class="btn-close" data-bs-dismiss="alert"
                                aria-label="Tutup"></button>
                        </div>
                    @endif

                    @yield('content')
                </div>
            </div>
        </main>

        {{-- =====================================================
             FOOTER
        ====================================================== --}}
        <footer class="app-footer">
            <span>
                &copy; {{ now()->year }} RNBeer POS
            </span>

            <span class="d-none d-sm-inline">
                {{ $authUser->role === 'cashier' ? 'Kasir POS' : 'Dashboard Administrator' }}
            </span>
        </footer>
    </div>

    @stack('scripts')
</body>

</html>

