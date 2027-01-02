<?php

namespace Tests\Feature;

use App\Models\StaffRole;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function onRole(StaffRole $role, ?array $custom = null): User
    {
        return User::factory()->create([
            'name' => 'Staff '.uniqid(), 'role' => $role->level, 'staff_role_id' => $role->id,
            'permissions' => $custom, 'is_active' => true,
        ]);
    }

    public function test_the_page_shows_every_role_every_permission_and_who_is_on_which_role(): void
    {
        $agentRole = StaffRole::systemFor('agent');
        $ali = $this->onRole($agentRole);
        $custom = $this->onRole(StaffRole::systemFor('manager'), ['accounts.view']);

        $page = $this->actingAs($this->makeAdmin())->get(route('admin.roles.matrix'))->assertOk()
            ->assertSee('Permissions overview')
            ->assertSee($ali->name)
            ->assertSee('These people have custom permissions')
            ->assertSee($custom->name);

        foreach (StaffRole::query()->get() as $role) {
            $page->assertSee($role->name);
        }
        foreach (Permissions::all() as $key) {
            $page->assertSee('data-key="'.$key.'"', false);
        }
        foreach (Permissions::limitKeys() as $key) {
            $page->assertSee('name="limits['.$agentRole->id.']['.$key.']"', false);
        }
    }

    public function test_a_switch_turns_a_permission_on_and_off_for_everyone_on_the_role(): void
    {
        $role = StaffRole::systemFor('agent');
        $agent = $this->onRole($role);
        $this->assertFalse($agent->hasPermission('transactions.manage'));
        $this->actingAs($agent)->get(route('admin.merchants.create'))->assertForbidden();

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.roles.permissions', $role), ['keys' => ['merchants.manage'], 'on' => true])
            ->assertOk()->assertJson(['ok' => true, 'count' => count(Permissions::defaultsFor('agent')) + 1]);

        $this->actingAs($agent->fresh())->get(route('admin.merchants.create'))->assertOk();

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.roles.permissions', $role), ['keys' => ['merchants.manage'], 'on' => false])
            ->assertOk();

        $this->actingAs($agent->fresh())->get(route('admin.merchants.create'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_changed']);
    }

    public function test_a_whole_group_can_be_switched_at_once_and_people_with_custom_lists_are_not_touched(): void
    {
        $role = StaffRole::systemFor('manager');
        $follower = $this->onRole($role);
        $custom = $this->onRole($role, ['accounts.view']);
        $group = array_keys(Permissions::GROUPS['SMS forwarder']);

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.roles.permissions', $role), ['keys' => $group, 'on' => true])->assertOk();

        foreach ($group as $key) {
            $this->assertTrue($follower->fresh()->hasPermission($key), $key);
            $this->assertFalse($custom->fresh()->hasPermission($key), $key);
        }

        // "Follow role" brings the custom person under the switches.
        $this->post(route('admin.admins.follow-role', $custom))->assertSessionHas('success');
        $this->assertNull($custom->fresh()->permissions);
        $this->assertTrue($custom->fresh()->hasPermission('sms.manage'));
    }

    public function test_limits_and_contacts_for_all_roles_save_from_one_form(): void
    {
        $agent = StaffRole::systemFor('agent');
        $manager = StaffRole::systemFor('manager');

        $this->actingAs($this->makeAdmin())->put(route('admin.roles.matrix.limits'), [
            'limits' => [
                $agent->id => ['accounts_max' => 2, 'accounts_per_bank' => 1, 'balance_adjust_max' => '', 'payout_approve_max' => 5000],
                $manager->id => ['accounts_max' => 10],
            ],
            'contact' => [$agent->id => 'team_lead', $manager->id => ''],
        ])->assertRedirect(route('admin.roles.matrix').'#limits');

        $this->assertEquals(['accounts_max' => 2, 'accounts_per_bank' => 1, 'payout_approve_max' => 5000], $agent->fresh()->limits);
        $this->assertSame('@team_lead', $agent->fresh()->contact_telegram);
        $this->assertSame(['accounts_max' => 10], $manager->fresh()->limits);
        $this->assertNull($manager->fresh()->contact_telegram);
        $this->assertSame(2, $this->onRole($agent->fresh())->limit('accounts_max'));

        $this->put(route('admin.roles.matrix.limits'), ['contact' => [$agent->id => 'bad name!']])->assertSessionHasErrors();
        $this->put(route('admin.roles.matrix.limits'), ['limits' => [$agent->id => ['accounts_max' => -1]]])->assertSessionHasErrors();
    }

    public function test_only_the_super_admin_uses_the_page_and_unknown_permissions_are_refused(): void
    {
        $role = StaffRole::systemFor('agent');
        $admin = User::factory()->staff('admin', Permissions::all())->create(['is_active' => true]);

        $this->actingAs($admin);
        $this->get(route('admin.roles.matrix'))->assertForbidden();
        $this->postJson(route('admin.roles.permissions', $role), ['keys' => ['settings.manage'], 'on' => true])->assertForbidden();
        $this->put(route('admin.roles.matrix.limits'), [])->assertForbidden();
        $this->post(route('admin.admins.follow-role', $admin))->assertForbidden();
        $this->assertNotContains('settings.manage', $role->fresh()->permissionList());

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.roles.permissions', $role), ['keys' => ['make.me.god'], 'on' => true])
            ->assertUnprocessable();
        $this->assertNotContains('make.me.god', $role->fresh()->permissions);
    }
}
