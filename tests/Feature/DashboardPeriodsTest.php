<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class DashboardPeriodsTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private int $n = 0;

    private function payment($merchant, PaymentAccount $account, string $status, float $amount, Carbon $at): void
    {
        $n = ++$this->n;
        $payment = $merchant->payments()->create([
            'payment_id' => 'pay_'.$n, 'transaction_id' => 'TXN'.$n, 'payment_account_id' => $account->id,
            'order_id' => 'ORD'.$n, 'amount' => $amount, 'currency' => 'PKR', 'fee_amount' => $amount / 100, 'net_amount' => $amount,
            'status' => $status, 'qr_payload' => 'x', 'idempotency_key' => 'k'.$n, 'request_hash' => hash('sha256', (string) $n),
            'expires_at' => $at->copy()->addMinutes(5),
        ]);
        $payment->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    }

    public function test_the_dashboard_shows_today_7_days_month_and_year(): void
    {
        // 20 March 2027, 15:00 in Pakistan.
        Carbon::setTestNow(Carbon::parse('2027-03-20 15:00', 'Asia/Karachi'));
        [$merchant] = $this->makeMerchant();
        $account = $this->makeAccount();
        $pk = fn (string $time) => Carbon::parse($time, 'Asia/Karachi')->utc();

        $this->payment($merchant, $account, 'paid', 1000, $pk('2027-03-20 10:00'));   // today
        $this->payment($merchant, $account, 'expired', 500, $pk('2027-03-20 01:00')); // today, not paid
        $this->payment($merchant, $account, 'paid', 2000, $pk('2027-03-15 12:00'));   // 7 days
        $this->payment($merchant, $account, 'paid', 3000, $pk('2027-03-02 12:00'));   // this month
        $this->payment($merchant, $account, 'paid', 4000, $pk('2027-01-10 12:00'));   // this year
        $this->payment($merchant, $account, 'paid', 9000, $pk('2026-12-31 23:00'));   // last year: not counted

        $response = $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Transactions by period')->assertSee('This month')->assertSee('This year');

        $periods = $response->viewData('periods');
        $this->assertSame([2, 1, 1000.0, 50.0], [$periods['today']['total'], $periods['today']['paid'], $periods['today']['volume'], $periods['today']['rate']]);
        $this->assertSame([3, 2, 3000.0], [$periods['week']['total'], $periods['week']['paid'], $periods['week']['volume']]);
        $this->assertSame([4, 3, 6000.0, 75.0], [$periods['month']['total'], $periods['month']['paid'], $periods['month']['volume'], $periods['month']['rate']]);
        $this->assertSame([5, 4, 10000.0, 100.0], [$periods['year']['total'], $periods['year']['paid'], $periods['year']['volume'], $periods['year']['fees']]);
        $this->assertSame('14 Mar – 20 Mar', $periods['week']['range']);

        Carbon::setTestNow();
    }

    public function test_staff_see_the_periods_of_their_own_data_only(): void
    {
        [$merchant] = $this->makeMerchant();
        $agent = User::factory()->staff('agent', [])->create(['is_active' => true]);
        $mine = $this->makeAccount();
        $mine->forceFill(['created_by' => $agent->id])->save();
        $other = $this->makeAccount('PK00DEMO0000000000000099', ['name' => 'Other']);

        $this->payment($merchant, $mine, 'paid', 700, now());
        $this->payment($merchant, $other, 'paid', 5000, now());

        $periods = $this->actingAs($agent)->get(route('admin.dashboard'))->assertOk()->viewData('periods');
        $this->assertSame(700.0, $periods['year']['volume']);
        $this->assertSame(1, $periods['today']['total']);
    }
}
