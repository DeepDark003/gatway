<?php

namespace Tests\Feature;

use App\Models\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

/**
 * The merchant portal is shown in Simplified Chinese when MERCHANT_LOCALE is
 * zh_CN (the production default); the admin panel follows ADMIN_LOCALE.
 */
class MerchantChineseLocaleTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private const PASSWORD = 'portal-pass-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gateway.merchant_locale' => 'zh_CN']);
    }

    private function merchant(): Merchant
    {
        [$merchant] = $this->makeMerchant(['username' => 'demostore', 'portal_enabled' => true]);
        $merchant->forceFill(['password' => self::PASSWORD])->save();

        return $merchant->fresh();
    }

    private function signIn(): void
    {
        $this->post(route('merchant.login.attempt'), ['username' => 'demostore', 'password' => self::PASSWORD]);
    }

    public function test_the_login_page_is_in_chinese(): void
    {
        $this->get(route('merchant.login'))
            ->assertOk()
            ->assertSee('<html lang="zh-CN">', false)
            ->assertSee('商户登录')
            ->assertSee('登录')
            ->assertDontSee('Sign in to merchant portal');
    }

    public function test_a_wrong_password_error_is_in_chinese(): void
    {
        $this->merchant();

        $this->post(route('merchant.login.attempt'), ['username' => 'demostore', 'password' => 'wrong-pass-1'])
            ->assertSessionHasErrors(['username' => '这些凭证与任何有效的商户登录不匹配。']);
    }

    public function test_every_portal_page_renders_in_chinese(): void
    {
        $merchant = $this->merchant();
        $payment = $merchant->payments()->create([
            'payment_id' => 'pay_zh1', 'transaction_id' => 'TXNZH1', 'order_id' => 'ORD-ZH1',
            'amount' => 1000, 'currency' => 'PKR', 'fee_amount' => 20, 'net_amount' => 980, 'status' => 'paid',
            'idempotency_key' => 'kzh1', 'request_hash' => hash('sha256', 'zh1'), 'expires_at' => now()->addMinutes(5),
            'paid_at' => now(), 'verified_by' => 'sms',
        ]);
        $this->signIn();

        $pages = [
            route('merchant.dashboard') => ['仪表盘', '可用余额', '已支付'],
            route('merchant.dashboard', ['period' => '7d']) => ['最近 7 天'],
            route('merchant.payments') => ['付款记录', '导出 CSV'],
            route('merchant.payments.show', $payment->payment_id) => ['付款详情', '时间线'],
            route('merchant.links') => ['收款链接', '创建链接'],
            route('merchant.test') => ['测试代收', '创建测试付款'],
            route('merchant.payouts') => ['提现（代付）', '申请提现'],
            route('merchant.statement') => ['对账单', '期初余额'],
            route('merchant.verify') => ['集成校验', '常见错误'],
            route('merchant.account') => ['账户与安全', '修改密码'],
            route('merchant.developer') => ['API 对接', 'API 密钥'],
        ];

        foreach ($pages as $url => $texts) {
            $response = $this->get($url)->assertOk();
            foreach ($texts as $text) {
                $response->assertSee($text);
            }
            $response->assertDontSee('Log out');
        }
    }

    public function test_the_admin_panel_follows_admin_locale(): void
    {
        $this->actingAs($this->makeAdmin());

        config(['gateway.admin_locale' => 'zh_CN']);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('<html lang="zh-CN">', false)
            ->assertSee('交易管理')
            ->assertSee('今日成交额')
            ->assertDontSee('Log out');

        config(['gateway.admin_locale' => 'en']);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Paid volume today')->assertDontSee('今日成交额');
    }
}
