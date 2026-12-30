@extends('layouts.merchant')

@section('title', __('Verify integration'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Verify integration') }}</h1>
            <p>{{ __('Check that your website uses the right credentials and signs requests the way the API docs describe.') }} <a href="{{ route('docs') }}" target="_blank">{{ __('API docs') }}</a></p>
        </div>
    </div>

    <div class="card" id="credentials">
        <div class="card-head"><h2>{{ __('1. Check API key and secret') }}</h2></div>
        <div class="card-body">
            <p class="muted mt-0">{{ __('Paste the values configured in your website. They are compared on the server and never shown back.') }}</p>
            @if ($check = session('credential_check'))
                <div class="alert alert--{{ $check['key'] && $check['secret'] ? 'success' : 'danger' }}">
                    {{ __('API key') }}: <strong>{{ $check['key'] ? __('matches') : __('does not match') }}</strong> ·
                    {{ __('API secret') }}: <strong>{{ $check['secret'] ? __('matches') : __('does not match') }}</strong>
                    @unless ($check['secret'])
                        <div>{{ __('If you rotated the secret, update your website with the new one (Credentials page).') }}</div>
                    @endunless
                </div>
            @endif
            <form method="POST" action="{{ route('merchant.verify.credentials') }}">
                @csrf
                <div class="grid grid-2">
                    <div class="form-row">
                        <label for="api_key">{{ __('API key') }}</label>
                        <input id="api_key" type="text" name="api_key" required autocomplete="off" placeholder="pk_…">
                    </div>
                    <div class="form-row">
                        <label for="api_secret">{{ __('API secret') }}</label>
                        <input id="api_secret" type="password" name="api_secret" required autocomplete="off" placeholder="sk_…">
                    </div>
                </div>
                <button type="submit" class="btn btn--primary">{{ __('Check credentials') }}</button>
            </form>
        </div>
    </div>

    <div class="card" id="signature">
        <div class="card-head"><h2>{{ __('2. Check a request signature') }}</h2></div>
        <div class="card-body">
            <p class="muted mt-0">{{ __('Copy the values your code used for one request. The server rebuilds the string to sign and the expected X-Signature with your secret.') }}</p>

            @if ($sig = session('signature_check'))
                <div class="alert alert--{{ $sig['match'] ? 'success' : 'danger' }}">
                    {{ __('Signature') }} <strong>{{ $sig['match'] ? __('is correct') : __('does not match') }}</strong>.
                    @unless ($sig['fresh'])
                        {{ $sig['age'] >= 0
                            ? __('Timestamp is :age seconds old; the API only accepts ±:tolerance seconds.', ['age' => abs($sig['age']), 'tolerance' => config('gateway.signature_tolerance')])
                            : __('Timestamp is :age seconds in the future; the API only accepts ±:tolerance seconds.', ['age' => abs($sig['age']), 'tolerance' => config('gateway.signature_tolerance')]) }}
                    @endunless
                </div>
                <div class="grid grid-2">
                    <div>
                        <h3>{{ __('String to sign (⏎ = newline)') }}</h3>
                        <pre class="json">{{ str_replace("\n", "⏎\n", $sig['canonical']) }}</pre>
                    </div>
                    <div>
                        <h3>{{ __('Expected X-Signature') }}</h3>
                        <pre class="json">{{ $sig['expected'] }}</pre>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('merchant.verify.signature') }}" style="margin-top: 1rem">
                @csrf
                <div class="grid grid-3">
                    <div class="form-row">
                        <label for="sig_timestamp">X-Timestamp</label>
                        <input id="sig_timestamp" type="text" name="sig_timestamp" value="{{ old('sig_timestamp', time()) }}" required>
                    </div>
                    <div class="form-row">
                        <label for="sig_method">{{ __('Method') }}</label>
                        <select id="sig_method" name="sig_method">
                            @foreach (['POST', 'GET'] as $method)
                                <option @selected(old('sig_method', 'POST') === $method)>{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="sig_uri">{{ __('Request URI') }}</label>
                        <input id="sig_uri" type="text" name="sig_uri" value="{{ old('sig_uri', parse_url(url('/api/v1/payments'), PHP_URL_PATH)) }}" required>
                    </div>
                </div>
                <div class="form-row">
                    <label for="sig_body">{{ __('Raw request body (empty for GET)') }}</label>
                    <textarea id="sig_body" name="sig_body" rows="5" class="mono" placeholder='{"amount":1500,"order_id":"ORDER-1"}'>{{ old('sig_body') }}</textarea>
                </div>
                <div class="form-row">
                    <label for="sig_signature">{{ __('X-Signature you sent') }}</label>
                    <input id="sig_signature" type="text" name="sig_signature" value="{{ old('sig_signature') }}" required class="mono">
                </div>
                <button type="submit" class="btn btn--primary">{{ __('Check signature') }}</button>
            </form>
        </div>
    </div>

    <div class="card" id="callback">
        <div class="card-head"><h2>{{ __('3. Test your callback (sandbox)') }}</h2></div>
        <div class="card-body">
            <p class="muted mt-0">
                {{ __('Sends a signed callback to your server exactly like a real one, for a made-up payment. It carries "sandbox": true and the header X-Sandbox: true. No payment is created and your balance does not change.') }}
                <strong>{{ __('In production, your handler should never fulfil an order from a sandbox callback.') }}</strong>
            </p>

            @if ($cb = session('callback_test'))
                <div class="alert alert--{{ $cb['success'] ? 'success' : 'danger' }}">
                    @if ($cb['success'])
                        {{ __('Your server answered HTTP :code in :ms ms. The callback was accepted.', ['code' => $cb['code'], 'ms' => $cb['duration_ms']]) }}
                    @elseif ($cb['code'])
                        {{ __('Your server answered HTTP :code in :ms ms. Respond with 2xx to accept a callback.', ['code' => $cb['code'], 'ms' => $cb['duration_ms']]) }}
                    @else
                        {{ __('Could not reach your server:') }} {{ $cb['error'] }}
                    @endif
                </div>
                <div class="grid grid-2">
                    <div>
                        <h3>{{ __('Request we sent') }}</h3>
                        <pre class="json">POST {{ $cb['url'] }}
@foreach ($cb['headers'] as $name => $value){{ $name }}: {{ $value }}
@endforeach

{{ $cb['request_body'] }}</pre>
                    </div>
                    <div>
                        <h3>{{ __("Your server's response") }}</h3>
                        <pre class="json">{{ $cb['code'] ? 'HTTP '.$cb['code']."\n\n" : '' }}{{ \Illuminate\Support\Str::limit((string) ($cb['error'] ?? $cb['body'] ?? ''), 1500) }}</pre>
                    </div>
                </div>
                <p class="hint">{{ __('Check the signature like this:') }} <span class="mono">hex(HMAC-SHA256(api_secret, X-Timestamp + "." + raw_body))</span> = <span class="mono">X-Signature</span></p>
            @endif

            <form method="POST" action="{{ route('merchant.verify.callback') }}" style="margin-top: 1rem">
                @csrf
                <div class="grid grid-3">
                    <div class="form-row">
                        <label for="cb_event">{{ __('Event') }}</label>
                        <select id="cb_event" name="cb_event">
                            @foreach (['paid' => 'payment.paid', 'expired' => 'payment.expired', 'failed' => 'payment.failed'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('cb_event', 'paid') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="cb_amount">{{ __('Amount (PKR)') }}</label>
                        <input id="cb_amount" type="number" name="cb_amount" step="0.01" min="0.01" value="{{ old('cb_amount', '100.00') }}" required>
                    </div>
                    <div class="form-row">
                        <label for="cb_order_id">{{ __('Order ID (optional)') }}</label>
                        <input id="cb_order_id" type="text" name="cb_order_id" value="{{ old('cb_order_id') }}" maxlength="64" class="mono" placeholder="SANDBOX-XXXXXX">
                    </div>
                </div>
                <div class="form-row">
                    <label for="cb_url">{{ __('Callback URL') }}</label>
                    <input id="cb_url" type="url" name="cb_url" value="{{ old('cb_url') }}" maxlength="255" class="mono"
                           placeholder="{{ $merchant->callback_url ?: 'https://your-site.com/payments/callback' }}">
                    <div class="hint">
                        @if ($merchant->callback_url)
                            {{ __('Leave empty to use your default:') }} <span class="mono">{{ $merchant->callback_url }}</span>
                        @else
                            {{ __('No default callback URL is set for your account; enter one here.') }}
                        @endif
                    </div>
                </div>
                <button type="submit" class="btn btn--primary"><x-icon name="send" :size="16" /> {{ __('Send test callback') }}</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>{{ __('Common mistakes') }}</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>{{ __('Sign the exact body bytes you send (encode JSON once, sign that string, send that string).') }}</li>
                <li>{{ __('The URI is the path plus query string, not the full URL. Example:') }} <span class="mono">{{ parse_url(url('/api/v1/payments'), PHP_URL_PATH) }}</span></li>
                <li>{{ __('Method in capitals, timestamp in seconds, signature in lowercase hex.') }}</li>
                <li>{{ __('Every POST needs an Idempotency-Key; reuse it only to retry the same order.') }}</li>
                <li>{{ __('A signature can be used once; build a new one (new timestamp) for every request.') }}</li>
            </ul>
        </div>
    </div>
@endsection
