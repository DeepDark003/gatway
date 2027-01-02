<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class TransactionBulkActionsTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private int $n = 0;

    private $merchant;

    private PaymentAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        [$this->merchant] = $this->makeMerchant();
        $this->account = $this->makeAccount();
    }

    private function payment(string $status, float $amount = 1000, float $fee = 10, $merchant = null, ?PaymentAccount $account = null): Payment
    {
        $n = ++$this->n;

        return ($merchant ?? $this->merchant)->payments()->create([
            'payment_id' => 'pay_'.$n, 'transaction_id' => 'TXN'.$n, 'payment_account_id' => ($account ?? $this->account)->id,
            'order_id' => 'ORD'.$n, 'amount' => $amount, 'currency' => 'PKR', 'fee_amount' => $fee, 'net_amount' => $amount - $fee,
            'status' => $status, 'qr_payload' => 'x', 'idempotency_key' => 'k'.$n, 'request_hash' => hash('sha256', (string) $n),
            'expires_at' => now()->addMinutes(5), 'paid_at' => $status === 'paid' ? now() : null,
        ]);
    }

    private function bulk(array $data)
    {
        return $this->from(route('admin.transactions.index'))->post(route('admin.transactions.bulk'), $data);
    }

    public function test_the_list_offers_bulk_actions_only_to_staff_who_may_manage(): void
    {
        $this->payment('pending');

        $this->actingAs($this->makeAdmin())->get(route('admin.transactions.index'))->assertOk()
            ->assertSee('bulk-pick', false)->assertSee('Edit amount / fee');

        $viewer = User::factory()->staff('manager', ['transactions.view', 'data.all'])->create(['is_active' => true]);
        $this->actingAs($viewer)->get(route('admin.transactions.index'))->assertOk()->assertDontSee('bulk-pick', false);
        $this->actingAs($viewer)->post(route('admin.transactions.bulk'), ['action' => 'paid', 'ids' => [1]])->assertForbidden();
    }

    public function test_bulk_mark_paid_skips_the_already_paid(): void
    {
        $this->actingAs($this->makeAdmin());
        $pending = $this->payment('pending');
        $expired = $this->payment('expired');
        $paid = $this->payment('paid');

        $this->bulk(['action' => 'paid', 'ids' => [$pending->id, $expired->id, $paid->id], 'note' => 'bank statement'])
            ->assertRedirect(route('admin.transactions.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 marked as paid') && str_contains($m, '1 skipped') && str_contains($m, $paid->transaction_id));

        $this->assertSame('paid', $pending->fresh()->status->value);
        $this->assertSame('paid', $expired->fresh()->status->value);
        $this->assertStringStartsWith('admin:', $pending->fresh()->verified_by);
        $this->assertSame(2, \App\Models\AuditLog::query()->where('action', 'payment.marked_paid')->count());
    }

    public function test_bulk_reject_needs_a_reason_when_a_paid_one_is_ticked(): void
    {
        $this->actingAs($this->makeAdmin());
        $pending = $this->payment('pending');
        $paid = $this->payment('paid');
        $failed = $this->payment('failed');

        $this->bulk(['action' => 'reject', 'ids' => [$pending->id, $paid->id]])->assertSessionHasErrors('reason');
        $this->assertSame('pending', $pending->fresh()->status->value);

        $this->bulk(['action' => 'reject', 'ids' => [$pending->id, $paid->id, $failed->id], 'reason' => 'money never arrived'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 rejected') && str_contains($m, '1 skipped'));
        $this->assertSame('failed', $pending->fresh()->status->value);
        $this->assertSame('failed', $paid->fresh()->status->value);
        $this->assertNull($paid->fresh()->paid_at);

        // Without any paid one, no reason is needed.
        $other = $this->payment('pending');
        $this->bulk(['action' => 'reject', 'ids' => [$other->id]])->assertSessionHas('success');
        $this->assertSame('failed', $other->fresh()->status->value);
    }

    public function test_bulk_edit_sets_a_percent_fee_on_paid_ones_only(): void
    {
        $this->actingAs($this->makeAdmin());
        $a = $this->payment('paid', 1000, 0);
        $b = $this->payment('paid', 2500, 0);
        $pending = $this->payment('pending', 700, 0);

        $this->bulk(['action' => 'edit', 'ids' => [$a->id, $b->id, $pending->id], 'fee' => 2, 'fee_type' => 'percent'])
            ->assertSessionHasErrors('reason');

        $this->bulk(['action' => 'edit', 'ids' => [$a->id, $b->id, $pending->id], 'fee' => 2, 'fee_type' => 'percent', 'reason' => 'tax'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 updated') && str_contains($m, '1 skipped'));

        $this->assertSame(['1000.00', '20.00', '980.00'], [$a->fresh()->amount, $a->fresh()->fee_amount, $a->fresh()->net_amount]);
        $this->assertSame(['2500.00', '50.00', '2450.00'], [$b->fresh()->amount, $b->fresh()->fee_amount, $b->fresh()->net_amount]);
        $this->assertSame('0.00', $pending->fresh()->fee_amount);
        $this->assertSame(2, \App\Models\AuditLog::query()->where('action', 'payment.amount_adjusted')->count());
    }

    public function test_bulk_edit_sets_one_amount_and_a_fixed_fee(): void
    {
        $this->actingAs($this->makeAdmin());
        $a = $this->payment('paid', 1000, 10);
        $b = $this->payment('paid', 300, 5);

        $this->bulk(['action' => 'edit', 'ids' => [$a->id, $b->id], 'reason' => 'x'])->assertSessionHasErrors('amount');

        $this->bulk(['action' => 'edit', 'ids' => [$a->id, $b->id], 'amount' => 500, 'fee' => 15, 'fee_type' => 'pkr', 'reason' => 'corrected'])
            ->assertSessionHas('success');
        foreach ([$a, $b] as $p) {
            $this->assertSame(['500.00', '15.00', '485.00'], [$p->fresh()->amount, $p->fresh()->fee_amount, $p->fresh()->net_amount]);
        }

        // Same values again: nothing changes, and the message says so.
        $this->bulk(['action' => 'edit', 'ids' => [$a->id], 'amount' => 500, 'fee' => 15, 'reason' => 'again'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '0 updated') && str_contains($m, '1 already had these values'));

        // Only the amount: each keeps its own fee.
        $c = $this->payment('paid', 800, 8);
        $this->bulk(['action' => 'edit', 'ids' => [$c->id], 'amount' => 900, 'reason' => 'corrected']);
        $this->assertSame(['900.00', '8.00', '892.00'], [$c->fresh()->amount, $c->fresh()->fee_amount, $c->fresh()->net_amount]);
    }

    public function test_staff_can_only_bulk_change_their_own_transactions(): void
    {
        $agent = User::factory()->staff('agent', ['transactions.view', 'transactions.manage'])->create(['is_active' => true]);
        $this->account->forceFill(['created_by' => $agent->id])->save();
        $mine = $this->payment('pending');
        $other = $this->payment('pending', account: $this->makeAccount('PK00DEMO0000000000000077', ['name' => 'Other']));

        $this->actingAs($agent);
        $this->bulk(['action' => 'paid', 'ids' => [$mine->id, $other->id]])->assertSessionHas('success', fn ($m) => str_contains($m, '1 marked as paid'));
        $this->assertSame('paid', $mine->fresh()->status->value);
        $this->assertSame('pending', $other->fresh()->status->value);

        $this->bulk(['action' => 'paid', 'ids' => [$other->id]])->assertSessionHas('error');
    }

    public function test_bulk_needs_ticked_rows_and_has_a_cap(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->bulk(['action' => 'paid', 'ids' => []])->assertSessionHasErrors('ids');
        $this->bulk(['action' => 'paid', 'ids' => range(1, 201)])->assertSessionHasErrors('ids');
        $this->bulk(['action' => 'delete', 'ids' => [1]])->assertSessionHasErrors('action');
    }
}
