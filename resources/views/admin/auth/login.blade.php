<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Admin login') }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=34">
    @include('partials.theme-head')
</head>
<body>
@include('partials.theme-toggle', ['float' => true])
<div class="login-page">
    <div class="login-head">
        <div class="logo"><i>Z</i>{{ config('app.name') }}</div>
        <p>{{ __('Payment admin console') }} · {{ __('Raast QR collection and settlement') }}</p>
    </div>

    <div class="login-box">
        <div class="login-tabs"><span>{{ __('Admin sign in') }}</span></div>
        <p class="lead">{{ __('Restricted area. All sign-in attempts are logged.') }}</p>

        @if ($errors->any())
            <div class="alert alert--danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.attempt') }}">
            @csrf
            <div class="form-row">
                <label for="email" class="sr-only">{{ __('Email') }}</label>
                <div class="input-icon">
                    <x-icon name="users" :size="16" />
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="{{ __('Email') }}">
                </div>
            </div>
            <div class="form-row">
                <label for="password" class="sr-only">{{ __('Password') }}</label>
                <div class="input-icon input-icon--toggle">
                    <x-icon name="lock" :size="16" />
                    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="{{ __('Password') }}">
                    <button type="button" class="pw-toggle" data-pw-toggle="password" aria-controls="password" aria-pressed="false" aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}">
                        <x-icon name="eye" :size="18" class="pw-toggle__show" />
                        <x-icon name="eye-off" :size="18" class="pw-toggle__hide" />
                    </button>
                </div>
            </div>
            <div class="login-extra">
                <label><input type="checkbox" name="remember" value="1"> {{ __('Keep me signed in') }}</label>
            </div>
            <button type="submit" class="btn btn--primary btn--block">{{ __('Sign in') }}</button>
        </form>
    </div>

    <div class="login-foot">© {{ date('Y') }} {{ config('app.name') }}<span>|</span>{{ __('Restricted area · all sign-in attempts are logged') }}</div>
</div>
@include('partials.pw-toggle-script')
</body>
</html>
