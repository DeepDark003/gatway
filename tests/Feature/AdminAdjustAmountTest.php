<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class AdminAdjustAmountTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        [$this->merchant] = $this->makeMerchant(['callback_url' => 'https://shop.example.com/cb']);
    }

    private function payment(string $status): Payment
    {
        $id = uniqid();

        return $this->merchant->payments()->create([
            'payment_id' => 'pay_'.$id, 'transaction_id' => 'TXN'.$id, 'order_id' => 'ORD-'.$id,
            'amount' => 1000, 'currency' => 'PKR', 'fee_amount' => 20, 'net_amount' => 980, 'status' => $status,
            'idempotency_key' => 'k'.$id, 'request_hash' => hash('sha256', $id), 'expires_at' => now()->addMinutes(5),
            'paid_at' => $status === 'paid' ? now() : null, 'verified_by' => $status === 'paid' ? 'sms' : null,
        ]);
    }

    public function test_an_admin_can_change_the_fee_of_a_paid_payment(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $payment = $this->payment('paid');
        $this->assertSame(980.0, $this->merchant->availableBalance());

        $this->post(route('admin.transactions.amount', $payment), ['amount' => '1000', 'fee' => '70', 'reason' => '5% tax not deducted'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '980.00 → 930.00') && str_contains($m, '−') && str_contains($m, '50.00'));

        $payment->refresh();
        $this->assertSame('1000.00', (string) $payment->amount);
        $this->assertSame('70.00', (string) $payment->fee_amount);
        $this->assertSame('930.00', (string) $payment->net_amount);
        $this->assertSame(930.0, $this->merchant->availableBalance());

        $event = $payment->events()->where('event', 'amount_adjusted')->first();
        $this->assertSame("admin:{$admin->id}", $event->actor);
        $this->assertSame('980.00', $event->data['old_net']);
        $this->assertSame('5% tax not deducted', $event->data['reason']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.amount_adjusted', 'auditable_id' => $payment->id]);
        Http::assertNothingSent();
    }

    public function test_an_admin_can_change_the_amount_too(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('paid');

        $this->post(route('admin.transactions.amount', $payment), ['amount' => '1200.50', 'fee' => '20', 'reason' => 'Customer paid more'])
            ->assertSessionHas('success');

        $this->assertSame('1180.50', (string) $payment->fresh()->net_amount);
        $this->assertSame(1180.5, $this->merchant->availableBalance());
    }

    public function test_only_paid_payments_can_be_changed(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('pending');

        $this->post(route('admin.transactions.amount', $payment), ['amount' => '500', 'fee' => '0', 'reason' => 'x'])
            ->assertSessionHas('error');

        $this->assertSame('1000.00', (string) $payment->fresh()->amount);
    }

    public function test_a_reason_is_required_and_the_fee_cannot_pass_the_amount(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('paid');

        $this->post(route('admin.transactions.amount', $payment), ['amount' => '100', 'fee' => '150', 'reason' => ''])
            ->assertSessionHasErrors(['fee', 'reason']);

        $this->assertSame('980.00', (string) $payment->fresh()->net_amount);
    }

    public function test_the_form_shows_only_for_paid_payments(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.transactions.show', $this->payment('paid')))->assertOk()->assertSee('Change amount (after approval)');
        $this->get(route('admin.transactions.show', $this->payment('pending')))->assertOk()->assertDontSee('Change amount (after approval)');
    }

    public function test_the_merchant_sees_the_change_in_the_payment_timeline(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('paid');
        $this->post(route('admin.transactions.amount', $payment), ['amount' => '1000', 'fee' => '70', 'reason' => 'Tax added']);

        $this->merchant->forceFill(['username' => 'demostore', 'portal_enabled' => true, 'password' => 'portal-pass-123'])->save();
        $this->post(route('merchant.login.attempt'), ['username' => 'demostore', 'password' => 'portal-pass-123']);

        $this->get(route('merchant.payments.show', $payment->payment_id))
            ->assertOk()
            ->assertSee('Amount changed by the gateway admin')
            ->assertSee('Tax added');
    }
}
