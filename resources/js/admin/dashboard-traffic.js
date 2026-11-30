/**
 * Register the Alpine component for the dashboard hourly sales traffic SVG chart.
 */
export function registerSalesTrafficChart(Alpine) {
    Alpine.data('salesTrafficChart', (config) => ({
        metric: 'transactions',
        showCustomRange: config.period === 'custom',
        hourly: Array.isArray(config.hourly) ? config.hourly : [],
        weekdays: Array.isArray(config.weekdays) ? config.weekdays : [],
        goldenHours: Array.isArray(config.goldenHours) ? config.goldenHours : [],
        maxTransactions: Number(config.maxTransactions || 0),
        maxRevenue: Number(config.maxRevenue || 0),
        maxWeekdayTransactions: Number(config.maxWeekdayTransactions || 0),
        maxWeekdayRevenue: Number(config.maxWeekdayRevenue || 0),
        selectedHour: Number(config.initialHour ?? 19),

        setMetric(nextMetric) {
            this.metric = nextMetric === 'revenue' ? 'revenue' : 'transactions';
        },

        selectHour(hour) {
            const parsed = Number(hour);
            if (! Number.isNaN(parsed) && parsed >= 0 && parsed < 24) {
                this.selectedHour = parsed;
            }
        },

        currentBucket() {
            return this.hourly[this.selectedHour] || {
                hour: this.selectedHour,
                label: '00:00',
                range_label: '00:00 - 01:00',
                transactions: 0,
                revenue: 0,
                avg_basket: 0,
                share_transactions: 0,
                share_revenue: 0,
                tier: 'empty',
                tier_label: 'Belum ada',
                revenue_tier: 'empty',
                revenue_tier_label: 'Belum ada',
            };
        },

        currentTier(bucket) {
            return this.metric === 'revenue' ? bucket.revenue_tier : bucket.tier;
        },

        currentTierLabel(bucket) {
            return this.metric === 'revenue' ? bucket.revenue_tier_label : bucket.tier_label;
        },

        barValue(bucket) {
            return this.metric === 'revenue'
                ? Number(bucket.revenue || 0)
                : Number(bucket.transactions || 0);
        },

        maxMetricValue() {
            return this.metric === 'revenue' ? this.maxRevenue : this.maxTransactions;
        },

        barHeight(bucket) {
            const value = this.barValue(bucket);
            const max = this.maxMetricValue();
            if (value <= 0 || max <= 0) {
                return 3;
            }

            const plotHeight = 192;
            return Math.max(6, Math.round((value / max) * plotHeight));
        },

        barY(bucket) {
            const baselineY = 212;
            return baselineY - this.barHeight(bucket);
        },

        barFill(bucket) {
            const tier = this.currentTier(bucket);

            if (tier === 'peak') {
                return '#e65100';
            }

            if (tier === 'busy') {
                return '#ed6c02';
            }

            if (tier === 'normal') {
                return '#1976d2';
            }

            if (tier === 'quiet') {
                return '#90caf9';
            }

            return '#e2e8f0';
        },

        isGoldenHour(hour) {
            return this.goldenHours.includes(Number(hour));
        },

        weekdayWidth(dayRow) {
            const val = this.metric === 'revenue'
                ? Number(dayRow.avg_revenue || 0)
                : Number(dayRow.avg_transactions || 0);
            const max = this.metric === 'revenue'
                ? this.maxWeekdayRevenue
                : this.maxWeekdayTransactions;

            if (val <= 0 || max <= 0) {
                return 0;
            }

            return Math.max(6, Math.round((val / max) * 100));
        },

        formatAxisLabel(ratio) {
            const max = this.maxMetricValue();
            if (max <= 0) {
                return '0';
            }

            const val = max * ratio;
            if (this.metric === 'revenue') {
                if (val >= 1000000) {
                    const jt = val / 1000000;
                    return (Number.isInteger(jt) ? jt : jt.toFixed(1).replace('.', ',')) + ' jt';
                }

                if (val >= 1000) {
                    return Math.round(val / 1000) + ' rb';
                }

                return String(Math.round(val));
            }

            return Number.isInteger(val) ? String(val) : val.toFixed(1).replace('.', ',');
        },

        formatCurrency(amount) {
            return 'Rp ' + new Intl.NumberFormat('id-ID', {
                maximumFractionDigits: 0,
            }).format(Math.round(Number(amount || 0)));
        },

        formatNumber(value, decimals = 0) {
            return new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            }).format(Number(value || 0));
        },
    }));
}
