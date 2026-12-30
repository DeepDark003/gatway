@extends('layouts.merchant')

@section('title', __('Dashboard'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $merchant->name }}</h1>
            <p>{{ __('Merchant ID') }} <span class="mono">{{ $merchant->merchant_code }}</span> · {{ now()->timezone('Asia/Karachi')->translatedFormat(__('l, d M Y')) }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.test') }}" class="btn btn--primary"><x-icon name="zap" :size="16" /> {{ __('Test Pay-In') }}</a>
            <a href="{{ route('merchant.verify') }}" class="btn"><x-icon name="check" :size="16" /> {{ __('Verify integration') }}</a>
        </div>
    </div>

    <div class="balance-hero">
        <div>
            <div class="balance-label">{{ __('Available balance') }}</div>
            <div class="balance-value">PKR {{ number_format($balance['available'], 2) }}</div>
            <div class="balance-note">
                {{ __('On hold (withdrawing)') }}: PKR {{ number_format($balance['frozen'], 2) }} ·
                {{ __('Paid out') }}: PKR {{ number_format($balance['paid_out'], 2) }}.
                <a href="{{ route('merchant.payouts') }}" style="color:#fff;text-decoration:underline">{{ __('Withdraw') }} →</a>
            </div>
        </div>
        <div class="balance-side">
            <div><span class="balance-side-label">{{ __('Pay-In') }} · {{ __($periodLabel) }}</span><span class="balance-side-value">PKR {{ number_format($stats['volume'], 2) }}</span></div>
            <div><span class="balance-side-label">{{ __('Pay-Out') }} · {{ __($periodLabel) }}</span><span class="balance-side-value">PKR {{ number_format($stats['payout'], 2) }}</span></div>
            <div><span class="balance-side-label">{{ __('Fees') }} · {{ __($periodLabel) }}</span><span class="balance-side-value">PKR {{ number_format($stats['fees'], 2) }}</span></div>
        </div>
    </div>

    <nav class="tabs" style="margin-top: 1.2rem">
        @foreach (\App\Http\Controllers\Merchant\PortalController::PERIODS as $key => $label)
            <a href="{{ route('merchant.dashboard', ['period' => $key]) }}" @class(['active' => $period === $key])>{{ __($label) }}</a>
        @endforeach
    </nav>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Orders') }} · {{ __($periodLabel) }}</div>
            <div class="stat-value">{{ number_format($stats['total']) }}</div>
            <div class="stat-note">{{ __(':rate% success', ['rate' => $stats['success_rate']]) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Completed') }} · {{ __($periodLabel) }}</div>
            <div class="stat-value" style="color: var(--success)">{{ number_format($stats['paid']) }}</div>
            <div class="stat-note">{{ __('Net') }} PKR {{ number_format($stats['net'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Pending now') }}</div>
            <div class="stat-value">{{ number_format($stats['pending']) }}</div>
            <div class="stat-note">{{ __('Awaiting payment') }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Failed / expired') }} · {{ __($periodLabel) }}</div>
            <div class="stat-value" style="color: var(--danger)">{{ number_format($stats['failed'] + $stats['expired']) }}</div>
            <div class="stat-note">{{ __(':failed failed · :expired expired', ['failed' => $stats['failed'], 'expired' => $stats['expired']]) }}</div>
        </div>
    </div>

    @include('merchant.partials.charts')

    <div class="grid grid-2" style="margin-top: 1.4rem">
        <div class="card" id="credentials">
            <div class="card-head"><h2>{{ __('API credentials') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Merchant ID') }}</dt><dd class="mono">{{ $merchant->merchant_code }}</dd>
                    <dt>{{ __('API key') }}</dt><dd class="mono">{{ $merchant->api_key }}</dd>
                    <dt>{{ __('API secret') }}</dt><dd class="mono">sk_••••••••••••••••</dd>
                    <dt>{{ __('Secret created') }}</dt><dd>{{ $merchant->secret_rotated_at?->translatedFormat(__('d M Y, H:i')) ?? '—' }}</dd>
                </dl>

                @if (session('revealed_secret'))
                    <div class="alert alert--warning" style="margin-top: 1rem">
                        <strong>{{ __('Your API secret.') }}</strong> {{ __('Keep it on your server only; never put it in browser or app code.') }}
                        <div class="secret-box">{{ session('revealed_secret') }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('merchant.secret.reveal') }}" class="filters" style="margin-top: 1rem">
                    @csrf
                    <div class="form-row">
                        <label for="reveal_password">{{ __('Portal password') }}</label>
                        <input id="reveal_password" type="password" name="password" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn">{{ __('Show API secret') }}</button>
                </form>

                <details style="margin-top: 1rem">
                    <summary class="muted">{{ __('Rotate secret (if it leaked)') }}</summary>
                    <form method="POST" action="{{ route('merchant.secret.rotate') }}" style="margin-top: .75rem">
                        @csrf
                        <div class="form-row">
                            <label for="rotate_password">{{ __('Portal password') }}</label>
                            <input id="rotate_password" type="password" name="password" required autocomplete="current-password">
                        </div>
                        <div class="form-row">
                            <label class="checkbox"><input type="checkbox" name="confirm" value="1"> {{ __('The current secret stops working immediately') }}</label>
                        </div>
                        <button type="submit" class="btn btn--danger">{{ __('Rotate API secret') }}</button>
                    </form>
                </details>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Endpoints') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Base URL') }}</dt><dd class="mono">{{ url('/api/v1') }}</dd>
                    <dt>{{ __('Create payment') }}</dt><dd class="mono">POST /api/v1/payments</dd>
                    <dt>{{ __('Payment status') }}</dt><dd class="mono">GET /api/v1/payments/{payment_id}</dd>
                    <dt>{{ __('Callback URL') }}</dt><dd class="mono">{{ $merchant->callback_url ?: __('not set (send callback_url per payment)') }}</dd>
                    <dt>{{ __('Signature window') }}</dt><dd>{{ __(':seconds seconds', ['seconds' => config('gateway.signature_tolerance')]) }}</dd>
                    <dt>{{ __('QR expiry') }}</dt><dd>{{ __(':minutes minutes', ['minutes' => (int) round(app(\App\Support\Settings::class)->get('payin.expiry_seconds') / 60)]) }}</dd>
                </dl>
                <h3 style="margin-top: 1rem">{{ __('Required headers') }}</h3>
                <pre class="json">X-Api-Key: {{ $merchant->api_key }}
X-Timestamp: &lt;unix seconds&gt;
X-Signature: hex(HMAC-SHA256(secret, ts + "\n" + METHOD + "\n" + URI + "\n" + body))
Idempotency-Key: &lt;unique per order attempt&gt;   (POST only)</pre>
            </div>
        </div>
    </div>

    <div class="card" id="telegram">
        <div class="card-head"><h2>{{ __('Telegram notifications') }}</h2></div>
        <div class="card-body">
            @if ($merchant->isTelegramLinked())
                <p class="mt-0">{{ __('Connected') }} ✅ @if ($merchant->telegram_username)<span class="mono">@{{ $merchant->telegram_username }}</span>@endif · {{ __('since') }} {{ $merchant->telegram_linked_at?->timezone('Asia/Karachi')->translatedFormat(__('d M Y, H:i')) }}</p>
                <p class="muted">{{ __('You receive payment, callback and withdrawal alerts there, and can send') }} <span class="mono">/balance</span>, <span class="mono">/txns</span>, <span class="mono">/health</span>, <span class="mono">/channels</span>.</p>
                <form method="POST" action="{{ route('merchant.telegram.disconnect') }}" onsubmit="return confirm(@js(__('Disconnect Telegram? You will stop receiving notifications there.')))">
                    @csrf
                    <button type="submit" class="btn btn--danger">{{ __('Disconnect Telegram') }}</button>
                </form>
            @else
                <p class="muted mt-0">{{ __('Connect Telegram to get payment / callback / withdrawal alerts and to check your balance and transactions with simple commands — no login needed.') }}</p>
                @if (session('telegram_link'))
                    <div class="alert alert--info">
                        <strong>{{ __('Open this link in Telegram to finish connecting.') }}</strong> {{ __('It is valid for 15 minutes.') }}
                        <div style="margin-top:.6rem"><a href="{{ session('telegram_link') }}" target="_blank" rel="noopener" class="btn btn--primary">{{ __('Open Telegram') }} →</a></div>
                        <div class="mono" style="margin-top:.6rem; word-break:break-all">{{ session('telegram_link') }}</div>
                    </div>
                @else
                    <form method="POST" action="{{ route('merchant.telegram.connect') }}">
                        @csrf
                        <button type="submit" class="btn btn--primary">{{ __('Connect Telegram') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <div class="card" id="ip-allowlist">
        <div class="card-head"><h2>{{ __('API IP allowlist') }}</h2></div>
        <div class="card-body">
            <p class="muted mt-0">{{ __('Your API is locked to the IPs below (set by the gateway admin, separately for deposits and withdrawals). Your current IP is :ip — share it with the admin to get access.', ['ip' => request()->ip()]) }}</p>
            <dl class="kv">
                <dt>{{ __('Pay-In (deposit)') }}</dt>
                <dd>@if ($merchant->payinIps())<span class="mono">{{ implode(', ', $merchant->payinIps()) }}</span>@else<span class="badge badge--inactive">{{ __('Empty — pay-in API blocked') }}</span>@endif</dd>
                <dt>{{ __('Pay-Out (withdrawal)') }}</dt>
                <dd>@if ($merchant->payoutIps())<span class="mono">{{ implode(', ', $merchant->payoutIps()) }}</span>@else<span class="badge badge--inactive">{{ __('Empty — pay-out API blocked') }}</span>@endif</dd>
            </dl>
            <p class="hint">{{ __('To add or change an allowed IP, contact your gateway admin.') }}</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>{{ __('Recent payments') }}</h2>
            @if ($paymentCount > 0)
                <a href="{{ route('merchant.payments') }}" class="btn btn--sm">{{ __('View all :count', ['count' => number_format($paymentCount)]) }} →</a>
            @endif
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Transaction') }}</th><th>{{ __('Order') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Net') }}</th><th>{{ __('Status') }}</th><th>{{ __('Created') }}</th></tr></thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <a href="{{ route('merchant.payments.show', $payment->payment_id) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: .75rem">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono nowrap">{{ $payment->order_id }}</td>
                        <td class="num nowrap">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td class="num nowrap">{{ number_format($payment->net_amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span></td>
                        <td class="nowrap">{{ $payment->created_at->timezone('Asia/Karachi')->translatedFormat(__('d M, h:i A')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No payments yet.') }} <a href="{{ route('merchant.test') }}">{{ __('Run a test Pay-In') }}</a>.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
