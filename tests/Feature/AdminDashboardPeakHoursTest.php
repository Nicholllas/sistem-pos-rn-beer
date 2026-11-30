<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminDashboardPeakHoursTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $supervisor;

    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->cashier = User::factory()->cashier()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function createSaleAt(Carbon $timestamp, array $overrides = []): Sale
    {
        $sale = Sale::create(array_merge([
            'invoice_number' => 'INV-TEST-'.uniqid(),
            'sold_by' => $this->admin->id,
            'cashier_shift_id' => null,
            'settled_shift_id' => null,
            'total' => 50000,
            'paid_amount' => 50000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'status' => 'completed',
        ], $overrides));

        $sale->forceFill([
            'created_at' => $timestamp->copy(),
            'updated_at' => $timestamp->copy(),
        ])->saveQuietly();

        return $sale;
    }

    public function test_admin_and_supervisor_see_peak_hours_analytics_with_7d_default_and_catch_up_excluded(): void
    {
        $now = Carbon::create(2030, 5, 18, 15, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $closedShift = CashierShift::create([
            'user_id' => $this->cashier->id,
            'closed_by' => $this->cashier->id,
            'opened_at' => $now->copy()->subDays(2)->setTime(10, 0),
            'closed_at' => $now->copy()->subDays(2)->setTime(22, 0),
            'starting_cash' => 100000,
            'expected_cash' => 100000,
            'actual_cash' => 150000,
            'cash_discrepancy' => 50000,
            'status' => 'closed',
        ]);

        // Peak hour: 20:00 (3 regular sales)
        $this->createSaleAt($now->copy()->subDays(1)->setTime(20, 10), ['total' => 100000]);
        $this->createSaleAt($now->copy()->subDays(2)->setTime(20, 25), ['total' => 150000]);
        $this->createSaleAt($now->copy()->subDays(3)->setTime(20, 45), ['total' => 120000]);

        // Supporting golden window hours: 19:00 and 21:00 (2 sales each => golden window 19:00 - 22:00)
        $this->createSaleAt($now->copy()->subDays(1)->setTime(19, 15), ['total' => 80000]);
        $this->createSaleAt($now->copy()->subDays(2)->setTime(19, 40), ['total' => 90000]);
        $this->createSaleAt($now->copy()->subDays(1)->setTime(21, 5), ['total' => 110000]);
        $this->createSaleAt($now->copy()->subDays(3)->setTime(21, 50), ['total' => 95000]);

        // Quiet operating hour: 11:00 (1 sale) + 1 void sale that must be ignored
        $this->createSaleAt($now->copy()->subDays(1)->setTime(11, 20), ['total' => 45000]);
        $this->createSaleAt($now->copy()->subDays(1)->setTime(11, 35), ['total' => 300000, 'status' => 'void']);

        // Catch-up reconciliation sale at 02:00 that must be excluded from peak-hour chart
        $this->createSaleAt($now->copy()->subDays(1)->setTime(2, 15), [
            'total' => 50000,
            'settled_shift_id' => $closedShift->id,
        ]);

        // Sale outside 7d window (10 days ago)
        $this->createSaleAt($now->copy()->subDays(10)->setTime(14, 0), ['total' => 250000]);

        $adminResponse = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $adminResponse->assertOk();
        $adminResponse->assertSee('Grafik Penjualan &amp; Deteksi Jam Ramai', false);
        $adminResponse->assertSee('7 Hari Terakhir');
        $adminResponse->assertSee('20:00 - 21:00');
        $adminResponse->assertSee('19:00 - 22:00');
        $adminResponse->assertSee('12:00 - 13:00');
        $adminResponse->assertSee('1 transaksi susulan tidak dihitung pada periode ini');
        $adminResponse->assertViewHas('salesTraffic', function (array $traffic): bool {
            return $traffic['period'] === '7d'
                && $traffic['total_transactions'] === 8
                && (int) $traffic['total_revenue'] === 790000
                && $traffic['excluded_catch_up_count'] === 1
                && ($traffic['peak_hour']['range_label'] ?? null) === '20:00 - 21:00'
                && ($traffic['golden_window']['range_label'] ?? null) === '19:00 - 22:00'
                && ($traffic['quiet_hour']['range_label'] ?? null) === '12:00 - 13:00';
        });

        $supervisorResponse = $this->actingAs($this->supervisor)->get(route('admin.dashboard'));
        $supervisorResponse->assertOk();
        $supervisorResponse->assertSee('Grafik Penjualan &amp; Deteksi Jam Ramai', false);
    }

    public function test_cashier_cannot_see_sales_traffic_analytics_panel(): void
    {
        $now = Carbon::create(2030, 5, 18, 15, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $this->createSaleAt($now->copy()->setTime(14, 0), ['total' => 125000]);

        $response = $this->actingAs($this->cashier)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertDontSee('Grafik Penjualan &amp; Deteksi Jam Ramai', false);
        $response->assertDontSee('id="sales-traffic-panel"', false);
        $response->assertViewHas('canViewTrafficAnalytics', false);
        $response->assertViewHas('salesTraffic', null);
    }

    public function test_period_filters_today_30d_and_custom_range_filter_traffic_correctly(): void
    {
        $now = Carbon::create(2030, 5, 18, 15, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // Today (2030-05-18)
        $this->createSaleAt($now->copy()->setTime(13, 15), ['total' => 100000]);
        // 5 days ago (2030-05-13)
        $this->createSaleAt($now->copy()->subDays(5)->setTime(20, 10), ['total' => 200000]);
        // 15 days ago (2030-05-03)
        $this->createSaleAt($now->copy()->subDays(15)->setTime(22, 30), ['total' => 300000]);

        $todayResponse = $this->actingAs($this->admin)->get(route('admin.dashboard', [
            'traffic_period' => 'today',
        ]));
        $todayResponse->assertOk();
        $todayResponse->assertViewHas('salesTraffic', function (array $traffic): bool {
            return $traffic['period'] === 'today'
                && $traffic['total_transactions'] === 1
                && (int) $traffic['total_revenue'] === 100000
                && ($traffic['peak_hour']['range_label'] ?? null) === '13:00 - 14:00';
        });

        $thirtyDayResponse = $this->actingAs($this->admin)->get(route('admin.dashboard', [
            'traffic_period' => '30d',
        ]));
        $thirtyDayResponse->assertOk();
        $thirtyDayResponse->assertViewHas('salesTraffic', function (array $traffic): bool {
            return $traffic['period'] === '30d'
                && $traffic['total_transactions'] === 3
                && (int) $traffic['total_revenue'] === 600000;
        });

        $customResponse = $this->actingAs($this->admin)->get(route('admin.dashboard', [
            'traffic_period' => 'custom',
            'traffic_start_date' => '2030-05-01',
            'traffic_end_date' => '2030-05-05',
        ]));
        $customResponse->assertOk();
        $customResponse->assertViewHas('salesTraffic', function (array $traffic): bool {
            return $traffic['period'] === 'custom'
                && $traffic['total_transactions'] === 1
                && (int) $traffic['total_revenue'] === 300000
                && ($traffic['peak_hour']['range_label'] ?? null) === '22:00 - 23:00';
        });
    }
}
