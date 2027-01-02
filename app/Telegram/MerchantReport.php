<?php

namespace App\Telegram;

use App\Enums\PaymentStatus;
use App\Models\Merchant;
use App\Models\PaymentAccount;
use App\Payments\AccountRouter;
use App\Support\Channels;
use App\Support\LocalTime;
use App\Support\Totp;

/**
 * Builds the Telegram messages sent to a merchant's linked chat: the one-click
 * account details and the periodic "all is running" status report.
 */
class MerchantReport
{
    /**
     * Today's receiving capacity of the accounts this merchant's payments can
     * use: used / total daily limit. total null = at least one account has no
     * daily limit (unlimited).
     *
     * @return array{accounts: int, usable: int, used: float, total: ?float, percent: ?int}
     */
    public function capacity(Merchant $merchant): array
    {
        $accounts = AccountRouter::poolFor($merchant)->usable()->get();
        $used = 0.0;
        $total = 0.0;
        $unlimited = false;

        foreach ($accounts as $account) {
            /** @var PaymentAccount $account */
            $used += $account->usedToday();
            if ($account->daily_limit === null) {
                $unlimited = true;
            } else {
                $total += (float) $account->daily_limit;
            }
        }

        return [
            'accounts' => $accounts->count(),
            'usable' => $accounts->filter->canAccept()->count(),
            'used' => round($used, 2),
            'total' => $unlimited ? null : round($total, 2),
            'percent' => ! $unlimited && $total > 0 ? (int) min(100, round($used / $total * 100)) : null,
        ];
    }

    /**
     * Each payment channel (easypaisa, JazzCash, Meezan …) of the accounts this
     * merchant's payments use: stable / maintenance / paused, with today's
     * pay-in count and success rate on that channel.
     *
     * @return list<array{name: string, state: string, created: int, paid: int, rate: ?int}>
     */
    public function channels(Merchant $merchant): array
    {
        $accounts = AccountRouter::poolFor($merchant)->where('approval_status', 'approved')->get();

        $stats = [];
        $merchant->payments()
            ->where('payments.created_at', '>=', LocalTime::startOfDay())
            ->join('payment_accounts', 'payment_accounts.id', '=', 'payments.payment_account_id')
            ->selectRaw('payment_accounts.channel as channel, COUNT(*) as created, SUM(CASE WHEN payments.status = ? THEN 1 ELSE 0 END) as paid', [PaymentStatus::Paid->value])
            ->groupBy('payment_accounts.channel')
            ->get()
            ->each(function ($row) use (&$stats) {
                $key = mb_strtolower(trim((string) $row->channel));
                $stats[$key]['created'] = ($stats[$key]['created'] ?? 0) + (int) $row->created;
                $stats[$key]['paid'] = ($stats[$key]['paid'] ?? 0) + (int) $row->paid;
            });

        return app(Channels::class)->overview($accounts)
            ->filter(fn (array $c) => $c['active'] > 0 || $c['maintenance'])
            ->map(function (array $c) use ($stats) {
                $s = $stats[mb_strtolower($c['name'])] ?? ['created' => 0, 'paid' => 0];

                return [
                    'name' => $c['name'],
                    'state' => $c['maintenance'] ? 'maintenance' : ($c['working'] ? 'stable' : 'paused'),
                    'created' => $s['created'],
                    'paid' => $s['paid'],
                    'rate' => $s['created'] > 0 ? (int) round($s['paid'] / $s['created'] * 100) : null,
                ];
            })
            ->values()
            ->all();
    }

    public function statusText(Merchant $merchant): string
    {
        $since = LocalTime::startOfDay();
        $today = $merchant->payments()->where('created_at', '>=', $since);
        $created = (clone $today)->count();
        $paid = (clone $today)->where('status', PaymentStatus::Paid->value);
        $paidCount = (clone $paid)->count();
        $paidSum = (float) (clone $paid)->sum('amount');
        $rate = $created > 0 ? round($paidCount / $created * 100) : null;
        $cap = $this->capacity($merchant);
        $money = fn (float $v) => number_format($v, 0);

        $ok = $merchant->is_active && $cap['usable'] > 0;
        $lines = [];
        $lines[] = $ok
            ? '✅ <b>运行正常 · Running normally</b>'
            : '⚠️ <b>需要注意 · Needs attention</b>';
        $lines[] = e($merchant->name).' · <code>'.e($merchant->merchant_code).'</code>';
        $lines[] = '';
        if (! $merchant->is_active) {
            $lines[] = '⛔ 商户已停用 · Merchant is disabled';
        } elseif ($cap['usable'] === 0) {
            $lines[] = '⛔ 暂无可用收款账户 · No receiving account available right now';
        }
        $lines[] = '📊 今日代收 · Pay-in today: '.$paidCount.' / '.$created.' 笔成功 · paid'.($rate !== null ? ' · 成功率 · Success '.$rate.'%' : '');
        $lines[] = '💰 今日收款 · Received: PKR '.$money($paidSum);
        if ($cap['percent'] !== null) {
            $bar = str_repeat('▰', (int) round($cap['percent'] / 10)).str_repeat('▱', 10 - (int) round($cap['percent'] / 10));
            $lines[] = '📈 收款额度 · Limit used: '.$cap['percent'].'% '.$bar;
            $lines[] = '    PKR '.$money($cap['used']).' / '.$money((float) $cap['total']);
        } else {
            $lines[] = '📈 收款额度 · Limit: 无上限 · no daily cap (PKR '.$money($cap['used']).' today)';
        }
        $lines[] = '🏦 收款账户 · Receiving accounts: '.$cap['usable'].' / '.$cap['accounts'].' 可用 · available';

        $channels = $this->channels($merchant);
        if ($channels) {
            $lines[] = '';
            $lines[] = '📡 <b>通道状态 · Channels</b>';
            foreach ($channels as $c) {
                $state = match ($c['state']) {
                    'maintenance' => '🔧 维护中 · Maintenance',
                    'paused' => '🔴 暂停 · Paused',
                    default => '🟢 稳定 · Stable',
                };
                $lines[] = $state.' — <b>'.e($c['name']).'</b>'.($c['created'] > 0
                    ? ' · 成功率 · Success '.$c['rate'].'% ('.$c['paid'].'/'.$c['created'].')'
                    : ' · 今日暂无订单 · no orders yet today');
            }
        }

        $payouts = $merchant->payouts()->where('created_at', '>=', $since);
        $paidOut = (clone $payouts)->where('status', 'paid');
        $pendingOut = $merchant->payouts()->where('status', 'pending')->count();
        $lines[] = '';
        $lines[] = '💸 今日代付 · Payouts today: '.(clone $paidOut)->count().' 笔已付 · paid (PKR '.$money((float) (clone $paidOut)->sum('amount')).')'
            .($pendingOut > 0 ? ' · '.$pendingOut.' 笔处理中 · pending' : '');
        $lines[] = '🏦 可用余额 · Available balance: PKR '.number_format($merchant->availableBalance(), 2);
        $lines[] = '';
        $lines[] = '🕒 '.now()->timezone('Asia/Karachi')->format('Y-m-d H:i').' PKT';

        return implode("\n", $lines);
    }

    /**
     * The account details message. Plain secrets are only included when the
     * caller just generated them (they are never stored in plain text).
     */
    public function infoText(Merchant $merchant, ?string $password = null, ?string $secret = null, bool $withTwoFactor = false): string
    {
        $lines = [];
        $lines[] = '🧾 <b>商户开户信息 · Merchant account details</b>';
        $lines[] = '';
        $lines[] = '商户名称 · Name: <b>'.e($merchant->name).'</b>';
        $lines[] = '商户号 · Merchant ID: <code>'.e($merchant->merchant_code).'</code>';
        $lines[] = '';
        $lines[] = '🔐 <b>商户后台 · Merchant portal</b>';
        $lines[] = '登录地址 · Login: '.e(route('merchant.login'));
        if ($merchant->username) {
            $lines[] = '用户名 · Username: <code>'.e($merchant->username).'</code>';
        }
        if ($password) {
            $lines[] = '密码 · Password: <code>'.e($password).'</code>';
        }
        if ($withTwoFactor && $merchant->hasTwoFactorSecret()) {
            $lines[] = '谷歌验证器密钥 · Google Authenticator key:';
            $lines[] = '<code>'.e(Totp::formatted($merchant->two_factor_secret)).'</code>';
            $lines[] = '（在 Google Authenticator 中扫描二维码或手动输入密钥 · Scan the QR or type the key in Google Authenticator）';
        }
        $lines[] = '';
        $lines[] = '⚙️ <b>API 对接 · API</b>';
        $lines[] = 'API Key: <code>'.e($merchant->api_key).'</code>';
        if ($secret) {
            $lines[] = 'API Secret: <code>'.e($secret).'</code>';
        }
        $lines[] = '接口地址 · Endpoint: '.e(url('/api/v1/payments'));
        $lines[] = '对接文档 · Docs: '.e(route('docs'));
        $lines[] = '';
        $lines[] = '⚠️ 请妥善保管，不要转发给他人 · Keep these safe and do not share them.';

        return implode("\n", $lines);
    }
}
