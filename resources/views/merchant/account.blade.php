@extends('layouts.merchant')

@section('title', __('Account & security'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Account & security') }}</h1>
            <p>{{ __('Your portal login.') }}</p>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>{{ __('Account') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Merchant') }}</dt><dd>{{ $merchant->name }}</dd>
                    <dt>{{ __('Merchant ID') }}</dt><dd class="mono">{{ $merchant->merchant_code }}</dd>
                    <dt>{{ __('Username') }}</dt><dd class="mono">{{ $merchant->username }}</dd>
                    <dt>{{ __('Last sign-in') }}</dt><dd>{{ $merchant->last_login_at?->timezone('Asia/Karachi')->translatedFormat(__('d M Y, h:i A')) ?? '—' }}</dd>
                </dl>
                <p class="hint">{{ __('To change your business name, callback URL or allowed IPs, contact the gateway admin.') }}</p>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Change password') }}</h2></div>
            <div class="card-body">
                <form method="POST" action="{{ route('merchant.account.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row">
                        <label for="current_password">{{ __('Current password') }}</label>
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="form-row">
                        <label for="password">{{ __('New password') }}</label>
                        <input id="password" type="password" name="password" required autocomplete="new-password">
                        <div class="hint">{{ __('At least 10 characters with letters and numbers.') }}</div>
                    </div>
                    <div class="form-row">
                        <label for="password_confirmation">{{ __('Confirm new password') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>
                    <p class="hint mt-0">{{ __('Every other device signed in to this portal is signed out.') }}</p>
                    <button type="submit" class="btn btn--primary">{{ __('Change password') }}</button>
                </form>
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

@endsection
