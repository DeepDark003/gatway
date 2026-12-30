@extends('layouts.admin')

@section('title', 'My Profile')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ auth()->user()->name }}</h1>
            <p>{{ auth()->user()->email }}</p>
        </div>
    </div>

    <div class="card" style="max-width: 520px">
        <div class="card-head"><h2>{{ __('Change password') }}</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.profile.password') }}">
                @csrf
                @method('PUT')
                <div class="form-row">
                    <label for="current_password">{{ __('Current password') }}</label>
                    <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="form-row">
                    <label for="password">{{ __('New password') }}</label>
                    <input id="password" type="password" name="password" required autocomplete="new-password">
                    <div class="hint">{{ __('At least 10 characters with letters and numbers. Other sessions are signed out.') }}</div>
                </div>
                <div class="form-row">
                    <label for="password_confirmation">{{ __('Confirm new password') }}</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn--primary">{{ __('Update password') }}</button>
            </form>
        </div>
    </div>

    <div class="card" id="telegram" style="max-width: 520px">
        <div class="card-head"><h2>{{ __('Telegram notifications') }}</h2></div>
        <div class="card-body">
            @php $me = auth()->user(); @endphp
            @if ($me->isTelegramLinked())
                <p class="mt-0">{{ __('Connected ✅') }} @if ($me->telegram_username)<span class="mono">{{ '@'.$me->telegram_username }}</span>@endif {{ __('· since') }} {{ $me->telegram_linked_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') }}</p>
                <p class="muted">{{ __('Send') }} <span class="mono">/balance</span>, <span class="mono">/channels</span>, <span class="mono">/health</span> {{ __('to the bot.') }}</p>
                <form method="POST" action="{{ route('admin.profile.telegram.disconnect') }}" onsubmit="return confirm(@js(__('Disconnect Telegram?')))">
                    @csrf
                    <button type="submit" class="btn btn--danger">{{ __('Disconnect Telegram') }}</button>
                </form>
            @else
                <p class="muted mt-0">{{ __('Connect Telegram to get alerts and check your commission / downline with commands.') }}</p>
                @if (session('telegram_link'))
                    <div class="alert alert--info">
                        <strong>{{ __('Open this link in Telegram to finish connecting.') }}</strong> {{ __('Valid for 15 minutes.') }}
                        <div style="margin-top:.6rem"><a href="{{ session('telegram_link') }}" target="_blank" rel="noopener" class="btn btn--primary">{{ __('Open Telegram →') }}</a></div>
                        <div class="mono" style="margin-top:.6rem; word-break:break-all">{{ session('telegram_link') }}</div>
                    </div>
                @elseif (app(\App\Telegram\TelegramConfig::class)->botUsername())
                    <form method="POST" action="{{ route('admin.profile.telegram.connect') }}">
                        @csrf
                        <button type="submit" class="btn btn--primary">{{ __('Connect Telegram') }}</button>
                    </form>
                @else
                    <p class="muted">{{ __('Telegram is not set up yet. Ask the super admin to configure it in Settings → Telegram.') }}</p>
                @endif
            @endif
        </div>
    </div>
@endsection
