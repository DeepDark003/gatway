<?php

namespace Tests\Feature;

use App\Models\PaymentAccount;
use App\Models\StaffRole;
use App\Models\User;
use App\Payments\AccountRouter;
use App\Payments\Raast\Iban;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class RolesAndLimitsTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function role(array $permissions, array $limits = [], array $extra = []): StaffRole
    {
        return StaffRole::query()->create($extra + [
            'name' => 'Role '.uniqid(),
            'level' => 'agent',
            'permissions' => $permissions,
            'limits' => $limits,
        ]);
    }

    /** Staff member who follows a role (no custom permissions of their own). */
    private function onRole(StaffRole $role, array $limits = []): User
    {
        return User::factory()->create([
            'role' => $role->level,
            'staff_role_id' => $role->id,
            'permissions' => null,
            'limits' => $limits ?: null,
            'is_active' => true,
        ]);
    }

    /** Adds an account by IBAN as the signed-in user. */
    private function addAccount(string $channel, string $bban, array $extra = [])
    {
        return $this->post(route('admin.accounts.store'), $extra + [
            'name' => $channel.' '.$bban,
            'channel' => $channel,
            'method' => 'iban',
            'iban' => Iban::make($bban),
            'activate' => 1,
        ]);
    }

    public function test_the_three_built_in_roles_exist_with_their_default_permissions(): void
    {
        foreach (['admin', 'manager', 'agent'] as $level) {
            $role = StaffRole::systemFor($level);
            $this->assertNotNull($role, $level);
            $this->assertTrue($role->is_system);
            $this->assertEqualsCanonicalizing(Permissions::defaultsFor($level), $role->permissionList());
        }
    }

    public function test_a_super_admin_builds_a_role_and_staff_on_it_get_exactly_that(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.roles.index'))->assertOk()->assertSee('Roles & limits');
        $this->get(route('admin.roles.create'))->assertOk()->assertSee('accounts_max', false);

        $this->post(route('admin.roles.store'), [
            'name' => 'Junior agent',
            'level' => 'agent',
            'contact_telegram' => 'zpay_boss',
            'permissions' => ['accounts.view', 'accounts.create'],
            'limits' => ['accounts_max' => 2, 'accounts_per_bank' => 1, 'balance_adjust_max' => ''],
        ])->assertRedirect(route('admin.roles.index'));

        $role = StaffRole::query()->where('name', 'Junior agent')->sole();
        $this->assertSame('@zpay_boss', $role->contact_telegram);
        $this->assertSame(['accounts_max' => 2, 'accounts_per_bank' => 1], $role->limits);

        $agent = $this->onRole($role);
        $this->assertTrue($agent->hasPermission('accounts.create'));
        $this->assertFalse($agent->hasPermission('accounts.manage'));
        $this->assertSame(2, $agent->limit('accounts_max'));
        $this->assertSame('Junior agent', $agent->roleLabel());

        $this->actingAs($agent);
        $this->get(route('admin.accounts.index'))->assertOk();
        $this->get(route('admin.accounts.create'))->assertOk();
        $this->get(route('admin.transactions.index'))->assertForbidden();
        $this->get(route('admin.merchants.index'))->assertForbidden();
    }

    public function test_changing_a_role_changes_everyone_on_it_at_once(): void
    {
        $role = $this->role(['accounts.view']);
        $agent = $this->onRole($role);

        $this->actingAs($agent)->get(route('admin.transactions.index'))->assertForbidden();

        $this->actingAs($this->makeAdmin())->put(route('admin.roles.update', $role), [
            'name' => $role->name, 'level' => 'agent', 'permissions' => ['accounts.view', 'transactions.view'],
        ])->assertRedirect();

        $this->actingAs($agent->fresh())->get(route('admin.transactions.index'))->assertOk();
    }

    public function test_custom_permissions_on_one_person_override_the_role(): void
    {
        $role = $this->role(['accounts.view', 'transactions.view']);
        $agent = $this->onRole($role);
        $agent->forceFill(['permissions' => ['accounts.view']])->save();

        $this->assertFalse($agent->fresh()->followsRole());
        $this->actingAs($agent->fresh())->get(route('admin.transactions.index'))->assertForbidden();
    }

    public function test_the_staff_form_saves_follow_role_or_custom_and_personal_limits(): void
    {
        $role = $this->role(['accounts.view'], ['accounts_max' => 5]);
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.admins.store'), [
            'name' => 'Role follower', 'email' => 'f@example.com',
            'password' => 'agentpass123', 'password_confirmation' => 'agentpass123',
            'role' => 'r'.$role->id, 'permissions_mode' => 'role',
            'limits' => ['accounts_max' => 1],
        ])->assertRedirect(route('admin.admins.index'));

        $user = User::query()->where('email', 'f@example.com')->sole();
        $this->assertNull($user->permissions);
        $this->assertSame($role->id, $user->staff_role_id);
        $this->assertSame(1, $user->limit('accounts_max'));   // personal limit beats the role's 5
        $this->assertTrue($user->hasPermission('accounts.view'));

        $this->post(route('admin.admins.store'), [
            'name' => 'Custom', 'email' => 'c@example.com',
            'password' => 'agentpass123', 'password_confirmation' => 'agentpass123',
            'role' => 'r'.$role->id, 'permissions_mode' => 'custom', 'permissions' => ['sms.view'],
        ])->assertRedirect();

        $custom = User::query()->where('email', 'c@example.com')->sole();
        $this->assertSame(['sms.view'], $custom->permissions);
        $this->assertFalse($custom->hasPermission('accounts.view'));
        $this->assertSame(5, $custom->limit('accounts_max'));  // role limit when none of their own
    }

    public function test_only_the_super_admin_manages_roles(): void
    {
        $admin = User::factory()->staff('admin', Permissions::all())->create(['is_active' => true]);
        $role = $this->role(['accounts.view']);

        $this->actingAs($admin);
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->post(route('admin.roles.store'), ['name' => 'x', 'level' => 'admin', 'permissions' => Permissions::all()])->assertForbidden();
        $this->put(route('admin.roles.update', $role), ['name' => 'x', 'level' => 'admin'])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $role))->assertForbidden();
    }

    public function test_built_in_roles_and_roles_in_use_cannot_be_deleted_and_bad_input_is_refused(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->delete(route('admin.roles.destroy', StaffRole::systemFor('agent')))->assertSessionHas('error');
        $used = $this->role(['accounts.view']);
        $this->onRole($used);
        $this->delete(route('admin.roles.destroy', $used))->assertSessionHas('error');
        $this->assertDatabaseHas('staff_roles', ['id' => $used->id]);

        $free = $this->role([]);
        $this->delete(route('admin.roles.destroy', $free))->assertRedirect();
        $this->assertDatabaseMissing('staff_roles', ['id' => $free->id]);

        $this->post(route('admin.roles.store'), ['name' => 'Bad', 'level' => 'agent', 'permissions' => ['make.me.god']])
            ->assertSessionHasErrors('permissions.0');
        $this->post(route('admin.roles.store'), ['name' => 'Bad', 'level' => 'super_admin'])->assertSessionHasErrors('level');
        $this->post(route('admin.roles.store'), ['name' => 'Bad', 'level' => 'agent', 'contact_telegram' => 'not a user!'])
            ->assertSessionHasErrors('contact_telegram');
    }

    public function test_one_account_per_bank_then_the_same_bank_waits_for_admin_approval(): void
    {
        $role = $this->role(['accounts.view', 'accounts.create', 'accounts.manage'], ['accounts_per_bank' => 1], ['contact_telegram' => '@zpay_boss']);
        $agent = $this->onRole($role);
        $this->actingAs($agent);

        $this->get(route('admin.accounts.create'))->assertOk()->assertSee('Your account limits')->assertSee('@zpay_boss');

        $this->addAccount('easypaisa', 'TMFB0000000001111111')->assertSessionHas('success');
        $first = PaymentAccount::query()->latest('id')->first();
        $this->assertSame('approved', $first->approval_status);
        $this->assertTrue($first->is_active);
        $this->assertSame($agent->id, $first->created_by);

        // Same bank again (any spelling): saved, but waits for an admin.
        $this->addAccount('EasyPaisa ', 'TMFB0000000002222222')
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'needs admin approval') && str_contains($m, '@zpay_boss'));
        $second = PaymentAccount::query()->latest('id')->first();
        $this->assertSame('pending', $second->approval_status);
        $this->assertFalse($second->is_active);
        $this->assertFalse(AccountRouter::poolFor(null)->usable()->whereKey($second->id)->exists());

        // A different bank is fine.
        $this->addAccount('JazzCash', 'JCMA0000000003333333')->assertSessionHas('success');
        $this->assertSame('approved', PaymentAccount::query()->latest('id')->first()->approval_status);

        // It cannot switch itself on while waiting.
        $this->post(route('admin.accounts.toggle', $second))->assertSessionHas('error');
        $this->assertFalse($second->fresh()->is_active);

        // Nor can an approved account be moved onto a bank already used.
        $jazz = PaymentAccount::query()->latest('id')->first();
        $this->put(route('admin.accounts.update', $jazz), ['name' => $jazz->name, 'channel' => 'easypaisa', 'priority' => 100])
            ->assertSessionHasErrors('channel');
        $this->assertSame('JazzCash', $jazz->fresh()->channel);

        // And it cannot approve itself.
        $this->post(route('admin.accounts.approve', $second))->assertForbidden();
    }

    public function test_the_account_count_limit_and_the_required_bank(): void
    {
        $agent = $this->onRole($this->role(['accounts.view', 'accounts.create'], ['accounts_max' => 1]));
        $this->actingAs($agent);

        // Limited staff must say which bank / wallet it is.
        $this->post(route('admin.accounts.store'), ['name' => 'No bank', 'method' => 'iban', 'iban' => Iban::make('TMFB0000000001111111')])
            ->assertSessionHasErrors('channel');

        $this->addAccount('easypaisa', 'TMFB0000000001111111')->assertSessionHas('success');
        $this->addAccount('Meezan', 'MEZN0000000004444444')->assertSessionHas('warning');
        $this->assertSame('pending', PaymentAccount::query()->latest('id')->first()->approval_status);
    }

    public function test_an_approver_approves_or_rejects_and_is_never_limited_itself(): void
    {
        $agent = $this->onRole($this->role(['accounts.view', 'accounts.create'], ['accounts_per_bank' => 1]));
        $this->actingAs($agent);
        $this->addAccount('easypaisa', 'TMFB0000000001111111');
        $this->addAccount('easypaisa', 'TMFB0000000002222222');
        $this->addAccount('easypaisa', 'TMFB0000000005555555');
        [$first, $second, $third] = PaymentAccount::query()->orderBy('id')->get()->all();

        $approver = $this->onRole($this->role(['accounts.view', 'accounts.create', 'accounts.approve'], ['accounts_per_bank' => 1], ['level' => 'admin']));
        $this->actingAs($approver);
        $this->get(route('admin.accounts.index'))->assertOk()->assertSee('waiting for your approval')->assertSee('Approve');

        $this->post(route('admin.accounts.approve', $second))->assertSessionHas('success');
        $second->refresh();
        $this->assertSame('approved', $second->approval_status);
        $this->assertTrue($second->is_active);
        $this->assertSame($approver->id, $second->approved_by);
        $this->assertTrue(AccountRouter::poolFor(null)->usable()->whereKey($second->id)->exists());

        $this->post(route('admin.accounts.reject', $third), ['note' => 'Duplicate'])->assertSessionHas('success');
        $this->assertSame('rejected', $third->fresh()->approval_status);
        $this->assertFalse($third->fresh()->is_active);

        // Approvers bypass their own limits.
        $this->addAccount('easypaisa', 'TMFB0000000006666666')->assertSessionHas('success');
        $this->addAccount('easypaisa', 'TMFB0000000007777777')->assertSessionHas('success');
        $this->assertSame(0, PaymentAccount::query()->where('created_by', $approver->id)->where('approval_status', 'pending')->count());
    }

    public function test_the_admin_contact_is_shown_to_limited_staff_from_the_role_or_the_global_setting(): void
    {
        $agent = $this->onRole($this->role(['accounts.view']));

        $this->actingAs($agent)->get(route('admin.accounts.index'))->assertDontSee('t.me/', false);

        app(Settings::class)->set(['staff.admin_contact' => '@gateway_admin']);
        $this->actingAs($agent->fresh())->get(route('admin.accounts.index'))->assertSee('https://t.me/gateway_admin', false);

        $agent->staffRole->update(['contact_telegram' => '@team_lead']);
        $this->actingAs($agent->fresh())->get(route('admin.accounts.index'))->assertSee('https://t.me/team_lead', false);

        // The super admin never sees it.
        $this->actingAs($this->makeAdmin())->get(route('admin.accounts.index'))->assertDontSee('https://t.me/team_lead', false);
    }

    public function test_a_payout_above_the_approval_limit_needs_someone_higher(): void
    {
        [$merchant] = $this->makeMerchant();
        $this->fundMerchant($merchant, 5000);
        $payout = app(\App\Payments\PayoutService::class)->request($merchant, [
            'method' => 'easypaisa', 'account_number' => '03001234567', 'amount' => 2000,
        ]);

        $cashier = $this->onRole($this->role(['payouts.view', 'payouts.manage', 'data.all'], ['payout_approve_max' => 1000]));
        $this->actingAs($cashier)->post(route('admin.payouts.paid', $payout))->assertSessionHas('error');
        $this->assertSame('pending', $payout->fresh()->status);

        $cashier->forceFill(['limits' => ['payout_approve_max' => 5000]])->save();
        $this->actingAs($cashier->fresh())->post(route('admin.payouts.paid', $payout))->assertSessionHas('success');
        $this->assertSame('paid', $payout->fresh()->status);
    }
}
