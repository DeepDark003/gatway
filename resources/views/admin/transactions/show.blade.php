@extends('layouts.admin')

@section('title', $payment->transaction_id)

@section('content')
    @php($canEditCallback = auth()->user()->hasPermission('callbacks.resend'))
    @php($canManage = auth()->user()->hasPermission('transactions.manage'))
    <div class="page-head">
        <div>
            <h1 class="mono">{{ $payment->transaction_id }}</h1>
            <p>
                <span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span>
                · {{ $payment->currency }} {{ number_format($payment->amount, 2) }}
                · {{ $payment->merchant->name }}
            </p>
        </div>
        <div class="actions">
            @if ($payment->isPending())
                <a href="{{ $payment->checkoutUrl() }}" target="_blank" rel="noopener" class="btn">{{ __('Open checkout ↗') }}</a>
            @endif
            <form method="POST" action="{{ route('admin.transactions.callback', $payment) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn">{{ __('Resend callback') }}</button>
            </form>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>{{ __('Payment') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Payment ID') }}</dt><dd class="mono">{{ $payment->payment_id }}</dd>
                    <dt>{{ __('Transaction ID') }}</dt><dd class="mono">{{ $payment->transaction_id }}</dd>
                    <dt>{{ __('Order ID') }}</dt><dd class="mono">{{ $payment->order_id }}</dd>
                    <dt>{{ __('Amount') }}</dt><dd>{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</dd>
                    <dt>{{ __('Fee / net') }}</dt><dd>{{ number_format($payment->fee_amount, 2) }} / {{ number_format($payment->net_amount, 2) }}</dd>
                    <dt>{{ __('Account') }}</dt>
                    <dd>
                        @if ($payment->account)
                            <a href="{{ route('admin.accounts.show', $payment->account) }}">{{ $payment->account->name }}</a>
                        @else
                            —
                        @endif
                    </dd>
                    <dt>{{ __('Created') }}</dt><dd>{{ $payment->created_at->format('Y-m-d H:i:s') }}</dd>
                    <dt>{{ __('QR expires') }}</dt><dd>{{ $payment->expires_at->format('Y-m-d H:i:s') }}</dd>
                    <dt>{{ __('Paid at') }}</dt><dd>{{ $payment->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                    <dt>{{ __('Verified by') }}</dt><dd>{{ $payment->verified_by === 'sms' ? __('SMS (auto)') : ($payment->verified_by ?? '—') }}</dd>
                    @if ($payment->verification_reason)
                        <dt>{{ __('Why verified') }}</dt><dd>{{ $payment->verification_reason }}</dd>
                    @endif
                    <dt>{{ __('Bank reference') }}</dt><dd class="mono">{{ $payment->verification_reference ?? '—' }}</dd>
                    <dt>{{ __('Number at checkout') }}</dt><dd class="mono">{{ $payment->claimed_phone ?? '—' }}</dd>
                    <dt>{{ __('Payer mobile (from SMS)') }}</dt><dd class="mono">{{ $payment->payer_phone ?? '—' }}</dd>
                    @if ($payment->sms_message_id && $payment->smsMessage)
                        <dt>{{ __('Verifying SMS') }}</dt>
                        <dd>
                            <a href="{{ route('admin.sms.index', ['sender' => $payment->smsMessage->sender]) }}">{{ __('from') }} {{ $payment->smsMessage->sender }}</a>,
                            {{ $payment->smsMessage->received_at->timezone('Asia/Karachi')->format('m-d H:i:s') }}
                            @if ($payment->smsMessage->match_score) · {{ $payment->smsMessage->match_score }}{{ __('% match') }} @endif
                            <div class="muted" style="font-size: .8rem; white-space: pre-line">{{ \Illuminate\Support\Str::limit($payment->smsMessage->body, 160) }}</div>
                        </dd>
                    @endif
                    <dt>{{ __('Description') }}</dt><dd>{{ $payment->description ?? '—' }}</dd>
                    <dt>{{ __('Customer') }}</dt>
                    <dd>{{ collect([$payment->customer_name, $payment->customer_email, $payment->customer_phone])->filter()->implode(' · ') ?: '—' }}</dd>
                    <dt>{{ __('Callback URL') }}</dt>
                    <dd>
                        <span class="mono">{{ $payment->callback_url ?: ($payment->merchant->callback_url ?: '—') }}</span>
                        @if (! $payment->callback_url && $payment->merchant->callback_url)<span class="muted">{{ __('(merchant default)') }}</span>@endif
                        @if ($canEditCallback)
                            · <a href="#callback">{{ __('Edit') }}</a>
                        @endif
                    </dd>
                    <dt>{{ __('Client IP') }}</dt><dd class="mono">{{ $payment->client_ip ?? '—' }}</dd>
                    @if ($payment->metadata)
                        <dt>{{ __('Metadata') }}</dt><dd><pre class="json">{{ json_encode($payment->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></dd>
                    @endif
                </dl>
            </div>
        </div>

        <div>
            @if ($canManage)
                @php($status = $payment->status->value)
                <div class="card" id="review">
                    <div class="card-head"><h2>{{ __('Approve / reject') }}</h2></div>
                    <div class="card-body">
                        @if ($status !== 'paid')
                            @if ($status === 'expired')
                                <div class="alert alert--warning">{{ __('This QR expired. Approve only if the money was actually received (late payment).') }}</div>
                            @elseif ($status === 'failed')
                                <div class="alert alert--warning">{{ __('This payment was rejected. Approve only if the money was actually received: PKR') }} {{ number_format($payment->net_amount, 2) }} {{ __('is added to the merchant\'s balance and a') }} <span class="mono">payment.paid</span> {{ __('callback is sent.') }}</div>
                            @endif
                            <form method="POST" action="{{ route('admin.transactions.paid', $payment) }}"
                                  data-confirm="Approve {{ $payment->transaction_id }}: confirm that {{ $payment->currency }} {{ number_format($payment->amount, 2) }} was received?">
                                @csrf
                                <div class="form-row">
                                    <label for="reference">{{ __('Bank / wallet reference') }}</label>
                                    <input id="reference" type="text" name="reference" maxlength="100" placeholder="{{ __('From the bank notification') }}">
                                </div>
                                <div class="form-row">
                                    <label for="note">{{ __('Note (optional)') }}</label>
                                    <input id="note" type="text" name="note" maxlength="255">
                                </div>
                                <button type="submit" class="btn btn--primary"><x-icon name="check" :size="16" /> {{ __('Approve (mark paid)') }}</button>
                            </form>
                        @endif

                        @if ($status !== 'failed')
                            @if ($status === 'paid')
                                @php($available = $payment->merchant->availableBalance())
                                <div class="alert alert--danger">
                                    {{ __('Reject a paid payment only if the money never arrived. PKR') }} {{ number_format($payment->net_amount, 2) }} {{ __('comes off') }}
                                    {{ $payment->merchant->name }}{{ __('\'s balance (available now PKR') }} {{ number_format($available, 2) }}{{ __(', after PKR') }} {{ number_format($available - $payment->net_amount, 2) }}{{ __('), and the merchant gets a') }} <span class="mono">payment.failed</span> {{ __('callback.') }}
                                </div>
                            @endif
                            <form method="POST" action="{{ route('admin.transactions.failed', $payment) }}" @if ($status !== 'paid') style="margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--border)" @endif
                                  data-confirm="Reject {{ $payment->transaction_id }} ({{ $payment->currency }} {{ number_format($payment->amount, 2) }}){{ $status === 'paid' ? __(' and take it off the merchant balance') : '' }}?">
                                @csrf
                                <div class="form-row">
                                    <label for="reason">{{ __('Reason') }} {{ $status === 'paid' ? __('(required)') : __('(optional)') }}</label>
                                    <input id="reason" type="text" name="reason" maxlength="255" value="{{ old('reason') }}" @required($status === 'paid')
                                           placeholder="{{ $status === 'paid' ? __('e.g. No money in the account; SMS matched the wrong payment') : __('e.g. Customer did not pay') }}">
                                    @error('reason')<div class="field-error">{{ $message }}</div>@enderror
                                </div>
                                <button type="submit" class="btn btn--danger">{{ __('Reject (mark failed)') }}</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($status === 'paid')
                    <div class="card" id="adjust-amount">
                        <div class="card-head"><h2>{{ __('Change amount (after approval)') }}</h2></div>
                        <div class="card-body">
                            <p class="muted mt-0">{{ __('Correct the amount or fee of this approved payment, e.g. a tax that was not added. Net = amount − fee; the merchant\'s balance changes by the difference in net.') }}</p>
                            <form method="POST" action="{{ route('admin.transactions.amount', $payment) }}" data-adjust
                                  data-confirm="Change the amount of {{ $payment->transaction_id }}? The merchant balance will change by the difference in net.">
                                @csrf
                                <div class="grid grid-2">
                                    <div class="form-row">
                                        <label for="adj_amount">{{ __('Amount (PKR)') }}</label>
                                        <input id="adj_amount" type="number" name="amount" step="0.01" min="0.01" required
                                               value="{{ old('amount', number_format((float) $payment->amount, 2, '.', '')) }}">
                                        @error('amount')<div class="field-error">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="form-row">
                                        <label for="adj_fee">{{ __('Fee / tax (PKR)') }}</label>
                                        <input id="adj_fee" type="number" name="fee" step="0.01" min="0" required
                                               value="{{ old('fee', number_format((float) $payment->fee_amount, 2, '.', '')) }}">
                                        @error('fee')<div class="field-error">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                                <p class="hint mt-0">
                                    {{ __('Net to merchant:') }} <strong>PKR <span data-adjust-net>{{ number_format($payment->net_amount, 2) }}</span></strong>
                                    {{ __('(now PKR') }} {{ number_format($payment->net_amount, 2) }}{{ __(') · balance change:') }} <strong><span data-adjust-diff>0.00</span></strong>
                                </p>
                                <div class="form-row">
                                    <label for="adj_reason">{{ __('Reason (required, the merchant sees it)') }}</label>
                                    <input id="adj_reason" type="text" name="reason" maxlength="255" required value="{{ old('reason') }}"
                                           placeholder="{{ __('e.g. 2% withholding tax was not deducted') }}">
                                    @error('reason')<div class="field-error">{{ $message }}</div>@enderror
                                </div>
                                <button type="submit" class="btn btn--primary">{{ __('Save new amount') }}</button>
                                <p class="hint">{{ __('No callback is sent to the merchant\'s website. Use "Resend callback" above if their site should get the new amount.') }}</p>
                            </form>
                            <script>
                                (function () {
                                    var form = document.querySelector('[data-adjust]');
                                    if (!form) { return; }
                                    var oldNet = {{ (float) $payment->net_amount }};
                                    var amount = form.querySelector('[name=amount]');
                                    var fee = form.querySelector('[name=fee]');
                                    var fmt = function (v) { return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                                    var update = function () {
                                        var net = Math.round(((parseFloat(amount.value) || 0) - (parseFloat(fee.value) || 0)) * 100) / 100;
                                        var diff = Math.round((net - oldNet) * 100) / 100;
                                        form.querySelector('[data-adjust-net]').textContent = fmt(net);
                                        form.querySelector('[data-adjust-diff]').textContent = (diff >= 0 ? '+' : '−') + 'PKR ' + fmt(Math.abs(diff));
                                    };
                                    amount.addEventListener('input', update);
                                    fee.addEventListener('input', update);
                                    update();
                                })();
                            </script>
                        </div>
                    </div>
                @endif
            @endif

            <div class="card">
                <div class="card-head"><h2>{{ __('Transaction log') }}</h2></div>
                <div class="card-body">
                    <ul class="timeline">
                        @foreach ($payment->events as $event)
                            <li>
                                <strong>{{ str_replace('_', ' ', $event->event) }}</strong>
                                @if ($event->to_status)
                                    <span class="badge badge--{{ $event->from_status }}">{{ $event->from_status ?? 'new' }}</span> →
                                    <span class="badge badge--{{ $event->to_status }}">{{ $event->to_status }}</span>
                                @endif
                                <div class="time">{{ $event->created_at->format('Y-m-d H:i:s') }} · {{ $event->actor ?? 'system' }} {{ $event->ip ? '· '.$event->ip : '' }}</div>
                                @if ($event->data)
                                    <pre class="json">{{ json_encode($event->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="callback">
        <div class="card-head"><h2>{{ __('Callback deliveries') }}</h2></div>
        @if ($canEditCallback)
            <div class="card-body" style="border-bottom: 1px solid var(--border)">
                <form method="POST" action="{{ route('admin.transactions.callback-url', $payment) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row">
                        <label for="callback_url">{{ __('Callback URL for this transaction') }}</label>
                        <input id="callback_url" type="url" name="callback_url" maxlength="255" class="mono"
                               value="{{ old('callback_url', $payment->callback_url) }}"
                               placeholder="{{ $payment->merchant->callback_url ?: 'https://merchant-site.com/payments/callback' }}">
                        @error('callback_url')<div class="field-error">{{ $message }}</div>@enderror
                        <div class="hint">
                            @if ($payment->merchant->callback_url)
                                {{ __('Leave empty to use the merchant\'s default:') }} <span class="mono">{{ $payment->merchant->callback_url }}</span>.
                            @else
                                {{ __('The merchant has no default callback URL; leave empty to send no callback.') }}
                            @endif
                            {{ __('Later automatic retries also go to this URL.') }}
                        </div>
                    </div>
                    <div class="actions">
                        <button type="submit" class="btn">{{ __('Save') }}</button>
                        <button type="submit" name="resend" value="1" class="btn btn--primary">{{ __('Save & resend callback') }}</button>
                    </div>
                </form>
            </div>
        @endif
        <div class="table-wrap">
            <table>
                <thead><tr><th>#</th><th>{{ __('Time') }}</th><th>URL</th><th>{{ __('Result') }}</th><th>{{ __('Response') }}</th></tr></thead>
                <tbody>
                @forelse ($payment->callbackDeliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->attempt }}</td>
                        <td class="nowrap">{{ $delivery->created_at->format('m-d H:i:s') }}</td>
                        <td class="mono">{{ $delivery->url }}</td>
                        <td>
                            <span class="badge badge--{{ $delivery->success ? 'success' : 'danger' }}">
                                {{ $delivery->success ? __('Delivered') : __('Failed') }}{{ $delivery->response_code ? ' · '.$delivery->response_code : '' }}
                            </span>
                            @if ($delivery->duration_ms !== null)<span class="muted">{{ $delivery->duration_ms }} {{ __('ms') }}</span>@endif
                        </td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit($delivery->error ?: $delivery->response_body, 120) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">{{ __('No callbacks sent yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
