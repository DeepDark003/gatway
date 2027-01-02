<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    public function test_a_missing_page_gets_the_chinese_not_found_page(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()
            ->assertSee('页面不存在')->assertSee('Page not found')
            ->assertSee('返回上一页');
    }

    public function test_no_permission_gets_the_chinese_page_with_the_admin_contact(): void
    {
        app(Settings::class)->set(['staff.admin_contact' => '@zpay_boss']);
        $staff = User::factory()->staff('agent', ['merchants.view'])->create(['is_active' => true]);

        $this->actingAs($staff)->get(route('admin.settings.edit', 'payin'))->assertForbidden()
            ->assertSee('无权访问')->assertSee('No permission')
            ->assertSee('You do not have permission to do that.')
            ->assertSee('https://t.me/zpay_boss', false)
            ->assertSee(url('/admin'), false);
    }

    public function test_json_callers_still_get_json(): void
    {
        $staff = User::factory()->staff('agent', ['merchants.view'])->create(['is_active' => true]);

        $this->actingAs($staff)->getJson(route('admin.settings.edit', 'payin'))->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_staff_can_run_many_test_payments_and_the_limit_is_a_message_not_an_error_page(): void
    {
        [$merchant] = $this->makeMerchant();
        $staff = User::factory()->staff('admin', ['merchants.view', 'merchants.manage', 'data.all'])->create(['is_active' => true]);
        $this->actingAs($staff);

        for ($i = 0; $i < 30; $i++) {
            $this->from(route('admin.merchants.show', $merchant))
                ->post(route('admin.merchants.test', $merchant), ['amount' => 50])
                ->assertRedirect();
        }

        $this->from(route('admin.merchants.show', $merchant))
            ->post(route('admin.merchants.test', $merchant), ['amount' => 50])
            ->assertRedirect(route('admin.merchants.show', $merchant))
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Too many test payments'));
    }
}
