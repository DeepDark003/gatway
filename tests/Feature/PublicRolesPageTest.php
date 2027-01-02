<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Support\Permissions;
use App\Support\RoleShowcase;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class PublicRolesPageTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function publish(array $roles, bool $enabled = true, bool $limits = true): void
    {
        app(Settings::class)->set([
            'proposals.enabled' => $enabled,
            'proposals.roles' => array_map('strval', $roles),
            'proposals.show_limits' => $limits,
        ]);
    }

    public function test_the_page_is_not_found_until_the_super_admin_switches_it_on(): void
    {
        $this->get('/proposals')->assertNotFound();

        $this->publish([RoleShowcase::SUPER], enabled: false);
        $this->get('/proposals')->assertNotFound();

        $this->publish([RoleShowcase::SUPER]);
        $this->get('/proposals')->assertOk();
    }

    public function test_it_is_never_indexed(): void
    {
        $this->publish([RoleShowcase::SUPER]);

        $this->get('/proposals')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex')
            ->assertSee('<meta name="robots" content="noindex', false);
    }

    public function test_it_shows_only_the_chosen_roles_in_chinese_and_english_with_what_they_can_and_cannot_do(): void
    {
        $agent = StaffRole::systemFor('agent');
        $manager = StaffRole::systemFor('manager');
        $admin = StaffRole::systemFor('admin');
        $agent->forceFill(['limits' => ['accounts_max' => 3, 'accounts_per_bank' => 1]])->save();
        $this->publish([$agent->id, $manager->id]);

        $page = $this->get('/proposals')->assertOk()
            ->assertSee('角色与权限说明')
            ->assertSee('代理')->assertSee('Agent')
            ->assertSee('经理')->assertSee('Manager')
            ->assertDontSee('id="role-super"', false)
            ->assertSee('可以做')->assertSee('不能做')
            ->assertSee('只看区别')
            // Agents can submit requests, managers cannot: the difference is listed.
            ->assertSee('提交开户申请')->assertSee('Submit account-creation requests')
            ->assertSee('最多可添加的收款账户数');

        $page->assertDontSee('id="role-'.$admin->id.'"', false);
        $page->assertSee('id="role-'.$agent->id.'"', false);
        // Most permissions first: the manager is the main role, the agent below it.
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'data-go="'.$agent->id.'"'), strpos($html, 'data-go="'.$manager->id.'"'));
        $this->assertStringContainsString('以「经理」为基准', $html);
        // Compared against what these roles have, not the whole system.
        $base = count(array_unique(array_merge($manager->permissionList(), $agent->permissionList())));
        $page->assertSee('data-count="'.count($agent->permissionList()).'">'.count($agent->permissionList()).'</b> / '.$base, false);
        $page->assertDontSee('管理网关设置');
    }

    public function test_limits_can_be_hidden_and_staff_names_are_never_shown(): void
    {
        $agent = StaffRole::systemFor('agent');
        $agent->forceFill(['limits' => ['accounts_max' => 3]])->save();
        $person = User::factory()->create(['name' => 'Hidden Person', 'role' => 'agent', 'staff_role_id' => $agent->id]);
        $this->publish([$agent->id], limits: false);

        $this->get('/proposals')->assertOk()
            ->assertDontSee('最多可添加的收款账户数')
            ->assertDontSee($person->name);
    }

    public function test_the_page_follows_role_changes(): void
    {
        $agent = StaffRole::systemFor('agent');
        $this->publish([$agent->id]);
        $this->get('/proposals')->assertOk()->assertDontSee('查看提现');

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.roles.permissions', $agent), ['keys' => ['payouts.view'], 'on' => true])->assertOk();

        $this->get('/proposals')->assertOk()->assertSee('查看提现')->assertSee('View payouts');
    }

    public function test_the_super_admin_chooses_the_roles_and_switches_the_page_on(): void
    {
        $manager = StaffRole::systemFor('manager');

        $this->actingAs($this->makeAdmin())->get(route('admin.proposals.edit'))->assertOk()
            ->assertSee('Public roles page')
            ->assertSee(url('/proposals'))
            ->assertSee('value="'.RoleShowcase::SUPER.'"', false)
            ->assertSee('value="'.$manager->id.'"', false);

        $this->actingAs($this->makeAdmin())->put(route('admin.proposals.update'), [
            'enabled' => '1', 'show_limits' => '0', 'roles' => [(string) $manager->id, RoleShowcase::SUPER],
        ])->assertRedirect(route('admin.proposals.edit'))->assertSessionHas('success');

        $this->assertTrue(RoleShowcase::enabled());
        $this->assertFalse(RoleShowcase::showLimits());
        // Saved in page order: Super Admin first.
        $this->assertSame([RoleShowcase::SUPER, (string) $manager->id], RoleShowcase::shownKeys());
        $this->assertTrue(AuditLog::query()->where('action', 'proposals.updated')->exists());

        $this->get('/proposals')->assertOk()->assertSee('超级管理员')->assertSee('经理');

        $this->actingAs($this->makeAdmin())->put(route('admin.proposals.update'), [
            'enabled' => '0', 'show_limits' => '1', 'roles' => [],
        ])->assertRedirect();
        $this->get('/proposals')->assertNotFound();
    }

    public function test_unknown_roles_are_rejected(): void
    {
        $this->actingAs($this->makeAdmin())->put(route('admin.proposals.update'), [
            'enabled' => '1', 'show_limits' => '1', 'roles' => ['999999'],
        ])->assertSessionHasErrors('roles.0');

        $this->assertSame([], RoleShowcase::shownKeys());
    }

    public function test_the_super_admin_can_preview_the_page_while_it_is_off(): void
    {
        $this->publish([RoleShowcase::SUPER], enabled: false);

        $this->actingAs($this->makeAdmin())->get(route('admin.proposals.preview'))->assertOk()
            ->assertSee('预览 · Preview')
            ->assertSee('超级管理员')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
    }

    public function test_only_the_super_admin_manages_it(): void
    {
        $staff = User::factory()->create([
            'role' => 'admin', 'staff_role_id' => StaffRole::systemFor('admin')->id, 'permissions' => Permissions::all(), 'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('admin.proposals.edit'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.proposals.preview'))->assertForbidden();
        $this->actingAs($staff)->put(route('admin.proposals.update'), ['enabled' => '1', 'show_limits' => '1', 'roles' => ['super']])->assertForbidden();
        $this->assertFalse(RoleShowcase::enabled());
    }
}
