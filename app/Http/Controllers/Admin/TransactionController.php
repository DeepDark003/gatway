<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendPaymentCallback;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Payments\CallbackDispatcher;
use App\Payments\PaymentService;
use App\Support\Audit;
use App\Support\UrlGuard;
use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    /** The most transactions one bulk action may change. */
    private const BULK_MAX = 200;

    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        $this->payments->expireLapsed();

        return view('admin.transactions.index', [
            'payments' => $this->filtered($request)->with(['merchant', 'account'])->latest('id')->paginate(25)->withQueryString(),
            'merchants' => DataScope::current()->merchants(Merchant::query())->orderBy('name')->pluck('name', 'id'),
            'accounts' => DataScope::current()->accounts(PaymentAccount::withTrashed())->orderBy('name')->pluck('name', 'id'),
            'statuses' => PaymentStatus::cases(),
            'methods' => self::METHODS,
        ]);
    }

    public function show(Payment $payment): View
    {
        $this->payments->expireIfLapsed($payment);

        return view('admin.transactions.show', [
            'payment' => $payment->load(['merchant', 'account', 'events', 'callbackDeliveries', 'smsMessage']),
        ]);
    }

    public function markPaid(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($used = Payment::verifiedWithReference($data['reference'] ?? null, $payment->id)) {
            return back()->withInput()->with('error', __('Reference :ref already verified :txn. One bank transfer can pay only one order.', ['ref' => $used->verification_reference, 'txn' => $used->transaction_id]));
        }

        $from = $payment->status;
        $actor = 'admin:'.$request->user()->id;
        $data += ['late' => $from === PaymentStatus::Expired, 'override' => $from->isFinal()];

        if (! $this->payments->override($payment, PaymentStatus::Paid, $actor, $data, $request->ip())) {
            return back()->with('error', __('A :status payment cannot be approved.', ['status' => mb_strtolower(__($from->label()))]));
        }

        Audit::log('payment.marked_paid', $payment, ['status' => $from->value], ['status' => 'paid'] + $data);

        return back()->with('success', $from === PaymentStatus::Failed
            ? __('Rejected payment approved and marked as paid. PKR ').number_format($payment->net_amount, 2).__(' added to the merchant balance.')
            : __('Payment approved and marked as paid. The merchant is being notified.'));
    }

    /**
     * Correct the amount and/or fee of an approved (paid) payment, e.g. a tax
     * that should have been charged. Net = amount − fee, and the merchant
     * balance follows automatically (it is the sum of paid nets). No callback
     * is sent; the change is kept in the payment's log and the audit log.
     */
    public function adjustAmount(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'fee' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'lte:amount'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'fee.lte' => 'The fee cannot be more than the amount.',
            'reason.required' => 'Write why the amount is being changed (the merchant sees this).',
        ]);

        $amount = round((float) $data['amount'], 2);
        $fee = round((float) $data['fee'], 2);
        $net = round($amount - $fee, 2);

        $old = $this->adjust($request, $payment, $amount, $fee, $data['reason']);

        if ($old === null) {
            return back()->with('error', __('Only an approved (paid) payment can have its amount changed.'));
        }

        if ($old['amount'] === $amount && $old['fee'] === $fee) {
            return back()->with('success', __('Nothing changed: the amount and fee are the same as before.'));
        }

        $diff = round($net - $old['net'], 2);
        $payment->refresh();

        return back()->with('success', sprintf(
            __('Amount updated: PKR %s → %s, fee %s → %s, net %s → %s. Merchant balance %s PKR %s (available now PKR %s). No callback was sent.'),
            number_format($old['amount'], 2), number_format($amount, 2),
            number_format($old['fee'], 2), number_format($fee, 2),
            number_format($old['net'], 2), number_format($net, 2),
            $diff >= 0 ? '+' : '−', number_format(abs($diff), 2),
            number_format($payment->merchant->availableBalance(), 2),
        ));
    }

    /**
     * Set a paid payment's amount and fee (net = amount − fee) and log it.
     * Returns the old figures, or null when the payment is not paid.
     *
     * @return array{amount: float, fee: float, net: float}|null
     */
    private function adjust(Request $request, Payment $payment, float $amount, float $fee, string $reason): ?array
    {
        $net = round($amount - $fee, 2);
        $money = static fn (float $v): string => number_format($v, 2, '.', '');

        $old = DB::transaction(function () use ($payment, $amount, $fee, $net, $money) {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->first();

            if ($locked->status !== PaymentStatus::Paid) {
                return null;
            }

            $old = ['amount' => (float) $locked->amount, 'fee' => (float) $locked->fee_amount, 'net' => (float) $locked->net_amount];

            $locked->forceFill([
                'amount' => $money($amount),
                'fee_amount' => $money($fee),
                'net_amount' => $money($net),
            ])->save();

            return $old;
        });

        if ($old === null || ($old['amount'] === $amount && $old['fee'] === $fee)) {
            return $old;
        }

        $change = [
            'old_amount' => $money($old['amount']), 'new_amount' => $money($amount),
            'old_fee' => $money($old['fee']), 'new_fee' => $money($fee),
            'old_net' => $money($old['net']), 'new_net' => $money($net),
            'reason' => $reason,
        ];

        $this->payments->log($payment, 'amount_adjusted', null, null, 'admin:'.$request->user()->id, $change, $request->ip());
        Audit::log('payment.amount_adjusted', $payment,
            ['amount' => $change['old_amount'], 'fee_amount' => $change['old_fee'], 'net_amount' => $change['old_net']],
            ['amount' => $change['new_amount'], 'fee_amount' => $change['new_fee'], 'net_amount' => $change['new_net'], 'reason' => $reason]);

        return $old;
    }

    /**
     * Approve, reject or edit many payments at once (ticked in the list).
     * Each payment goes through the same rules as its own button; the ones a
     * rule does not allow are skipped and counted. Staff only reach payments
     * in their own data.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['paid', 'reject', 'edit'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX],
            'ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255', 'required_if:action,edit'],
            'amount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'fee_type' => ['nullable', Rule::in(['pkr', 'percent'])],
        ], [
            'ids.required' => 'Tick at least one transaction first.',
            'ids.max' => 'At most '.self::BULK_MAX.' transactions at once.',
            'reason.required_if' => 'Write why the amounts are being changed (the merchant sees this).',
        ]);

        $selected = DataScope::current()->payments(Payment::query())
            ->whereIn('id', array_unique(array_map('intval', $data['ids'])))
            ->orderBy('id')->get();

        if ($selected->isEmpty()) {
            return back()->with('error', __('None of the ticked transactions can be changed by you.'));
        }

        $actor = 'admin:'.$request->user()->id;
        $done = 0;
        $skipped = [];

        if ($data['action'] === 'paid') {
            foreach ($selected as $payment) {
                $from = $payment->status;
                if ($from === PaymentStatus::Paid) {
                    $skipped[] = $payment->transaction_id;

                    continue;
                }
                $extra = array_filter(['note' => $data['note'] ?? null, 'late' => $from === PaymentStatus::Expired, 'override' => $from->isFinal(), 'bulk' => true]);
                if ($this->payments->override($payment, PaymentStatus::Paid, $actor, $extra, $request->ip())) {
                    Audit::log('payment.marked_paid', $payment, ['status' => $from->value], ['status' => 'paid'] + $extra);
                    $done++;
                } else {
                    $skipped[] = $payment->transaction_id;
                }
            }

            return $this->bulkResult($done, $skipped, ':done marked as paid. The merchants are being notified.');
        }

        if ($data['action'] === 'reject') {
            if (blank($data['reason'] ?? null) && $selected->contains(fn (Payment $p) => $p->status === PaymentStatus::Paid)) {
                return back()->withInput()->withErrors(['reason' => __('Some ticked transactions are paid: write why they are being rejected (their money leaves the merchant balance).')]);
            }

            foreach ($selected as $payment) {
                $from = $payment->status;
                if ($from === PaymentStatus::Failed) {
                    $skipped[] = $payment->transaction_id;

                    continue;
                }
                $extra = array_filter(['note' => $data['reason'] ?? null, 'override' => $from->isFinal(), 'reversed' => $from === PaymentStatus::Paid, 'bulk' => true]);
                if ($this->payments->override($payment, PaymentStatus::Failed, $actor, $extra, $request->ip())) {
                    Audit::log($from === PaymentStatus::Paid ? 'payment.reversed' : 'payment.marked_failed', $payment, ['status' => $from->value], ['status' => 'failed'] + $extra);
                    $done++;
                } else {
                    $skipped[] = $payment->transaction_id;
                }
            }

            return $this->bulkResult($done, $skipped, ':done rejected (marked as failed).');
        }

        // Edit: a new amount and/or fee for every ticked paid payment.
        if (blank($data['amount'] ?? null) && blank($data['fee'] ?? null)) {
            return back()->withInput()->withErrors(['amount' => __('Enter a new amount, a new fee, or both.')]);
        }
        if (($data['fee_type'] ?? 'pkr') === 'percent' && filled($data['fee'] ?? null) && (float) $data['fee'] > 100) {
            return back()->withInput()->withErrors(['fee' => __('A fee in percent cannot be more than 100.')]);
        }

        $same = 0;
        foreach ($selected as $payment) {
            if ($payment->status !== PaymentStatus::Paid) {
                $skipped[] = $payment->transaction_id;

                continue;
            }
            $amount = filled($data['amount'] ?? null) ? round((float) $data['amount'], 2) : (float) $payment->amount;
            $fee = match (true) {
                blank($data['fee'] ?? null) => (float) $payment->fee_amount,
                ($data['fee_type'] ?? 'pkr') === 'percent' => round($amount * (float) $data['fee'] / 100, 2),
                default => round((float) $data['fee'], 2),
            };
            if ($fee > $amount) {
                $skipped[] = $payment->transaction_id;

                continue;
            }
            $old = $this->adjust($request, $payment, $amount, $fee, $data['reason']);
            if ($old === null) {
                $skipped[] = $payment->transaction_id;
            } elseif ($old['amount'] !== $amount || $old['fee'] !== $fee) {
                $done++;
            } else {
                $same++;
            }
        }

        return $this->bulkResult($done, $skipped, ':done updated. Merchant balances follow automatically; no callback was sent.', 'Only paid transactions can be edited; the fee cannot be more than the amount.', $same);
    }

    /**
     * @param  list<string>  $skipped
     */
    private function bulkResult(int $done, array $skipped, string $message, ?string $skipWhy = null, int $same = 0): RedirectResponse
    {
        $text = __($message, ['done' => $done]);
        if ($same > 0) {
            $text .= ' '.__(':count already had these values (nothing to change).', ['count' => $same]);
        }
        if ($skipped) {
            $list = implode(', ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? ' …' : '');
            $text .= ' '.__(':count skipped (not allowed in their status): :list.', ['count' => count($skipped), 'list' => $list]);
            if ($skipWhy) {
                $text .= ' '.__($skipWhy);
            }
        }

        return back()->with($done > 0 || ($same > 0 && ! $skipped) ? 'success' : 'warning', $text);
    }

    /**
     * Reject a payment. Rejecting a paid payment reverses it (the money never
     * arrived), so a reason is required and its net leaves the balance.
     */
    public function markFailed(Request $request, Payment $payment): RedirectResponse
    {
        $from = $payment->status;
        $data = $request->validate([
            'reason' => [$from === PaymentStatus::Paid ? 'required' : 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Write why this paid payment is being rejected.']);
        $data = array_filter(['note' => $data['reason'] ?? null, 'override' => $from->isFinal(), 'reversed' => $from === PaymentStatus::Paid]);

        if (! $this->payments->override($payment, PaymentStatus::Failed, 'admin:'.$request->user()->id, $data, $request->ip())) {
            return back()->with('error', __('A :status payment cannot be rejected.', ['status' => mb_strtolower(__($from->label()))]));
        }

        Audit::log($from === PaymentStatus::Paid ? 'payment.reversed' : 'payment.marked_failed', $payment, ['status' => $from->value], ['status' => 'failed'] + $data);

        return back()->with('success', $from === PaymentStatus::Paid
            ? __('Payment rejected and reversed. PKR ').number_format($payment->net_amount, 2).__(' removed from the merchant balance (available now PKR ').number_format($payment->merchant->availableBalance(), 2).').'
            : __('Payment rejected (marked as failed).'));
    }

    public function resendCallback(Payment $payment, CallbackDispatcher $dispatcher): RedirectResponse
    {
        if (! $dispatcher->callbackUrl($payment)) {
            return back()->with('error', __('No callback URL is configured for this payment or merchant.'));
        }

        SendPaymentCallback::dispatchSync($payment->id);
        Audit::log('payment.callback_resent', $payment);

        $last = $payment->callbackDeliveries()->latest('id')->first();

        return back()->with($last?->success ? 'success' : 'error', $last?->success
            ? "Callback delivered (HTTP {$last->response_code})."
            : 'Callback failed: '.($last?->error ?: 'HTTP '.$last?->response_code));
    }

    /**
     * Change where this transaction's callback goes (empty = the merchant's
     * default URL), optionally resending it straight away.
     */
    public function updateCallbackUrl(Request $request, Payment $payment, CallbackDispatcher $dispatcher): RedirectResponse
    {
        $data = $request->validate([
            'callback_url' => ['nullable', 'url:http,https', 'max:255', UrlGuard::rule()],
        ], ['callback_url.url' => 'Enter a full http(s) address, like https://your-site.com/payments/callback.']);
        $old = $payment->callback_url;
        $new = $data['callback_url'] ?? null;

        if ($old !== $new) {
            $payment->forceFill(['callback_url' => $new])->save();
            Audit::log('payment.callback_url_changed', $payment, ['callback_url' => $old], ['callback_url' => $new]);
        }

        if ($request->boolean('resend')) {
            return $this->resendCallback($payment, $dispatcher);
        }

        return back()->with('success', match (true) {
            $new !== null => __('Callback URL saved.'),
            (bool) $payment->merchant?->callback_url => __('Callback URL cleared; the merchant default is used.'),
            default => __('Callback URL cleared; the merchant has no default, so no callback is sent.'),
        });
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(['merchant', 'account'])->latest('id');

        Audit::log('payment.exported', null, [], $request->only(['status', 'merchant_id', 'account_id', 'q', 'from', 'to']));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Payment ID', 'Transaction ID', 'Order ID', 'Merchant', 'Account', 'Amount', 'Fee', 'Net', 'Currency', 'Status', 'Created', 'Paid', 'Reference']);

            $query->chunk(500, function ($payments) use ($out) {
                foreach ($payments as $payment) {
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $payment->payment_id,
                        $payment->transaction_id,
                        $payment->order_id,
                        $payment->merchant?->name,
                        $payment->account?->name,
                        $payment->amount,
                        $payment->fee_amount,
                        $payment->net_amount,
                        $payment->currency,
                        $payment->status->value,
                        $payment->created_at?->toDateTimeString(),
                        $payment->paid_at?->toDateTimeString(),
                        $payment->verification_reference,
                    ]));
                }
            });

            fclose($out);
        }, 'transactions-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Prevent spreadsheet formula injection in exported cells.
     */
    public function csvSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * How each payment was verified, for the "Method" filter.
     */
    public const METHODS = [
        'sms' => 'SMS (auto)',
        'api' => 'Verifier API',
        'admin' => 'Admin (manual)',
        'none' => 'Not verified',
    ];

    private function filtered(Request $request): Builder
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'merchant_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return DataScope::current()->payments(Payment::query())
            ->when($request->input('status'), fn (Builder $q, $status) => $q->where('status', $status))
            ->when($request->input('merchant_id'), fn (Builder $q, $id) => $q->where('merchant_id', $id))
            ->when($request->input('account_id'), fn (Builder $q, $id) => $q->where('payment_account_id', $id))
            ->when($request->input('method'), fn (Builder $q, $method) => $method === 'none'
                ? $q->whereNull('verified_by')
                : ($method === 'admin'
                    ? $q->where('verified_by', 'like', 'admin%')
                    : $q->where('verified_by', $method)))
            ->when($request->input('from'), fn (Builder $q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($request->input('to'), fn (Builder $q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($request->input('q'), function (Builder $q, $term) {
                $digits = preg_replace('/\D/', '', $term);
                $q->where(function (Builder $inner) use ($term, $digits) {
                    $inner->where('payment_id', $term)
                        ->orWhere('transaction_id', $term)
                        ->orWhere('order_id', $term)
                        ->orWhere('verification_reference', $term);
                    // Also search by the payer / checkout mobile number.
                    if (strlen($digits) >= 4) {
                        $inner->orWhere('claimed_phone', 'like', '%'.$digits.'%')
                            ->orWhere('payer_phone', 'like', '%'.$digits.'%');
                    }
                });
            });
    }
}
