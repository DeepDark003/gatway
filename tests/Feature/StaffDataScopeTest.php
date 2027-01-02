<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class StaffDataScopeTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function staff(string $role, array $permissions, ?User $parent = null): User
    {
        return User::factory()->staff($role, $permissions)->create(['is_active' => true, 'parent_id' => $parent?->id, 'name' => ucfirst($role).' '.uniqid()]);
    }

    private function accountOf(?User $owner, string $name, array $extra = []): PaymentAccount
    {
        $account = $this->makeAccount('PK00DEMO'.str_pad((string) random_int(1, 999999999), 16, '0', STR_PAD_LEFT), ['name' => $name]);
        $account->forceFill(['created_by' => $owner?->id] + $extra)->save();

        return $account;
    }

    private function paymentOn(PaymentAccount $account, $merchant, string $order): Payment
    {
        return $merchant->payments()->create([
            'payment_id' => 'pay_'.$order, 'transaction_id' => 'TXN'.$order, 'payment_account_id' => $account->id,
            'order_id' => $order, 'amount' => 500, 'currency' => 'PKR', 'fee_amount' => 0, 'net_amount' => 500,
            'status' => 'pending', 'qr_payload' => 'x', 'idempotency_key' => 'k-'.$order, 'request_hash' => hash('sha256', $order),
            'expires_at' => now()->addMinutes(5),
        ]);
    }

    private function phoneOf(?User $owner, string $name): SmsDevice
    {
        $device = new SmsDevice(['name' => $name, 'is_active' => true]);
        $device->issueKey();
        $device->created_by = $owner?->id;
        $device->save();

        return $device;
    }

    public function test_staff_see_only_the_payment_accounts_they_added(): void
    {
        $ali = $this->staff('agent', ['accounts.view', 'accounts.create', 'accounts.manage']);
        $sara = $this->staff('agent', ['accounts.view']);
        $mine = $this->accountOf($ali, 'Ali easypaisa');
        $hers = $this->accountOf($sara, 'Sara JazzCash');
        $old = $this->accountOf(null, 'Company Meezan');

        $this->actingAs($ali)->get(route('admin.accounts.index'))->assertOk()
            ->assertSee('Ali easypaisa')->assertDontSee('Sara JazzCash')->assertDontSee('Company Meezan');
        $this->actingAs($ali)->get(route('admin.accounts.show', $mine))->assertOk();
        $this->actingAs($ali)->get(route('admin.accounts.show', $hers))->assertNotFound();
        $this->actingAs($ali)->get(route('admin.accounts.edit', $old))->assertNotFound();
        $this->actingAs($ali)->post(route('admin.accounts.toggle', $hers))->assertNotFound();
        $this->assertTrue($hers->fresh()->is_active);
    }

    public function test_the_see_everyone_permission_shows_all_data(): void
    {
        $boss = $this->staff('manager', ['accounts.view', 'data.all']);
        $this->accountOf($this->staff('agent', []), 'Sara JazzCash');
        $this->accountOf(null, 'Company Meezan');

        $this->actingAs($boss)->get(route('admin.accounts.index'))->assertOk()
            ->assertSee('Sara JazzCash')->assertSee('Company Meezan');
    }

    public function test_a_manager_sees_their_teams_data(): void
    {
        $manager = $this->staff('manager', ['accounts.view']);
        $agent = $this->staff('agent', ['accounts.view'], parent: $manager);
        $this->accountOf($agent, 'Team easypaisa');
        $this->accountOf($this->staff('agent', []), 'Outsider JazzCash');

        $this->actingAs($manager)->get(route('admin.accounts.index'))->assertOk()
            ->assertSee('Team easypaisa')->assertDontSee('Outsider JazzCash');
        // ... but the agent does not see the manager's.
        $this->accountOf($manager, 'Manager Meezan');
        $this->actingAs($agent)->get(route('admin.accounts.index'))->assertOk()->assertDontSee('Manager Meezan');
    }

    public function test_approvers_also_see_accounts_waiting_for_approval(): void
    {
        $approver = $this->staff('manager', ['accounts.view', 'accounts.approve']);
        $waiting = $this->accountOf($this->staff('agent', []), 'Waiting easypaisa', ['approval_status' => 'pending']);
        $this->accountOf($this->staff('agent', []), 'Approved JazzCash');

        $this->actingAs($approver)->get(route('admin.accounts.index'))->assertOk()
            ->assertSee('Waiting easypaisa')->assertDontSee('Approved JazzCash');
        $this->actingAs($approver)->post(route('admin.accounts.approve', $waiting))->assertRedirect();
        $this->assertSame('approved', $waiting->fresh()->approval_status);
    }

    public function test_transactions_on_their_accounts_or_of_their_merchants_only(): void
    {
        $ali = $this->staff('agent', ['transactions.view', 'merchants.view']);
        [$aliShop] = $this->makeMerchant(['name' => 'Ali Shop', 'agent_id' => $ali->id]);
        [$otherShop] = $this->makeMerchant(['name' => 'Other Shop']);
        $aliAccount = $this->accountOf($ali, 'Ali easypaisa');
        $otherAccount = $this->accountOf(null, 'Company Meezan');

        $onMyAccount = $this->paymentOn($aliAccount, $otherShop, 'ORD-MYACC');
        $ofMyMerchant = $this->paymentOn($otherAccount, $aliShop, 'ORD-MYSHOP');
        $notMine = $this->paymentOn($otherAccount, $otherShop, 'ORD-NOTMINE');

        $this->actingAs($ali)->get(route('admin.transactions.index'))->assertOk()
            ->assertSee('ORD-MYACC')->assertSee('ORD-MYSHOP')->assertDontSee('ORD-NOTMINE');
        $this->actingAs($ali)->get(route('admin.transactions.show', $onMyAccount))->assertOk();
        $this->actingAs($ali)->get(route('admin.transactions.show', $ofMyMerchant))->assertOk();
        $this->actingAs($ali)->get(route('admin.transactions.show', $notMine))->assertNotFound();

        $this->actingAs($ali)->get(route('admin.merchants.index'))->assertOk()
            ->assertSee('Ali Shop')->assertDontSee('Other Shop');
        $this->actingAs($ali)->get(route('admin.merchants.show', $otherShop))->assertNotFound();
    }

    public function test_a_merchant_created_by_scoped_staff_is_theirs(): void
    {
        $ali = $this->staff('manager', ['merchants.view', 'merchants.manage']);

        $this->actingAs($ali)->post(route('admin.merchants.store'), [
            'name' => 'Fresh Shop', 'is_active' => '1', 'payin_ip_allowlist' => '127.0.0.1', 'payout_ip_allowlist' => '127.0.0.1',
        ])->assertRedirect();

        $shop = \App\Models\Merchant::query()->where('name', 'Fresh Shop')->firstOrFail();
        $this->assertSame($ali->id, $shop->agent_id);
        $this->actingAs($ali)->get(route('admin.merchants.show', $shop))->assertOk();
    }

    public function test_payouts_of_their_merchants_only(): void
    {
        $ali = $this->staff('agent', ['payouts.view']);
        [$aliShop] = $this->makeMerchant(['name' => 'Ali Shop', 'agent_id' => $ali->id]);
        [$otherShop] = $this->makeMerchant(['name' => 'Other Shop']);
        $this->fundMerchant($aliShop, 5000);
        $this->fundMerchant($otherShop, 5000);
        $service = app(\App\Payments\PayoutService::class);
        $mine = $service->request($aliShop, ['method' => 'easypaisa', 'account_number' => '03001111111', 'amount' => 1000]);
        $theirs = $service->request($otherShop, ['method' => 'easypaisa', 'account_number' => '03002222222', 'amount' => 1000]);

        $this->actingAs($ali)->get(route('admin.payouts.index'))->assertOk()
            ->assertSee($mine->payout_ref)->assertDontSee($theirs->payout_ref);
    }

    public function test_sms_phones_and_messages_are_their_own(): void
    {
        $ali = $this->staff('agent', ['sms.view', 'sms.manage', 'accounts.view', 'accounts.manage']);
        $mine = $this->phoneOf($ali, 'Ali phone');
        $other = $this->phoneOf(null, 'Office phone');
        foreach ([[$mine, 'MY-SMS-1'], [$other, 'OTHER-SMS-1']] as [$device, $body]) {
            SmsMessage::query()->create([
                'sms_device_id' => $device->id, 'message_uuid' => uniqid(), 'sender' => '8558', 'body' => $body, 'received_at' => now(),
            ]);
        }

        $this->actingAs($ali)->get(route('admin.sms.index'))->assertOk()->assertSee('MY-SMS-1')->assertDontSee('OTHER-SMS-1');
        $this->actingAs($ali)->get(route('admin.sms.devices'))->assertOk()->assertSee('Ali phone')->assertDontSee('Office phone');
        $this->actingAs($ali)->post(route('admin.sms.devices.toggle', $other))->assertNotFound();

        // A phone they add is theirs.
        $this->actingAs($ali)->post(route('admin.sms.devices.store'), ['name' => 'Second phone'])->assertRedirect();
        $this->assertSame($ali->id, SmsDevice::query()->where('name', 'Second phone')->value('created_by'));

        // Their account can only be linked to their own phone.
        $account = $this->accountOf($ali, 'Ali easypaisa');
        $this->actingAs($ali)->put(route('admin.accounts.update', $account), [
            'name' => 'Ali easypaisa', 'priority' => 100, 'sms_device_id' => $other->id,
        ])->assertSessionHasErrors('sms_device_id');
        $this->actingAs($ali)->put(route('admin.accounts.update', $account), [
            'name' => 'Ali easypaisa', 'priority' => 100, 'sms_device_id' => $mine->id,
        ])->assertSessionHasNoErrors();
    }

    public function test_the_dashboard_counts_only_their_data(): void
    {
        $ali = $this->staff('agent', []);
        $this->accountOf($ali, 'Ali easypaisa');
        $this->accountOf(null, 'Company one');
        $this->accountOf(null, 'Company two');

        $this->actingAs($ali)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total_accounts'] === 1);
        $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total_accounts'] === 3);
    }

    public function test_admin_roles_keep_seeing_everything_and_others_do_not(): void
    {
        $this->assertContains('data.all', StaffRole::systemFor('admin')->permissionList());
        $this->assertNotContains('data.all', StaffRole::systemFor('manager')->permissionList());
        $this->assertNotContains('data.all', StaffRole::systemFor('agent')->permissionList());
    }
}
