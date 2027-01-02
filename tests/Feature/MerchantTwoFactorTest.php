<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\User;
use App\Support\Settings;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class MerchantTwoFactorTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private const PASSWORD = 'portal-pass-123';

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set(['security.merchant_2fa' => true]);
    }

    private function portalMerchant(): Merchant
    {
        [$merchant] = $this->makeMerchant(['username' => 'shop2fa', 'portal_enabled' => true]);
        $merchant->forceFill(['password' => self::PASSWORD])->save();

        return $merchant->fresh();
    }

    private function password(string $password = self::PASSWORD)
    {
        return $this->post(route('merchant.login.attempt'), ['username' => 'shop2fa', 'password' => $password]);
    }

    private function code(Merchant $merchant, int $offset = 0): string
    {
        return Totp::code($merchant->two_factor_secret, Totp::currentStep() + $offset);
    }

    private function staff(array $permissions): User
    {
        return User::factory()->staff('admin', [...$permissions, 'data.all'])->create(['is_active' => true]);
    }

    public function test_totp_matches_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B, SHA1, T = 59s -> 94287082 (last 6 digits).
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertNotNull(Totp::verify($secret, '287082', null, 59));
        $this->assertNull(Totp::verify($secret, '287082', 1, 59)); // already used step
        $this->assertNull(Totp::verify($secret, '000000', null, 59));
    }

    public function test_every_new_merchant_gets_its_key_at_creation(): void
    {
        $this->actingAs($this->makeAdmin())->post(route('admin.merchants.store'), [
            'name' => 'New Shop', 'is_active' => 1,
        ]);

        $merchant = Merchant::query()->where('name', 'New Shop')->sole();
        $this->assertTrue($merchant->hasTwoFactorSecret());
        $this->assertTrue($merchant->two_factor_enabled);
        $this->assertStringStartsWith('otpauth://totp/', $merchant->twoFactorUri());
        // Stored encrypted, never in plain text.
        $this->assertStringNotContainsString($merchant->two_factor_secret, (string) \DB::table('merchants')->where('id', $merchant->id)->value('two_factor_secret'));
    }

    public function test_the_password_alone_does_not_sign_in_the_code_does_and_only_once(): void
    {
        $merchant = $this->portalMerchant();

        $this->password()->assertRedirect(route('merchant.login.2fa'));
        $this->assertGuest('merchant');
        $this->get(route('merchant.dashboard'))->assertRedirect(route('merchant.login'));
        $this->get(route('merchant.login.2fa'))->assertOk()->assertSee('000000');

        $code = $this->code($merchant);
        $this->post(route('merchant.login.2fa.verify'), ['code' => $code])->assertRedirect(route('merchant.dashboard'));
        $this->assertAuthenticatedAs($merchant->fresh(), 'merchant');

        // Sign out and replay the very same code: refused.
        $this->post(route('merchant.logout'));
        $this->password()->assertRedirect(route('merchant.login.2fa'));
        $this->post(route('merchant.login.2fa.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('merchant');
    }

    public function test_the_code_page_needs_the_password_step_first_and_wrong_codes_run_out(): void
    {
        $this->portalMerchant();

        $this->get(route('merchant.login.2fa'))->assertRedirect(route('merchant.login'));
        $this->post(route('merchant.login.2fa.verify'), ['code' => '123456'])->assertRedirect(route('merchant.login'));

        $this->password(); // wrong password never reaches the code step
        $this->password('wrong')->assertSessionHasErrors('username');

        $this->password()->assertRedirect(route('merchant.login.2fa'));
        for ($i = 1; $i < 5; $i++) {
            $this->post(route('merchant.login.2fa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('merchant.login.2fa.verify'), ['code' => '000000'])->assertRedirect(route('merchant.login'));
        $this->get(route('merchant.login.2fa'))->assertRedirect(route('merchant.login'));
        $this->assertGuest('merchant');
    }

    public function test_switched_off_for_one_merchant_or_globally_means_password_only(): void
    {
        $merchant = $this->portalMerchant();
        $merchant->forceFill(['two_factor_enabled' => false])->save();
        $this->password()->assertRedirect(route('merchant.dashboard'));
        $this->post(route('merchant.logout'));

        $merchant->forceFill(['two_factor_enabled' => true])->save();
        app(Settings::class)->set(['security.merchant_2fa' => false]);
        $this->password()->assertRedirect(route('merchant.dashboard'));
    }

    public function test_a_bypass_code_signs_in_once(): void
    {
        $merchant = $this->portalMerchant();
        $admin = $this->staff(['merchants.view', 'merchants.2fa_bypass']);

        $this->actingAs($admin)->post(route('admin.merchants.2fa.bypass', $merchant))->assertSessionHas('new_bypass_code');
        $bypass = session('new_bypass_code');
        $this->assertNotSame($bypass, $merchant->fresh()->two_factor_bypass_hash);
        \Auth::guard('web')->logout();

        $this->password();
        $this->post(route('merchant.login.2fa.verify'), ['code' => strtolower($bypass)])->assertRedirect(route('merchant.dashboard'));
        $this->post(route('merchant.logout'));

        $this->password();
        $this->post(route('merchant.login.2fa.verify'), ['code' => $bypass])->assertSessionHasErrors('code');
    }

    public function test_reset_makes_the_old_qr_useless_and_signs_the_merchant_out(): void
    {
        $merchant = $this->portalMerchant();
        $oldCode = $this->code($merchant);
        $oldVersion = $merchant->session_version;

        $this->actingAs($this->staff(['merchants.view', 'merchants.2fa_reset']))
            ->post(route('admin.merchants.2fa.reset', $merchant))->assertSessionHas('success');
        \Auth::guard('web')->logout();

        $fresh = $merchant->fresh();
        $this->assertNotSame($merchant->two_factor_secret, $fresh->two_factor_secret);
        $this->assertSame($oldVersion + 1, $fresh->session_version);

        $this->password();
        $this->post(route('merchant.login.2fa.verify'), ['code' => $oldCode === $this->code($fresh) ? '000000' : $oldCode])->assertSessionHasErrors('code');
        $this->post(route('merchant.login.2fa.verify'), ['code' => $this->code($fresh)])->assertRedirect(route('merchant.dashboard'));
    }

    public function test_each_2fa_action_needs_its_own_permission(): void
    {
        $merchant = $this->portalMerchant();
        $viewer = $this->staff(['merchants.view']);

        $this->actingAs($viewer);
        $this->get(route('admin.merchants.show', $merchant))->assertOk()
            ->assertDontSee(Totp::formatted($merchant->two_factor_secret))
            ->assertSee('You do not have permission to see the QR / key.')
            ->assertDontSee('Reset QR / key')->assertDontSee('One-time bypass code');
        $this->post(route('admin.merchants.2fa.reset', $merchant))->assertForbidden();
        $this->post(route('admin.merchants.2fa.toggle', $merchant))->assertForbidden();
        $this->post(route('admin.merchants.2fa.bypass', $merchant))->assertForbidden();

        $this->actingAs($this->staff(['merchants.view', 'merchants.2fa_view']))
            ->get(route('admin.merchants.show', $merchant))
            ->assertSee(Totp::formatted($merchant->two_factor_secret))
            ->assertSee('<svg', false);

        $toggler = $this->staff(['merchants.view', 'merchants.2fa_toggle']);
        $this->actingAs($toggler)->post(route('admin.merchants.2fa.toggle', $merchant))->assertSessionHas('success');
        $this->assertFalse($merchant->fresh()->two_factor_enabled);
        $this->actingAs($toggler)->post(route('admin.merchants.2fa.toggle', $merchant));
        $this->assertTrue($merchant->fresh()->two_factor_enabled);
    }

    public function test_merchants_cannot_see_or_bind_their_own_key_in_the_portal(): void
    {
        $merchant = $this->portalMerchant();
        $merchant->forceFill(['two_factor_enabled' => false])->save();
        $this->password();

        foreach (['merchant.dashboard', 'merchant.account', 'merchant.developer'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertDontSee($merchant->two_factor_secret)
                ->assertDontSee(Totp::formatted($merchant->two_factor_secret));
        }
        $this->assertFalse(\Route::has('merchant.2fa.setup'));
    }
}
