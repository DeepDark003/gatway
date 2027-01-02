<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Merchant login') }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=33">
    @include('partials.theme-head')
</head>
<body>
@include('partials.theme-toggle', ['float' => true])
<div class="login-page">
    <div class="login-head">
        <div class="logo"><i>Z</i>{{ config('app.name') }}</div>
        <p>{{ __('Accept Raast QR payments on your website.') }}</p>
    </div>

    <div class="login-box">
        <div class="login-tabs"><span>{{ __('Merchant login') }}</span></div>
        <p class="lead">{{ __('Enter your merchant details to sign in to your account.') }}</p>

        @if ($errors->any())
            <div class="alert alert--danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('merchant.login.attempt') }}">
            @csrf
            <div class="form-row">
                <label for="username" class="sr-only">{{ __('Merchant username') }}</label>
                <div class="input-icon">
                    <x-icon name="store" :size="16" />
                    <input id="username" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username" placeholder="{{ __('Merchant username') }}">
                </div>
            </div>
            <div class="form-row">
                <label for="password" class="sr-only">{{ __('Password') }}</label>
                <div class="input-icon input-icon--toggle">
                    <x-icon name="lock" :size="16" />
                    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="{{ __('Your portal password') }}">
                    <button type="button" class="pw-toggle" data-pw-toggle="password" aria-controls="password" aria-pressed="false" aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}">
                        <x-icon name="eye" :size="18" class="pw-toggle__show" />
                        <x-icon name="eye-off" :size="18" class="pw-toggle__hide" />
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn--primary btn--block">{{ __('Sign in') }}</button>
        </form>

        <div class="login-help">
            {{ __('No merchant account yet? Contact the gateway admin to get your username and password.') }}
            <a href="{{ route('docs') }}">{{ __('API documentation') }}</a>
        </div>
    </div>

    <div class="login-foot">© {{ date('Y') }} {{ config('app.name') }}<span>|</span>{{ __('Payments via Raast, easypaisa, JazzCash and banks') }}</div>
</div>
@include('partials.pw-toggle-script')
</body>
</html>
