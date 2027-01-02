<?php

namespace App\Support;

use App\Models\StaffRole;
use Illuminate\Support\Collection;

/**
 * The public roles page (/proposals): what each role can and cannot do and how
 * the roles differ, in Chinese with English underneath. The Super Admin picks
 * which roles appear (Staff management → Public roles page) and can switch the
 * whole page off. Search engines are told not to index it.
 */
class RoleShowcase
{
    /** Stands for the Super Admin, who is not a role template. */
    public const SUPER = 'super';

    public const GROUPS_ZH = [
        'Data access' => '数据范围',
        'Merchants' => '商户管理',
        'Merchant login security (Google Authenticator)' => '商户登录安全（谷歌验证器）',
        'Merchant requests' => '商户开户申请',
        'Downline' => '下级团队',
        'Payment accounts' => '收款账户',
        'Transactions' => '交易订单',
        'Payouts' => '提现',
        'Reports & logs' => '报表与日志',
        'SMS forwarder' => '短信转发',
        'Telegram' => 'Telegram 电报',
        'Settings' => '系统设置',
    ];

    public const PERMISSIONS_ZH = [
        'data.all' => '查看所有人的数据：全部商户、账户、交易、提现和短信（否则只能看自己的）',
        'merchants.view' => '查看商户',
        'merchants.manage' => '创建 / 编辑商户',
        'merchants.balance' => '增加 / 扣减商户余额',
        'merchants.telegram_send' => '把商户资料发送到其 Telegram 群',
        'merchants.2fa_view' => '查看商户的谷歌验证器二维码 / 密钥',
        'merchants.2fa_reset' => '重置商户的谷歌验证器（新二维码 / 密钥）',
        'merchants.2fa_toggle' => '为商户开启 / 关闭谷歌验证器',
        'merchants.2fa_bypass' => '发放一次性免验证码（手机丢失时）',
        'requests.submit' => '提交开户申请',
        'requests.review' => '审核（通过 / 拒绝）开户申请',
        'downline.view' => '查看自己的下级（商户、订单、回调）',
        'accounts.view' => '查看收款账户',
        'accounts.create' => '添加收款账户',
        'accounts.delete' => '删除收款账户',
        'accounts.manage' => '编辑 / 启停 / 维护 / 通道设置',
        'accounts.approve' => '审批超出限额或同一银行重复添加的账户（管理员权限）',
        'transactions.view' => '查看交易',
        'transactions.manage' => '标记已支付 / 失败',
        'callbacks.resend' => '重发 / 编辑回调',
        'payouts.view' => '查看提现',
        'payouts.manage' => '审核（通过 / 拒绝）提现',
        'reports.view' => '查看报表',
        'logs.view' => '查看日志',
        'settlements.view' => '查看结算 / 收益',
        'sms.view' => '查看短信收件箱 / 设备',
        'sms.manage' => '管理短信设备 / 设置',
        'telegram.broadcast' => '发送 Telegram 推广消息 / 自动状态报告',
        'settings.manage' => '管理网关设置',
        'checkout.manage' => '管理收银台页面',
    ];

    public const LIMITS_ZH = [
        'accounts_max' => '最多可添加的收款账户数',
        'accounts_per_bank' => '同一银行 / 钱包最多账户数',
        'balance_adjust_max' => '单次余额调整上限（PKR）',
        'payout_approve_max' => '可审批的单笔提现上限（PKR）',
    ];

    public const LEVELS_ZH = [
        'admin' => '管理员',
        'manager' => '经理',
        'agent' => '代理',
    ];

    public static function groupZh(string $group): string
    {
        return self::GROUPS_ZH[$group] ?? $group;
    }

    public static function permissionZh(string $key): string
    {
        return self::PERMISSIONS_ZH[$key] ?? Permissions::label($key);
    }

    public static function limitZh(string $key): string
    {
        return self::LIMITS_ZH[$key] ?? (Permissions::LIMITS[$key][0] ?? $key);
    }

    public static function levelZh(string $level): string
    {
        return self::LEVELS_ZH[$level] ?? $level;
    }

    public static function enabled(): bool
    {
        return (bool) app(Settings::class)->get('proposals.enabled', false);
    }

    public static function showLimits(): bool
    {
        return (bool) app(Settings::class)->get('proposals.show_limits', true);
    }

    /**
     * Keys of the roles shown on the page: "super" and / or role ids as strings.
     *
     * @return list<string>
     */
    public static function shownKeys(): array
    {
        return array_values(array_map('strval', (array) app(Settings::class)->get('proposals.roles', [])));
    }

    /** Built-in first, then by rank (admin → manager → agent), then name. */
    public static function sorted(Collection $roles): Collection
    {
        return $roles->sortBy(fn (StaffRole $r) => [
            $r->is_system ? 0 : 1, array_search($r->level, array_keys(Permissions::LEVELS), true), $r->name,
        ])->values();
    }

    /**
     * Every role the page can show, Super Admin first, each as a plain array
     * the public view and the admin page both read.
     *
     * @return list<array{key: string, level: string, zh: string, en: string, level_zh: ?string, level_en: ?string, description: ?string, permissions: list<string>, limits: array<string, int|float>, everything: bool}>
     */
    public static function allCards(): array
    {
        $cards = [[
            'key' => self::SUPER,
            'level' => self::SUPER,
            'zh' => '超级管理员',
            'en' => 'Super Admin',
            'level_zh' => null,
            'level_en' => null,
            'description' => null,
            'permissions' => Permissions::all(),
            'limits' => [],
            'everything' => true,
        ]];

        foreach (self::sorted(StaffRole::query()->get()) as $role) {
            $builtIn = $role->is_system && $role->name === $role->levelLabel();
            $cards[] = [
                'key' => (string) $role->id,
                'level' => $role->level,
                // Built-in roles get a Chinese name; custom ones keep the name
                // the Super Admin gave them, with the level in Chinese.
                'zh' => $builtIn ? self::levelZh($role->level) : $role->name,
                'en' => $builtIn ? $role->levelLabel() : $role->name,
                'level_zh' => $builtIn ? null : self::levelZh($role->level).'级',
                'level_en' => $builtIn ? null : $role->levelLabel().' level',
                'description' => $role->description,
                'permissions' => $role->permissionList(),
                'limits' => array_filter(
                    array_map(fn ($k) => $role->limit($k), array_combine(Permissions::limitKeys(), Permissions::limitKeys())),
                    fn ($v) => $v !== null,
                ),
                'everything' => false,
            ];
        }

        return $cards;
    }

    /** @return list<array<string, mixed>> the cards the Super Admin switched on, in page order */
    public static function shownCards(): array
    {
        $shown = self::shownKeys();

        return array_values(array_filter(self::allCards(), fn (array $card) => in_array($card['key'], $shown, true)));
    }

    /**
     * What the public page draws. Roles go from most to fewest permissions;
     * the biggest role shown is the main role, and everything is compared
     * against the permissions the shown roles actually have — never the full
     * system catalogue.
     *
     * @return array{cards: list<array<string, mixed>>, base: list<string>, groups: array<string, array<string, string>>, main: ?array<string, mixed>, hasSuper: bool}
     */
    public static function page(): array
    {
        $cards = self::shownCards();

        // Most permissions first; equal counts keep the built-in order (stable sort).
        usort($cards, fn (array $a, array $b) => count($b['permissions']) <=> count($a['permissions']));

        $held = array_unique(array_merge([], ...array_map(fn ($c) => $c['permissions'], $cards)));
        $base = array_values(array_intersect(Permissions::all(), $held));
        $size = max(count($base), 1);

        $groups = [];
        foreach (Permissions::GROUPS as $group => $perms) {
            $in = array_intersect_key($perms, array_flip($base));
            if ($in) {
                $groups[$group] = $in;
            }
        }

        $previous = null;
        foreach ($cards as $i => &$card) {
            $count = count($card['permissions']);
            $card['rank'] = $i + 1;
            $card['count'] = $count;
            $card['pct'] = (int) round($count / $size * 100);
            $card['fewer'] = $previous === null ? 0 : max($previous - $count, 0);
            $card['missing'] = array_values(array_diff($base, $card['permissions']));
            $previous = $count;
        }
        unset($card);

        return [
            'cards' => $cards,
            'base' => $base,
            'groups' => $groups,
            'main' => $cards[0] ?? null,
            'hasSuper' => collect($cards)->contains(fn ($c) => $c['everything']),
        ];
    }
}
