<?php

namespace App\Support;

use App\Models\CallbackDelivery;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\PaymentEvent;
use App\Models\Payout;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose data a staff member may see. Without the "data.all" permission (and
 * unless they are the Super Admin) staff only see their own:
 *  - merchants they (or their team) own (merchants.agent_id),
 *  - payment accounts they (or their team) added (payment_accounts.created_by),
 *  - payments on those accounts or of those merchants, and their logs,
 *  - payouts of those merchants,
 *  - SMS phones they added and the messages those phones forwarded.
 * Staff who approve accounts also see accounts waiting for approval.
 */
final class DataScope
{
    public const PERMISSION = 'data.all';

    private ?array $staffIds = null;

    private ?array $merchantIds = null;

    public function __construct(public readonly ?User $user) {}

    public static function for(?User $user): self
    {
        return new self($user);
    }

    public static function current(): self
    {
        return new self(auth('web')->user());
    }

    /** Sees everyone's data: the Super Admin or anyone given "data.all". */
    public function all(): bool
    {
        return ! $this->user || $this->user->isSuperAdmin() || $this->user->hasPermission('data.all');
    }

    /** @return list<int> this person plus their team (a manager's agents) */
    public function staffIds(): array
    {
        return $this->staffIds ??= array_values(array_unique(array_merge(
            [$this->user->id],
            $this->user->team()->pluck('id')->all(),
        )));
    }

    /** @return list<int> */
    public function merchantIds(): array
    {
        return $this->merchantIds ??= Merchant::query()->whereIn('agent_id', $this->staffIds())->pluck('id')->all();
    }

    private function approvesAccounts(): bool
    {
        return (bool) $this->user?->hasPermission('accounts.approve');
    }

    public function merchants(Builder $query): Builder
    {
        return $this->all() ? $query : $query->whereIn($query->qualifyColumn('id'), $this->merchantIds());
    }

    public function accounts(Builder $query): Builder
    {
        if ($this->all()) {
            return $query;
        }

        return $query->where(function (Builder $q) {
            $q->whereIn($q->qualifyColumn('created_by'), $this->staffIds());
            if ($this->approvesAccounts()) {
                $q->orWhere($q->qualifyColumn('approval_status'), 'pending');
            }
        });
    }

    public function payments(Builder $query): Builder
    {
        if ($this->all()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereIn($q->qualifyColumn('payment_account_id'), PaymentAccount::withTrashed()->select('id')->whereIn('created_by', $this->staffIds()))
            ->orWhereIn($q->qualifyColumn('merchant_id'), $this->merchantIds()));
    }

    /** Rows that belong to a payment (events, callback deliveries). */
    public function paymentChildren(Builder $query): Builder
    {
        return $this->all() ? $query : $query->whereIn($query->qualifyColumn('payment_id'), $this->payments(Payment::query())->select('payments.id'));
    }

    public function payouts(Builder $query): Builder
    {
        return $this->all() ? $query : $query->whereIn($query->qualifyColumn('merchant_id'), $this->merchantIds());
    }

    public function devices(Builder $query): Builder
    {
        return $this->all() ? $query : $query->whereIn($query->qualifyColumn('created_by'), $this->staffIds());
    }

    public function messages(Builder $query): Builder
    {
        return $this->all() ? $query : $query->whereIn($query->qualifyColumn('sms_device_id'), SmsDevice::query()->select('id')->whereIn('created_by', $this->staffIds()));
    }

    /** May this person open this record? Records of other kinds are not limited here. */
    public function sees(Model $model): bool
    {
        if ($this->all()) {
            return true;
        }

        return match (true) {
            $model instanceof Merchant => in_array($model->id, $this->merchantIds(), true),
            $model instanceof PaymentAccount => in_array((int) $model->created_by, $this->staffIds(), true)
                || ($this->approvesAccounts() && $model->approval_status === 'pending'),
            $model instanceof Payment => in_array((int) $model->merchant_id, $this->merchantIds(), true)
                || ($model->payment_account_id && PaymentAccount::withTrashed()->whereKey($model->payment_account_id)->whereIn('created_by', $this->staffIds())->exists()),
            $model instanceof Payout => in_array((int) $model->merchant_id, $this->merchantIds(), true),
            $model instanceof SmsDevice => in_array((int) $model->created_by, $this->staffIds(), true),
            $model instanceof SmsMessage => $model->device !== null && $this->sees($model->device),
            $model instanceof PaymentEvent, $model instanceof CallbackDelivery => $model->payment !== null && $this->sees($model->payment),
            default => true,
        };
    }
}
