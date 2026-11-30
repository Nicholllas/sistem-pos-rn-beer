<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardDutyShiftStatusTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $cashier;

    protected User $otherCashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->cashier = User::factory()->cashier()->create(['name' => 'Rina Kasir']);
        $this->otherCashier = User::factory()->cashier()->create(['name' => 'Budi Kasir']);

        // Isolate test cases inside DB transaction from any leftover open shifts
        CashierShift::open()->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_shows_no_shift_opened_today_when_empty(): void
    {
        $now = Carbon::create(2031, 4, 10, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Belum Ada Shift Aktif');
        $response->assertSee('Belum ada kasir yang membuka shift hari ini.');
    }

    public function test_dashboard_shows_closed_shift_count_when_all_today_shifts_have_closed(): void
    {
        $now = Carbon::create(2031, 4, 10, 18, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => $now->copy()->setTime(8, 0),
            'closed_at' => $now->copy()->setTime(13, 0),
            'starting_cash' => 100000,
            'status' => 'closed',
        ]);

        CashierShift::create([
            'user_id' => $this->otherCashier->id,
            'opened_at' => $now->copy()->setTime(13, 15),
            'closed_at' => $now->copy()->setTime(17, 45),
            'starting_cash' => 100000,
            'status' => 'closed',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Belum Ada Shift Aktif');
        $response->assertSee('Tidak ada kasir bertugas saat ini (sudah ada 2 shift hari ini).');
    }

    public function test_dashboard_displays_on_duty_cashier_time_daily_sequence_and_hides_cash_totals(): void
    {
        $now = Carbon::create(2031, 4, 10, 16, 45, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // Shift 1 (closed)
        CashierShift::create([
            'user_id' => $this->otherCashier->id,
            'opened_at' => $now->copy()->setTime(8, 0),
            'closed_at' => $now->copy()->setTime(14, 0),
            'starting_cash' => 100000,
            'status' => 'closed',
        ]);

        // Shift 2 (currently open)
        $openShift = CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => $now->copy()->setTime(14, 30),
            'starting_cash' => 987654,
            'status' => 'open',
        ]);

        $adminResponse = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Sedang Bertugas');
        $adminResponse->assertSee('Rina Kasir');
        $adminResponse->assertSee("Shift ke-2 · #{$openShift->id}");
        $adminResponse->assertSee('Sejak 14:30');
        $adminResponse->assertSee('2 jam 15 mnt');
        $adminResponse->assertSee('Pantau Shift');
        $adminResponse->assertDontSee('987.654');

        $cashierResponse = $this->actingAs($this->cashier)->get(route('admin.dashboard'));
        $cashierResponse->assertOk();
        $cashierResponse->assertSee('Rina Kasir');
        $cashierResponse->assertDontSee('Pantau Shift');
        $cashierResponse->assertDontSee('987.654');
    }

    public function test_dashboard_warns_when_multiple_shifts_are_open_or_cross_day(): void
    {
        $now = Carbon::create(2031, 4, 10, 11, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $yesterdayShift = CashierShift::create([
            'user_id' => $this->otherCashier->id,
            'opened_at' => $now->copy()->subDay()->setTime(22, 0),
            'starting_cash' => 150000,
            'status' => 'open',
        ]);

        $todayShift = CashierShift::create([
            'user_id' => $this->cashier->id,
            'opened_at' => $now->copy()->setTime(9, 0),
            'starting_cash' => 150000,
            'status' => 'open',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Perhatian: 2 Shift Aktif Bersamaan');
        $response->assertSee('has-multiple-warning');
        $response->assertSee("Shift Lintas Hari · #{$yesterdayShift->id}");
        $response->assertSee("Shift ke-1 · #{$todayShift->id}");
    }
}
