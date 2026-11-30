@php
    $traffic = $salesTraffic;
    $hourlyBuckets = $traffic['hourly'] ?? [];
    $weekdays = $traffic['weekdays'] ?? [];
    $peakHour = $traffic['peak_hour'] ?? null;
    $peakRevenueHour = $traffic['peak_revenue_hour'] ?? null;
    $goldenWindow = $traffic['golden_window'] ?? null;
    $quietHour = $traffic['quiet_hour'] ?? null;
    $busiestWeekday = $traffic['busiest_weekday'] ?? null;
    $goldenHours = $goldenWindow['hours'] ?? [];

    $initialHour = $peakHour['hour'] ?? 19;
    $initialBucket = $hourlyBuckets[$initialHour] ?? [
        'hour' => $initialHour,
        'range_label' => sprintf('%02d:00 - %02d:00', $initialHour, ($initialHour + 1) % 24),
        'transactions' => 0,
        'revenue' => 0,
        'avg_basket' => 0,
        'share_transactions' => 0,
        'share_revenue' => 0,
        'tier' => 'empty',
        'tier_label' => 'Belum ada',
    ];

    $maxTx = max(1, (int) ($traffic['max_hourly_transactions'] ?? 0));
    $plotLeft = 54;
    $plotRight = 944;
    $plotWidth = $plotRight - $plotLeft;
    $baselineY = 212;
    $plotHeight = 192;
    $slotWidth = $plotWidth / 24;
    $barWidth = 22;
    $barOffset = ($slotWidth - $barWidth) / 2;

    $alpineConfig = [
        'period' => $traffic['period'] ?? '7d',
        'hourly' => $hourlyBuckets,
        'weekdays' => $weekdays,
        'goldenHours' => $goldenHours,
        'maxTransactions' => (int) ($traffic['max_hourly_transactions'] ?? 0),
        'maxRevenue' => (float) ($traffic['max_hourly_revenue'] ?? 0),
        'maxWeekdayTransactions' => (float) ($traffic['max_weekday_avg_transactions'] ?? 0),
        'maxWeekdayRevenue' => (float) ($traffic['max_weekday_avg_revenue'] ?? 0),
        'initialHour' => (int) $initialHour,
    ];
@endphp

<section
    id="sales-traffic-panel"
    class="dashboard-panel dashboard-traffic-panel"
    x-data="salesTrafficChart(@js($alpineConfig))"
>
    <div class="dashboard-panel-header dashboard-traffic-header">
        <div>
            <h3>Grafik Penjualan &amp; Deteksi Jam Ramai</h3>
            <p class="tnum">
                {{ $traffic['period_label'] }} ({{ $traffic['date_range_label'] }})
                &middot;
                {{ number_format($traffic['total_transactions'], 0, ',', '.') }} transaksi
                &middot;
                Rp {{ number_format($traffic['total_revenue'], 0, ',', '.') }}
            </p>
        </div>

        <div class="dashboard-traffic-controls">
            <div class="dashboard-segmented" role="group" aria-label="Pilih periode grafik">
                @foreach ([
                    'today' => 'Hari Ini',
                    '7d' => '7 Hari',
                    '30d' => '30 Hari',
                ] as $periodKey => $periodText)
                    <a
                        href="{{ route('admin.dashboard', ['traffic_period' => $periodKey]) }}#sales-traffic-panel"
                        @class([
                            'dashboard-segment-btn',
                            'is-active' => ($traffic['period'] ?? '7d') === $periodKey,
                        ])
                    >
                        {{ $periodText }}
                    </a>
                @endforeach

                <button
                    type="button"
                    class="dashboard-segment-btn"
                    :class="{ 'is-active': showCustomRange }"
                    @click="showCustomRange = ! showCustomRange"
                >
                    Kustom
                </button>
            </div>

            <div class="dashboard-segmented" role="group" aria-label="Pilih metrik grafik">
                <button
                    type="button"
                    class="dashboard-segment-btn"
                    :class="{ 'is-active': metric === 'transactions' }"
                    @click="setMetric('transactions')"
                >
                    Transaksi
                </button>

                <button
                    type="button"
                    class="dashboard-segment-btn"
                    :class="{ 'is-active': metric === 'revenue' }"
                    @click="setMetric('revenue')"
                >
                    Omzet (Rp)
                </button>
            </div>
        </div>
    </div>

    <form
        method="GET"
        action="{{ route('admin.dashboard') }}#sales-traffic-panel"
        class="dashboard-traffic-custom-form"
        x-show="showCustomRange"
        x-cloak
    >
        <input type="hidden" name="traffic_period" value="custom">

        <div class="dashboard-traffic-date-field">
            <label for="trafficStartDate">Dari Tanggal</label>
            <input
                id="trafficStartDate"
                type="date"
                name="traffic_start_date"
                class="form-control form-control-sm tnum"
                value="{{ $traffic['start_date'] }}"
                required
            >
        </div>

        <div class="dashboard-traffic-date-field">
            <label for="trafficEndDate">Sampai Tanggal</label>
            <input
                id="trafficEndDate"
                type="date"
                name="traffic_end_date"
                class="form-control form-control-sm tnum"
                value="{{ $traffic['end_date'] }}"
                required
            >
        </div>

        <button type="submit" class="btn btn-sm btn-primary">
            Terapkan Periode
        </button>
    </form>

    <div class="dashboard-traffic-body">
        {{-- Auto-detected Insights --}}
        <div class="dashboard-traffic-insights">
            <article class="dashboard-insight-card is-peak">
                <span>Jam Puncak</span>
                @if ($peakHour)
                    <strong class="tnum">{{ $peakHour['range_label'] }}</strong>
                    <small class="tnum">
                        {{ number_format($peakHour['transactions'], 0, ',', '.') }} transaksi
                        &middot;
                        Rp {{ number_format($peakHour['revenue'], 0, ',', '.') }}
                        @if ($peakRevenueHour && $peakRevenueHour['hour'] !== $peakHour['hour'])
                            <br>Omzet tertinggi: {{ $peakRevenueHour['range_label'] }}
                        @endif
                    </small>
                @else
                    <strong>Belum ada data</strong>
                    <small>Belum ada transaksi pada periode ini</small>
                @endif
            </article>

            <article class="dashboard-insight-card is-golden">
                <span>Jendela Ramai (3 Jam)</span>
                @if ($goldenWindow)
                    <strong class="tnum">{{ $goldenWindow['range_label'] }}</strong>
                    <small class="tnum">
                        {{ number_format($goldenWindow['share_transactions'], 1, ',', '.') }}% dari total transaksi
                        ({{ number_format($goldenWindow['transactions'], 0, ',', '.') }} struk)
                    </small>
                @else
                    <strong>Belum ada data</strong>
                    <small>Menunggu transaksi penjualan selesai</small>
                @endif
            </article>

            <article class="dashboard-insight-card is-quiet">
                <span>Jam Sepi Operasional</span>
                @if ($quietHour)
                    <strong class="tnum">{{ $quietHour['range_label'] }}</strong>
                    <small class="tnum">
                        {{ number_format($quietHour['transactions'], 0, ',', '.') }} transaksi
                        &middot;
                        Ideal untuk isi ulang display
                    </small>
                @else
                    <strong>Belum terdeteksi</strong>
                    <small>Perlu sebaran minimal 2 jam aktif</small>
                @endif
            </article>

            <article class="dashboard-insight-card is-weekday">
                @if (($traffic['day_count'] ?? 1) > 1)
                    <span>Hari Tersibuk</span>
                    @if ($busiestWeekday)
                        <strong>{{ $busiestWeekday['name'] }}</strong>
                        <small class="tnum">
                            Rata-rata {{ number_format($busiestWeekday['avg_transactions'], 1, ',', '.') }} transaksi/hari
                            &middot;
                            Rp {{ number_format($busiestWeekday['avg_revenue'], 0, ',', '.') }}
                        </small>
                    @else
                        <strong>Belum ada data</strong>
                        <small>Belum ada transaksi di periode ini</small>
                    @endif
                @else
                    <span>Rata-rata per Struk</span>
                    <strong class="tnum">
                        Rp {{ number_format($traffic['avg_basket'], 0, ',', '.') }}
                    </strong>
                    <small class="tnum">
                        Rata-rata nilai belanja hari ini
                    </small>
                @endif
            </article>
        </div>

        @if (($traffic['total_transactions'] ?? 0) > 0)
            {{-- SVG Hourly Bar Chart --}}
            <div class="dashboard-traffic-chart-wrap">
                <div class="dashboard-traffic-chart-scroll">
                    <svg
                        viewBox="0 0 960 246"
                        class="dashboard-traffic-svg"
                        role="img"
                        aria-label="Grafik penjualan per jam 00:00 sampai 23:00"
                    >
                        {{-- Horizontal Gridlines + Y-Axis Labels --}}
                        @foreach ([1.0, 0.75, 0.5, 0.25, 0.0] as $ratio)
                            @php
                                $yPos = $baselineY - ($plotHeight * $ratio);
                            @endphp
                            <line
                                x1="{{ $plotLeft }}"
                                y1="{{ $yPos }}"
                                x2="{{ $plotRight }}"
                                y2="{{ $yPos }}"
                                class="{{ $ratio === 0.0 ? 'traffic-axis-base' : 'traffic-gridline' }}"
                            />
                            <text
                                x="{{ $plotLeft - 8 }}"
                                y="{{ $yPos + 3.5 }}"
                                text-anchor="end"
                                class="traffic-yaxis-label"
                                x-text="formatAxisLabel({{ $ratio }})"
                            >
                                {{ $ratio === 0.0 ? '0' : number_format($maxTx * $ratio, $ratio * $maxTx == floor($ratio * $maxTx) ? 0 : 1, ',', '.') }}
                            </text>
                        @endforeach

                        {{-- Golden Window Backdrop Band (Hours in 3-Hour Rush) --}}
                        @foreach ($hourlyBuckets as $idx => $bucket)
                            @php
                                $slotX = $plotLeft + ($idx * $slotWidth);
                                $barX = $slotX + $barOffset;
                                $txCount = (int) ($bucket['transactions'] ?? 0);
                                $initialHeight = $txCount > 0 ? max(6, (int) round(($txCount / $maxTx) * $plotHeight)) : 3;
                                $initialY = $baselineY - $initialHeight;
                                $initialFill = match ($bucket['tier'] ?? 'empty') {
                                    'peak' => '#e65100',
                                    'busy' => '#ed6c02',
                                    'normal' => '#1976d2',
                                    'quiet' => '#90caf9',
                                    default => '#e2e8f0',
                                };
                            @endphp

                            @if (in_array($bucket['hour'], $goldenHours, true))
                                <rect
                                    x="{{ round($slotX + 1, 2) }}"
                                    y="14"
                                    width="{{ round($slotWidth - 2, 2) }}"
                                    height="{{ $baselineY - 14 }}"
                                    rx="4"
                                    class="traffic-golden-backdrop"
                                />
                            @endif

                            {{-- Visible Bar --}}
                            <rect
                                x="{{ round($barX, 2) }}"
                                y="{{ $initialY }}"
                                width="{{ $barWidth }}"
                                height="{{ $initialHeight }}"
                                rx="3"
                                fill="{{ $initialFill }}"
                                class="traffic-bar-rect"
                                :class="{ 'is-selected': selectedHour === {{ $idx }} }"
                                :y="barY(hourly[{{ $idx }}])"
                                :height="barHeight(hourly[{{ $idx }}])"
                                :fill="barFill(hourly[{{ $idx }}])"
                            />

                            {{-- Selection Halo Indicator --}}
                            <rect
                                x="{{ round($barX - 2, 2) }}"
                                y="14"
                                width="{{ $barWidth + 4 }}"
                                height="{{ $baselineY - 12 }}"
                                rx="4"
                                class="traffic-bar-selection-outline"
                                opacity="{{ $initialHour === $idx ? '1' : '0' }}"
                                :opacity="selectedHour === {{ $idx }} ? 1 : 0"
                            />

                            {{-- X-Axis Hour Tick Label --}}
                            <text
                                x="{{ round($slotX + ($slotWidth / 2), 2) }}"
                                y="232"
                                text-anchor="middle"
                                class="traffic-xaxis-label"
                                :class="{ 'is-selected': selectedHour === {{ $idx }} }"
                            >
                                {{ $bucket['short_label'] }}
                            </text>

                            {{-- Interactive Hit Zone for Mouse, Touch & Keyboard --}}
                            <rect
                                x="{{ round($slotX, 2) }}"
                                y="12"
                                width="{{ round($slotWidth, 2) }}"
                                height="226"
                                fill="transparent"
                                class="traffic-hit-zone"
                                role="button"
                                tabindex="0"
                                aria-label="Lihat detail jam {{ $bucket['range_label'] }}"
                                @mouseenter="selectHour({{ $idx }})"
                                @click="selectHour({{ $idx }})"
                                @focus="selectHour({{ $idx }})"
                                @keydown.enter.prevent="selectHour({{ $idx }})"
                            />
                        @endforeach
                    </svg>
                </div>

                {{-- Selected Hour Live Detail Readout --}}
                <div class="dashboard-traffic-readout" aria-live="polite">
                    <div class="dashboard-traffic-readout-hour">
                        <strong class="tnum" x-text="currentBucket().range_label">
                            {{ $initialBucket['range_label'] }}
                        </strong>
                        <span
                            class="dashboard-status"
                            :class="{
                                'is-danger': currentTier(currentBucket()) === 'peak',
                                'is-warning': currentTier(currentBucket()) === 'busy',
                                'is-info': currentTier(currentBucket()) === 'normal',
                                'is-muted': currentTier(currentBucket()) === 'quiet' || currentTier(currentBucket()) === 'empty'
                            }"
                            x-text="currentTierLabel(currentBucket())"
                        >
                            {{ $initialBucket['tier_label'] }}
                        </span>
                    </div>

                    <div class="dashboard-traffic-readout-metrics tnum">
                        <div>
                            <span>Transaksi</span>
                            <strong x-text="formatNumber(currentBucket().transactions) + ' struk (' + formatNumber(currentBucket().share_transactions, 1) + '%)'">
                                {{ number_format($initialBucket['transactions'], 0, ',', '.') }} struk ({{ number_format($initialBucket['share_transactions'], 1, ',', '.') }}%)
                            </strong>
                        </div>

                        <div>
                            <span>Omzet</span>
                            <strong x-text="formatCurrency(currentBucket().revenue) + ' (' + formatNumber(currentBucket().share_revenue, 1) + '%)'">
                                Rp {{ number_format($initialBucket['revenue'], 0, ',', '.') }} ({{ number_format($initialBucket['share_revenue'], 1, ',', '.') }}%)
                            </strong>
                        </div>

                        <div>
                            <span>Rata-rata Struk</span>
                            <strong x-text="formatCurrency(currentBucket().avg_basket)">
                                Rp {{ number_format($initialBucket['avg_basket'], 0, ',', '.') }}
                            </strong>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Legend & Day-of-Week Breakdown --}}
            <div class="dashboard-traffic-lower">
                <div class="dashboard-traffic-legend">
                    <span><i class="is-peak"></i> Puncak</span>
                    <span><i class="is-busy"></i> Ramai / Jendela Emas</span>
                    <span><i class="is-normal"></i> Normal</span>
                    <span><i class="is-quiet"></i> Sepi</span>
                </div>

                @if (($traffic['day_count'] ?? 1) > 1)
                    <div class="dashboard-weekday-strip">
                        <div class="dashboard-weekday-strip-title">
                            Pola Keramaian per Hari (Rata-rata Harian)
                        </div>

                        <div class="dashboard-weekday-bars">
                            @foreach ($weekdays as $dayIdx => $dayRow)
                                @php
                                    $maxWDayTx = max(1, (float) ($traffic['max_weekday_avg_transactions'] ?? 0));
                                    $initialWDayWidth = $dayRow['avg_transactions'] > 0
                                        ? max(6, (int) round(($dayRow['avg_transactions'] / $maxWDayTx) * 100))
                                        : 0;
                                @endphp
                                <div @class(['dashboard-weekday-item', 'is-busiest' => $dayRow['is_busiest']])>
                                    <span class="dashboard-weekday-name">{{ $dayRow['short_name'] }}</span>
                                    <div class="dashboard-weekday-track">
                                        <span
                                            style="width: {{ $initialWDayWidth }}%"
                                            :style="'width: ' + weekdayWidth(weekdays[{{ $dayIdx }}]) + '%'"
                                        ></span>
                                    </div>
                                    <strong
                                        class="tnum"
                                        x-text="metric === 'revenue' ? formatCurrency(weekdays[{{ $dayIdx }}].avg_revenue) : formatNumber(weekdays[{{ $dayIdx }}].avg_transactions, 1) + 'x'"
                                    >
                                        {{ number_format($dayRow['avg_transactions'], 1, ',', '.') }}x
                                    </strong>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @else
            <div class="dashboard-empty-state">
                <strong>Belum ada transaksi penjualan reguler pada periode ini</strong>
                <p class="mb-0 mt-1">
                    Pilih periode lain seperti 7 Hari atau 30 Hari untuk melihat pola jam ramai toko.
                </p>
            </div>
        @endif

        <p class="dashboard-traffic-footnote">
            Catatan: Data hanya menghitung transaksi penjualan selesai reguler. Penjualan susulan hasil rekonsiliasi shift dikecualikan agar deteksi jam ramai tetap akurat{{ ($traffic['excluded_catch_up_count'] ?? 0) > 0 ? ' ('.number_format($traffic['excluded_catch_up_count'], 0, ',', '.').' transaksi susulan tidak dihitung pada periode ini).' : '.' }}
        </p>
    </div>
</section>
