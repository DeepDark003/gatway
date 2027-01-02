<?php

namespace App\Support;

/**
 * The staff permission catalogue. A super_admin bypasses all of these; an
 * admin, manager or agent only has the keys stored on their user record. Only
 * a super_admin manages staff and ticks these when creating / editing one
 * (staff management itself is not grantable); defaultsFor() seeds a sensible
 * set when a role is picked.
 */
class Permissions
{
    /** @var array<string, array<string, string>> group label => [key => label] */
    public const GROUPS = [
        'Data access' => [
            'data.all' => 'See everyone\'s data: all merchants, accounts, transactions, payouts and SMS (without it: only their own)',
        ],
        'Merchants' => [
            'merchants.view' => 'View merchants',
            'merchants.manage' => 'Create / edit merchants',
            'merchants.balance' => 'Add / deduct merchant balance',
            'merchants.telegram_send' => 'Send merchant details to its Telegram group',
        ],
        'Merchant login security (Google Authenticator)' => [
            'merchants.2fa_view' => 'See a merchant\'s Google Authenticator QR / key',
            'merchants.2fa_reset' => 'Reset a merchant\'s Google Authenticator (new QR / key)',
            'merchants.2fa_toggle' => 'Turn Google Authenticator on / off for a merchant',
            'merchants.2fa_bypass' => 'Issue a one-time bypass code (lost phone)',
        ],
        'Merchant requests' => [
            'requests.submit' => 'Submit account-creation requests',
            'requests.review' => 'Approve / reject requests',
        ],
        'Downline' => [
            'downline.view' => 'Track own downline (merchants, orders, callbacks)',
        ],
        'Payment accounts' => [
            'accounts.view' => 'View payment accounts',
            'accounts.create' => 'Add payment accounts',
            'accounts.delete' => 'Delete payment accounts',
            'accounts.manage' => 'Edit / toggle / maintenance / channels',
            'accounts.approve' => 'Approve accounts over a limit / same bank again (admin authority)',
        ],
        'Transactions' => [
            'transactions.view' => 'View transactions',
            'transactions.manage' => 'Mark paid / failed',
            'callbacks.resend' => 'Resend / edit callbacks',
        ],
        'Payouts' => [
            'payouts.view' => 'View payouts',
            'payouts.manage' => 'Approve / reject payouts',
        ],
        'Reports & logs' => [
            'reports.view' => 'View reports',
            'logs.view' => 'View logs',
            'settlements.view' => 'View settlements / earnings',
        ],
        'SMS forwarder' => [
            'sms.view' => 'View SMS inbox / devices',
            'sms.manage' => 'Manage SMS devices / settings',
        ],
        'Telegram' => [
            'telegram.broadcast' => 'Send Telegram campaigns / automatic status reports',
        ],
        'Settings' => [
            'settings.manage' => 'Manage gateway settings',
            'checkout.manage' => 'Manage checkout page',
        ],
    ];

    /**
     * Limits a role (or one person) can be given. Empty = no limit. Each one
     * is enforced where the action happens (see User::limit()).
     *
     * @var array<string, array{0: string, 1: string}> key => [label, hint]
     */
    public const LIMITS = [
        'accounts_max' => ['Max payment accounts they can add', 'Counted over the accounts this person added (waiting ones included).'],
        'accounts_per_bank' => ['Max accounts of the same bank / wallet', 'E.g. 1 = one easypaisa, one JazzCash, one Meezan … More needs admin approval.'],
        'balance_adjust_max' => ['Max balance add / deduct at once (PKR)', 'Per adjustment, either direction.'],
        'payout_approve_max' => ['Max payout they can approve (PKR)', 'Bigger withdrawals need someone with a higher limit.'],
    ];

    /** Role levels a role template can be built on (super admin is separate). */
    public const LEVELS = [
        'admin' => 'Admin',
        'manager' => 'Manager',
        'agent' => 'Agent',
    ];

    /**
     * Every permission key.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $keys = [];
        foreach (self::GROUPS as $group) {
            foreach ($group as $key => $label) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public static function exists(string $key): bool
    {
        return in_array($key, self::all(), true);
    }

    public static function label(string $key): string
    {
        foreach (self::GROUPS as $group) {
            if (isset($group[$key])) {
                return $group[$key];
            }
        }

        return $key;
    }

    /** @return list<string> */
    public static function limitKeys(): array
    {
        return array_keys(self::LIMITS);
    }

    /**
     * Cleans a submitted limits array: known keys, whole non-negative
     * numbers; blank means "no limit" and is dropped.
     *
     * @return array<string, int|float>
     */
    public static function cleanLimits(array $input): array
    {
        $out = [];
        foreach (self::limitKeys() as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || ! is_numeric($value) || (float) $value < 0) {
                continue;
            }
            $out[$key] = str_ends_with($key, '_max') && ! str_starts_with($key, 'accounts')
                ? round((float) $value, 2)
                : (int) $value;
        }

        return $out;
    }

    /**
     * Sensible starting permissions when a role is selected. Admins run the
     * daily operations, managers get read-only tracking, agents can submit
     * requests and see their own work.
     *
     * @return list<string>
     */
    public static function defaultsFor(string $role): array
    {
        return match ($role) {
            'super_admin' => self::all(),
            // Day-to-day operations; settings, checkout and everyone's pay stay
            // with the Super Admin unless ticked.
            'admin' => array_values(array_diff(self::all(), [
                'settings.manage', 'checkout.manage', 'settlements.view', 'requests.submit',
            ])),
            'manager' => [
                'merchants.view', 'accounts.view', 'transactions.view',
                'payouts.view', 'reports.view', 'logs.view', 'sms.view', 'settlements.view', 'downline.view',
            ],
            'agent' => [
                'requests.submit', 'merchants.view', 'transactions.view', 'settlements.view', 'downline.view',
            ],
            default => [],
        };
    }
}
