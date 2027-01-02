<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\TelegramCampaign;
use App\Models\User;
use App\Support\Settings;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class BalanceAndTelegramToolsTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => '123456:test-bot-token', 'services.telegram.bot_username' => 'ZPayTestBot']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
    }

    private function staff(array $permissions, array $limits = []): User
    {
        // These tests are about permissions, not whose data it is: see everyone's.
        return User::factory()->staff('admin', [...$permissions, 'data.all'])->create(['is_active' => true, 'limits' => $limits ?: null]);
    }

    private function linkedMerchant(array $attributes = []): Merchant
    {
        [$merchant] = $this->makeMerchant($attributes + ['username' => 'tgshop', 'portal_enabled' => true]);
        $merchant->forceFill(['telegram_chat_id' => '-100555', 'telegram_chat_type' => 'supergroup', 'password' => 'old-pass-123'])->save();

        return $merchant->fresh();
    }

    /** @return list<array<string, mixed>> bodies of sendMessage calls */
    private function sentMessages(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/sendMessage'))
            ->map(fn ($pair) => $pair[0]->data())
            ->values()->all();
    }

    public function test_staff_add_and_deduct_balance_within_their_limit(): void
    {
        [$merchant] = $this->makeMerchant();
        $this->fundMerchant($merchant, 1000);
        $cashier = $this->staff(['merchants.view', 'merchants.balance'], ['balance_adjust_max' => 5000]);
        $this->actingAs($cashier);

        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'add', 'amount' => 500, 'reason' => 'Bonus'])
            ->assertSessionHas('success');
        $this->assertSame(1500.0, $merchant->fresh()->availableBalance());

        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'deduct', 'amount' => 300, 'reason' => 'Chargeback'])
            ->assertSessionHas('success');
        $this->assertSame(1200.0, $merchant->fresh()->availableBalance());
        $this->assertSame('-300.00', $merchant->balanceAdjustments()->latest('id')->first()->amount);

        // Over the available balance, over the personal limit, no reason: refused.
        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'deduct', 'amount' => 1300, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'add', 'amount' => 6000, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'add', 'amount' => 10])->assertSessionHasErrors('reason');
        $this->assertSame(1200.0, $merchant->fresh()->availableBalance());

        // Shown on the merchant page and in the merchant's balance.
        $this->get(route('admin.merchants.show', $merchant))->assertOk()->assertSee('Chargeback')->assertSee('Save adjustment');
        $this->assertSame('200.00', $merchant->fresh()->balance()['adjustments']);
    }

    public function test_balance_changes_need_the_balance_permission(): void
    {
        [$merchant] = $this->makeMerchant();
        $this->actingAs($this->staff(['merchants.view', 'merchants.manage']));

        $this->post(route('admin.merchants.balance', $merchant), ['direction' => 'add', 'amount' => 500, 'reason' => 'x'])->assertForbidden();
        $this->get(route('admin.merchants.show', $merchant))->assertDontSee('Save adjustment');
        $this->assertSame(0.0, $merchant->fresh()->availableBalance());
    }

    public function test_one_click_sends_the_details_and_the_authenticator_qr_to_the_group(): void
    {
        $merchant = $this->linkedMerchant();
        $this->actingAs($this->staff(['merchants.view', 'merchants.manage', 'merchants.telegram_send', 'merchants.2fa_view']));

        $this->post(route('admin.merchants.telegram.info', $merchant), ['include_2fa' => 1, 'include_password' => 1])
            ->assertSessionHas('success');

        $message = $this->sentMessages()[0];
        $this->assertSame('-100555', $message['chat_id']);
        $this->assertStringContainsString($merchant->merchant_code, $message['text']);
        $this->assertStringContainsString($merchant->api_key, $message['text']);
        $this->assertStringContainsString('tgshop', $message['text']);
        $this->assertStringContainsString(Totp::formatted($merchant->two_factor_secret), $message['text']);
        $this->assertStringContainsString('Password', $message['text']);

        // A fresh password was set (so the one sent works) and old sessions end.
        $fresh = $merchant->fresh();
        $this->assertFalse(\Hash::check('old-pass-123', $fresh->password));
        $this->assertSame($merchant->session_version + 1, $fresh->session_version);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendPhoto'));
    }

    public function test_what_can_be_sent_follows_the_senders_permissions(): void
    {
        $merchant = $this->linkedMerchant();
        $sender = $this->staff(['merchants.view', 'merchants.telegram_send']);
        $this->actingAs($sender);

        $this->post(route('admin.merchants.telegram.info', $merchant), ['include_2fa' => 1, 'include_password' => 1, 'include_secret' => 1])
            ->assertSessionHas('success');

        $text = $this->sentMessages()[0]['text'];
        $this->assertStringNotContainsString(Totp::formatted($merchant->two_factor_secret), $text);
        $this->assertStringNotContainsString('Password', $text);
        $this->assertStringNotContainsString('API Secret', $text);
        $this->assertTrue(\Hash::check('old-pass-123', $merchant->fresh()->password));
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendPhoto'));

        $this->actingAs($this->staff(['merchants.view']))
            ->post(route('admin.merchants.telegram.info', $merchant))->assertForbidden();
        $this->actingAs($this->staff(['merchants.view']))
            ->post(route('admin.merchants.telegram.status', $merchant))->assertForbidden();
    }

    public function test_an_unlinked_merchant_or_missing_bot_gives_a_clear_error(): void
    {
        [$merchant] = $this->makeMerchant();
        $this->actingAs($this->staff(['merchants.view', 'merchants.telegram_send']));

        $this->post(route('admin.merchants.telegram.info', $merchant))->assertSessionHas('error');

        config(['services.telegram.bot_token' => '']);
        $linked = $this->linkedMerchant(['username' => 'other']);
        $this->post(route('admin.merchants.telegram.status', $linked))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_the_status_report_shows_running_state_and_limit_usage(): void
    {
        $merchant = $this->linkedMerchant();
        $account = $this->makeAccount('PK00DEMO0000001234567890', ['daily_limit' => 10000]);
        $account->forceFill(['merchant_id' => $merchant->id])->save();
        $payment = $merchant->payments()->create([
            'payment_id' => 'pay_cap1', 'transaction_id' => 'TXNCAP1', 'payment_account_id' => $account->id,
            'order_id' => 'CAP-1', 'amount' => 2500, 'currency' => 'PKR', 'fee_amount' => 0, 'net_amount' => 2500,
            'status' => 'paid', 'qr_payload' => 'x', 'idempotency_key' => 'cap-1', 'request_hash' => hash('sha256', 'cap1'),
            'expires_at' => now()->addMinutes(5),
        ]);
        $payment->forceFill(['paid_at' => now()])->save();

        $this->actingAs($this->staff(['merchants.view', 'merchants.telegram_send']))
            ->post(route('admin.merchants.telegram.status', $merchant))->assertSessionHas('success');

        $text = $this->sentMessages()[0]['text'];
        $this->assertStringContainsString('Running normally', $text);
        $this->assertStringContainsString('25%', $text);
        $this->assertStringContainsString('2,500 / 10,000', $text);
    }

    public function test_the_status_report_lists_each_channel_with_its_success_rate_and_payouts(): void
    {
        $merchant = $this->linkedMerchant();
        $easy = $this->makeAccount('PK00DEMO0000001234567891', ['channel' => 'easypaisa']);
        $jazz = $this->makeAccount('PK00DEMO0000001234567892', ['channel' => 'JazzCash']);
        $easy->forceFill(['merchant_id' => $merchant->id])->save();
        $jazz->forceFill(['merchant_id' => $merchant->id])->save();
        app(\App\Support\Channels::class)->setMaintenance('JazzCash', true);

        foreach (['paid', 'pending', 'paid', 'failed'] as $i => $status) {
            $merchant->payments()->create([
                'payment_id' => 'pay_ch'.$i, 'transaction_id' => 'TXNCH'.$i, 'payment_account_id' => $easy->id,
                'order_id' => 'CH-'.$i, 'amount' => 1000, 'currency' => 'PKR', 'fee_amount' => 0, 'net_amount' => 1000,
                'status' => $status, 'qr_payload' => 'x', 'idempotency_key' => 'ch-'.$i, 'request_hash' => hash('sha256', 'ch'.$i),
                'expires_at' => now()->addMinutes(5),
            ]);
        }

        $report = app(\App\Telegram\MerchantReport::class);
        $channels = collect($report->channels($merchant))->keyBy('name');
        $this->assertSame(['state' => 'stable', 'created' => 4, 'paid' => 2, 'rate' => 50], collect($channels['easypaisa'])->only(['state', 'created', 'paid', 'rate'])->all());
        $this->assertSame('maintenance', $channels['JazzCash']['state']);
        $this->assertNull($channels['JazzCash']['rate']);

        $text = $report->statusText($merchant);
        $this->assertStringContainsString('Success 50%', $text);
        $this->assertStringContainsString('🟢 稳定 · Stable — <b>easypaisa</b> · 成功率 · Success 50% (2/4)', $text);
        $this->assertStringContainsString('🔧 维护中 · Maintenance — <b>JazzCash</b>', $text);
        $this->assertStringContainsString('Payouts today', $text);
        $this->assertStringContainsString('Receiving accounts: 1 / 2', $text);
    }

    public function test_scheduled_reports_only_go_out_when_switched_on_and_due(): void
    {
        $this->linkedMerchant();
        $this->linkedMerchant(['username' => 'two', 'name' => 'Second']);
        $off = $this->linkedMerchant(['username' => 'off', 'name' => 'Disabled']);
        $off->forceFill(['is_active' => false])->save();

        $this->artisan('telegram:status-report')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->assertCount(0, $this->sentMessages());

        app(Settings::class)->set(['telegram.reports_enabled' => true, 'telegram.reports_every_hours' => 6]);
        $this->artisan('telegram:status-report')->expectsOutputToContain('sent: 2')->assertSuccessful();
        $this->assertCount(2, $this->sentMessages());

        $this->artisan('telegram:status-report')->expectsOutputToContain('Not due')->assertSuccessful();
        $this->assertCount(2, $this->sentMessages());

        $this->travel(6)->hours();
        $this->artisan('telegram:status-report')->expectsOutputToContain('sent: 2')->assertSuccessful();
        $this->assertCount(4, $this->sentMessages());
    }

    public function test_campaigns_go_to_the_chosen_audience_and_are_kept(): void
    {
        $a = $this->linkedMerchant();
        $b = $this->linkedMerchant(['username' => 'b', 'name' => 'B']);
        $b->forceFill(['telegram_chat_id' => '-100777'])->save();
        $marketer = $this->staff(['telegram.broadcast']);
        $this->actingAs($marketer);

        $this->get(route('admin.telegram.campaigns'))->assertOk()->assertSee('New campaign');

        $this->post(route('admin.telegram.campaigns.store'), ['audience' => 'merchants', 'message' => "🎉 New <b>offer</b>\nLine 2"])
            ->assertSessionHas('success');
        $this->assertCount(2, $this->sentMessages());
        $this->assertStringContainsString('&lt;b&gt;offer&lt;/b&gt;', $this->sentMessages()[0]['text']); // staff text is escaped

        $this->post(route('admin.telegram.campaigns.store'), ['audience' => 'selected', 'merchant_ids' => [$b->id], 'message' => 'Only B']);
        $this->assertSame('-100777', $this->sentMessages()[2]['chat_id']);
        $this->assertCount(3, $this->sentMessages());

        $campaign = TelegramCampaign::query()->latest('id')->first();
        $this->assertSame(1, $campaign->recipients);
        $this->assertSame([$b->id], $campaign->target_ids);
        $this->assertSame($marketer->id, $campaign->created_by);

        $this->post(route('admin.telegram.campaigns.schedule'), ['reports_enabled' => 1, 'reports_every_hours' => 12])->assertSessionHas('success');
        $this->assertSame(12, (int) app(Settings::class)->get('telegram.reports_every_hours'));

        $this->actingAs($this->staff(['merchants.view']));
        $this->get(route('admin.telegram.campaigns'))->assertForbidden();
        $this->post(route('admin.telegram.campaigns.store'), ['audience' => 'merchants', 'message' => 'x'])->assertForbidden();
        $this->post(route('admin.telegram.campaigns.schedule'), ['reports_enabled' => 0, 'reports_every_hours' => 6])->assertForbidden();
    }
}
