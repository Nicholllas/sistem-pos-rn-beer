<?php

namespace App\Services\Sales;

use App\Models\Sale;
use Carbon\Carbon;

class SalesTrafficAnalyticsService
{
    /**
     * Supported preset periods for dashboard traffic analytics.
     *
     * @return array<string, string>
     */
    public static function periodLabels(): array
    {
        return [
            'today' => 'Hari Ini',
            '7d' => '7 Hari Terakhir',
            '30d' => '30 Hari Terakhir',
            'custom' => 'Rentang Kustom',
        ];
    }

    /**
     * Analyze completed non-catch-up sales by hour and day of week.
     *
     * @return array<string, mixed>
     */
    public function analyze(
        string $period = '7d',
        ?string $startDateInput = null,
        ?string $endDateInput = null
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $resolved = $this->resolvePeriodRange($period, $startDateInput, $endDateInput, $timezone);

        /** @var Carbon $rangeStart */
        $rangeStart = $resolved['start'];
        /** @var Carbon $rangeEnd */
        $rangeEnd = $resolved['end'];
        $activePeriod = $resolved['period'];
        $dayCount = $rangeStart->copy()->startOfDay()->diffInDays($rangeEnd->copy()->startOfDay()) + 1;

        $sales = Sale::query()
            ->where('status', 'completed')
            ->whereNull('settled_shift_id')
            ->whereBetween('created_at', [
                $rangeStart->copy()->setTimezone($timezone),
                $rangeEnd->copy()->setTimezone($timezone),
            ])
            ->orderBy('created_at')
            ->get(['id', 'total', 'created_at']);

        $excludedCatchUpCount = Sale::query()
            ->where('status', 'completed')
            ->whereNotNull('settled_shift_id')
            ->whereBetween('created_at', [
                $rangeStart->copy()->setTimezone($timezone),
                $rangeEnd->copy()->setTimezone($timezone),
            ])
            ->count();

        $hourly = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $hourly[$hour] = [
                'hour' => $hour,
                'short_label' => sprintf('%02d', $hour),
                'label' => sprintf('%02d:00', $hour),
                'range_label' => sprintf('%02d:00 - %02d:00', $hour, ($hour + 1) % 24),
                'transactions' => 0,
                'revenue' => 0.0,
                'avg_basket' => 0.0,
                'share_transactions' => 0.0,
                'share_revenue' => 0.0,
                'tier' => 'empty',
                'tier_label' => 'Belum ada',
                'revenue_tier' => 'empty',
                'revenue_tier_label' => 'Belum ada',
            ];
        }

        $weekdayMeta = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        $weekdayOccurrences = $this->countWeekdayOccurrences($rangeStart, $rangeEnd);
        $weekdays = [];

        foreach ($weekdayMeta as $isoDay => $dayName) {
            $weekdays[$isoDay] = [
                'day' => $isoDay,
                'name' => $dayName,
                'short_name' => mb_substr($dayName, 0, 3),
                'occurrences' => $weekdayOccurrences[$isoDay] ?? 0,
                'transactions' => 0,
                'revenue' => 0.0,
                'avg_transactions' => 0.0,
                'avg_revenue' => 0.0,
                'is_busiest' => false,
            ];
        }

        $totalTransactions = 0;
        $totalRevenue = 0.0;

        foreach ($sales as $sale) {
            $localCreatedAt = $sale->created_at->copy()->setTimezone($timezone);
            $hour = (int) $localCreatedAt->hour;
            $isoDay = (int) $localCreatedAt->dayOfWeekIso;
            $amount = (float) $sale->total;

            $hourly[$hour]['transactions']++;
            $hourly[$hour]['revenue'] += $amount;

            if (isset($weekdays[$isoDay])) {
                $weekdays[$isoDay]['transactions']++;
                $weekdays[$isoDay]['revenue'] += $amount;
            }

            $totalTransactions++;
            $totalRevenue += $amount;
        }

        $maxTransactions = 0;
        $maxRevenue = 0.0;

        foreach ($hourly as $hour => $bucket) {
            if ($bucket['transactions'] > 0) {
                $hourly[$hour]['avg_basket'] = round($bucket['revenue'] / $bucket['transactions'], 0);
            }

            if ($totalTransactions > 0) {
                $hourly[$hour]['share_transactions'] = round(($bucket['transactions'] / $totalTransactions) * 100, 1);
            }

            if ($totalRevenue > 0) {
                $hourly[$hour]['share_revenue'] = round(($bucket['revenue'] / $totalRevenue) * 100, 1);
            }

            if ($bucket['transactions'] > $maxTransactions) {
                $maxTransactions = $bucket['transactions'];
            }

            if ($bucket['revenue'] > $maxRevenue) {
                $maxRevenue = $bucket['revenue'];
            }
        }

        $peakHour = $this->detectPeakHour($hourly, 'transactions');
        $peakRevenueHour = $this->detectPeakHour($hourly, 'revenue');
        $goldenWindow = $this->detectGoldenWindow($hourly, $totalTransactions, $totalRevenue);
        $quietHour = $this->detectQuietHour($hourly, $peakHour['hour'] ?? null);

        $goldenHoursSet = $goldenWindow['hours'] ?? [];

        foreach ($hourly as $hour => $bucket) {
            $hourly[$hour]['tier'] = $this->classifyTier(
                $bucket['transactions'],
                $maxTransactions,
                $peakHour !== null && $peakHour['hour'] === $hour,
                in_array($hour, $goldenHoursSet, true)
            );
            $hourly[$hour]['tier_label'] = $this->tierLabel($hourly[$hour]['tier']);

            $hourly[$hour]['revenue_tier'] = $this->classifyTier(
                $bucket['revenue'],
                $maxRevenue,
                $peakRevenueHour !== null && $peakRevenueHour['hour'] === $hour,
                false
            );
            $hourly[$hour]['revenue_tier_label'] = $this->tierLabel($hourly[$hour]['revenue_tier']);
        }

        $busiestWeekday = null;
        if ($dayCount > 1 && $totalTransactions > 0) {
            foreach ($weekdays as $isoDay => $row) {
                $occ = max(1, (int) $row['occurrences']);
                $weekdays[$isoDay]['avg_transactions'] = round($row['transactions'] / $occ, 1);
                $weekdays[$isoDay]['avg_revenue'] = round($row['revenue'] / $occ, 0);

                if (
                    $busiestWeekday === null
                    || $weekdays[$isoDay]['avg_transactions'] > $busiestWeekday['avg_transactions']
                    || (
                        $weekdays[$isoDay]['avg_transactions'] === $busiestWeekday['avg_transactions']
                        && $weekdays[$isoDay]['avg_revenue'] > $busiestWeekday['avg_revenue']
                    )
                ) {
                    $busiestWeekday = $weekdays[$isoDay];
                }
            }

            if ($busiestWeekday !== null) {
                $weekdays[$busiestWeekday['day']]['is_busiest'] = true;
            }
        }

        $maxWeekdayAvgTransactions = 0.0;
        $maxWeekdayAvgRevenue = 0.0;
        foreach ($weekdays as $row) {
            if ($row['avg_transactions'] > $maxWeekdayAvgTransactions) {
                $maxWeekdayAvgTransactions = (float) $row['avg_transactions'];
            }
            if ($row['avg_revenue'] > $maxWeekdayAvgRevenue) {
                $maxWeekdayAvgRevenue = (float) $row['avg_revenue'];
            }
        }

        return [
            'period' => $activePeriod,
            'period_label' => self::periodLabels()[$activePeriod] ?? '7 Hari Terakhir',
            'start_date' => $rangeStart->toDateString(),
            'end_date' => $rangeEnd->toDateString(),
            'date_range_label' => $this->formatDateRangeLabel($rangeStart, $rangeEnd),
            'day_count' => $dayCount,
            'total_transactions' => $totalTransactions,
            'total_revenue' => round($totalRevenue, 0),
            'avg_basket' => $totalTransactions > 0 ? round($totalRevenue / $totalTransactions, 0) : 0.0,
            'max_hourly_transactions' => $maxTransactions,
            'max_hourly_revenue' => round($maxRevenue, 0),
            'excluded_catch_up_count' => $excludedCatchUpCount,
            'hourly' => array_values($hourly),
            'peak_hour' => $peakHour,
            'peak_revenue_hour' => $peakRevenueHour,
            'golden_window' => $goldenWindow,
            'quiet_hour' => $quietHour,
            'weekdays' => array_values($weekdays),
            'busiest_weekday' => $busiestWeekday,
            'max_weekday_avg_transactions' => $maxWeekdayAvgTransactions,
            'max_weekday_avg_revenue' => round($maxWeekdayAvgRevenue, 0),
        ];
    }

    /**
     * Resolve validated period boundaries in the app timezone.
     *
     * @return array{period: string, start: Carbon, end: Carbon}
     */
    protected function resolvePeriodRange(
        string $period,
        ?string $startDateInput,
        ?string $endDateInput,
        string $timezone
    ): array {
        $today = Carbon::today($timezone);

        if ($period === 'today') {
            return [
                'period' => 'today',
                'start' => $today->copy()->startOfDay(),
                'end' => $today->copy()->endOfDay(),
            ];
        }

        if ($period === '30d') {
            return [
                'period' => '30d',
                'start' => $today->copy()->subDays(29)->startOfDay(),
                'end' => $today->copy()->endOfDay(),
            ];
        }

        if ($period === 'custom' && $startDateInput && $endDateInput) {
            $parsedStart = $this->parseDate($startDateInput, $timezone);
            $parsedEnd = $this->parseDate($endDateInput, $timezone);

            if ($parsedStart !== null && $parsedEnd !== null) {
                if ($parsedStart->gt($parsedEnd)) {
                    [$parsedStart, $parsedEnd] = [$parsedEnd, $parsedStart];
                }

                // Cap custom range at 90 days so per-hour scan remains fast.
                if ($parsedStart->diffInDays($parsedEnd) > 89) {
                    $parsedStart = $parsedEnd->copy()->subDays(89);
                }

                return [
                    'period' => 'custom',
                    'start' => $parsedStart->startOfDay(),
                    'end' => $parsedEnd->endOfDay(),
                ];
            }
        }

        return [
            'period' => '7d',
            'start' => $today->copy()->subDays(6)->startOfDay(),
            'end' => $today->copy()->endOfDay(),
        ];
    }

    protected function parseDate(string $value, string $timezone): ?Carbon
    {
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', trim($value), $timezone);

            return $parsed !== false ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Count how many times each ISO weekday (1..7) falls within the range.
     *
     * @return array<int, int>
     */
    protected function countWeekdayOccurrences(Carbon $start, Carbon $end): array
    {
        $counts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0];
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $isoDay = (int) $cursor->dayOfWeekIso;
            $counts[$isoDay]++;
            $cursor->addDay();
        }

        return $counts;
    }

    /**
     * Detect the single busiest hour by the chosen metric.
     *
     * @param  array<int, array<string, mixed>>  $hourly
     * @return array<string, mixed>|null
     */
    protected function detectPeakHour(array $hourly, string $metric): ?array
    {
        $best = null;

        foreach ($hourly as $bucket) {
            $value = (float) ($bucket[$metric] ?? 0);
            if ($value <= 0) {
                continue;
            }

            if ($best === null) {
                $best = $bucket;

                continue;
            }

            $bestValue = (float) ($best[$metric] ?? 0);
            if ($value > $bestValue) {
                $best = $bucket;

                continue;
            }

            if ($value === $bestValue) {
                $secondaryMetric = $metric === 'transactions' ? 'revenue' : 'transactions';
                if ((float) $bucket[$secondaryMetric] > (float) $best[$secondaryMetric]) {
                    $best = $bucket;
                }
            }
        }

        return $best;
    }

    /**
     * Detect the busiest consecutive 3-hour window (handles midnight rollover).
     *
     * @param  array<int, array<string, mixed>>  $hourly
     * @return array<string, mixed>|null
     */
    protected function detectGoldenWindow(array $hourly, int $totalTransactions, float $totalRevenue): ?array
    {
        if ($totalTransactions <= 0) {
            return null;
        }

        $best = null;

        for ($startHour = 0; $startHour < 24; $startHour++) {
            $h1 = $startHour;
            $h2 = ($startHour + 1) % 24;
            $h3 = ($startHour + 2) % 24;

            $tx = (int) $hourly[$h1]['transactions']
                + (int) $hourly[$h2]['transactions']
                + (int) $hourly[$h3]['transactions'];

            $rev = (float) $hourly[$h1]['revenue']
                + (float) $hourly[$h2]['revenue']
                + (float) $hourly[$h3]['revenue'];

            if ($tx <= 0) {
                continue;
            }

            if (
                $best === null
                || $tx > $best['transactions']
                || ($tx === $best['transactions'] && $rev > $best['revenue'])
            ) {
                $best = [
                    'start_hour' => $h1,
                    'end_hour' => ($startHour + 3) % 24,
                    'hours' => [$h1, $h2, $h3],
                    'range_label' => sprintf('%02d:00 - %02d:00', $h1, ($startHour + 3) % 24),
                    'transactions' => $tx,
                    'revenue' => round($rev, 0),
                    'share_transactions' => round(($tx / $totalTransactions) * 100, 1),
                    'share_revenue' => $totalRevenue > 0 ? round(($rev / $totalRevenue) * 100, 1) : 0.0,
                ];
            }
        }

        return $best;
    }

    /**
     * Detect the quietest operating hour within observed store activity span.
     *
     * @param  array<int, array<string, mixed>>  $hourly
     * @return array<string, mixed>|null
     */
    protected function detectQuietHour(array $hourly, ?int $peakHourNumber): ?array
    {
        $activeHours = [];
        foreach ($hourly as $hour => $bucket) {
            if ($bucket['transactions'] > 0) {
                $activeHours[] = $hour;
            }
        }

        if (count($activeHours) < 2) {
            return null;
        }

        $minActiveHour = min($activeHours);
        $maxActiveHour = max($activeHours);

        $quietestZeroInSpan = null;
        $quietestNonZero = null;

        for ($hour = $minActiveHour; $hour <= $maxActiveHour; $hour++) {
            if ($peakHourNumber !== null && $hour === $peakHourNumber) {
                continue;
            }

            $bucket = $hourly[$hour];

            if ($bucket['transactions'] === 0) {
                if ($quietestZeroInSpan === null) {
                    $quietestZeroInSpan = $bucket;
                }

                continue;
            }

            if (
                $quietestNonZero === null
                || $bucket['transactions'] < $quietestNonZero['transactions']
                || (
                    $bucket['transactions'] === $quietestNonZero['transactions']
                    && $bucket['revenue'] < $quietestNonZero['revenue']
                )
            ) {
                $quietestNonZero = $bucket;
            }
        }

        return $quietestZeroInSpan ?? $quietestNonZero;
    }

    protected function classifyTier(float|int $value, float|int $max, bool $isPeak, bool $inGoldenWindow): string
    {
        if ($value <= 0 || $max <= 0) {
            return 'empty';
        }

        if ($isPeak) {
            return 'peak';
        }

        $ratio = $value / $max;

        if ($ratio >= 0.7 || ($inGoldenWindow && $ratio >= 0.5)) {
            return 'busy';
        }

        if ($ratio <= 0.3) {
            return 'quiet';
        }

        return 'normal';
    }

    protected function tierLabel(string $tier): string
    {
        return match ($tier) {
            'peak' => 'Puncak',
            'busy' => 'Ramai',
            'normal' => 'Normal',
            'quiet' => 'Sepi',
            default => 'Belum ada',
        };
    }

    protected function formatDateRangeLabel(Carbon $start, Carbon $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->translatedFormat('d M Y');
        }

        return $start->translatedFormat('d M Y').' – '.$end->translatedFormat('d M Y');
    }
}
