<?php

namespace App\Support;

use App\Models\PaymentAccount;
use App\Models\User;

/**
 * The payment-account limits of one staff member (from their role or their
 * own record): how many accounts they may add and how many of the same bank
 * / wallet. Going over is allowed only as "waiting for approval": the account
 * cannot receive payments until someone with accounts.approve approves it.
 */
class AccountLimits
{
    public function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    /** Approvers (and the super admin) are never limited. */
    public function bypassed(): bool
    {
        return $this->user->isSuperAdmin() || $this->user->hasPermission('accounts.approve');
    }

    public function maxAccounts(): ?int
    {
        $limit = $this->user->limit('accounts_max');

        return $this->bypassed() || $limit === null ? null : (int) $limit;
    }

    public function maxPerBank(): ?int
    {
        $limit = $this->user->limit('accounts_per_bank');

        return $this->bypassed() || $limit === null ? null : (int) $limit;
    }

    public function limited(): bool
    {
        return $this->maxAccounts() !== null || $this->maxPerBank() !== null;
    }

    /** Accounts this person added that still count (not rejected, not deleted). */
    public function used(?int $exceptId = null): int
    {
        return $this->query($exceptId)->count();
    }

    /** @return array<string, int> bank key => accounts of that bank */
    public function banksUsed(?int $exceptId = null): array
    {
        return $this->query($exceptId)->get(['channel'])
            ->map(fn (PaymentAccount $a) => PaymentAccount::bankKey($a->channel))
            ->filter()
            ->countBy()
            ->all();
    }

    /** @return list<string> display names of the banks this person already used */
    public function bankNamesUsed(): array
    {
        return $this->query()->whereNotNull('channel')->pluck('channel')
            ->map(fn ($c) => trim((string) $c))->unique(fn ($c) => mb_strtolower($c))->values()->all();
    }

    /**
     * Why a new account (of $bank) needs approval, or null when it is within
     * the limits.
     */
    public function reasonFor(?string $bank, ?int $exceptId = null): ?string
    {
        $max = $this->maxAccounts();
        if ($max !== null && $this->used($exceptId) >= $max) {
            return __('You can add :max payment account(s); you have :used.', ['max' => $max, 'used' => $this->used($exceptId)]);
        }

        $perBank = $this->maxPerBank();
        $key = PaymentAccount::bankKey($bank);
        if ($perBank !== null && $key !== null && ($this->banksUsed($exceptId)[$key] ?? 0) >= $perBank) {
            return __('You already added :count account(s) of :bank.', ['count' => $this->banksUsed($exceptId)[$key], 'bank' => trim((string) $bank)]);
        }

        return null;
    }

    private function query(?int $exceptId = null)
    {
        return PaymentAccount::query()
            ->where('created_by', $this->user->id)
            ->where('approval_status', '!=', 'rejected')
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId));
    }
}
