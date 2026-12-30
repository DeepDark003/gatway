@extends('layouts.merchant')

@section('title', __('API integration'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('API integration') }}</h1>
            <p>{{ __('Merchant ID') }} <span class="mono">{{ $merchant->merchant_code }}</span> · {{ __('Credentials, endpoints and allowed IPs for your server.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.verify') }}" class="btn"><x-icon name="check" :size="16" /> {{ __('Verify integration') }}</a>
            <a href="{{ route('docs') }}" target="_blank" rel="noopener" class="btn btn--primary"><x-icon name="book" :size="16" /> {{ __('API docs') }}</a>
        </div>
    </div>

    <div class="grid grid-2" >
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

@endsection
