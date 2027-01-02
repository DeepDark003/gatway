<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Google Authenticator') }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=35">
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
        <div class="login-tabs"><span>{{ __('Google Authenticator') }}</span></div>
        <p class="lead">{{ __('Open Google Authenticator on your phone and enter the 6-digit code for this account.') }}</p>

        @if ($errors->any())
            <div class="alert alert--danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('merchant.login.2fa.verify') }}">
            @csrf
            <div class="form-row">
                <label for="code" class="sr-only">{{ __('Authenticator code') }}</label>
                <input id="code" type="text" name="code" class="code-input" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="20" placeholder="000000">
            </div>
            <button type="submit" class="btn btn--primary btn--block">{{ __('Verify and sign in') }}</button>
        </form>

        <div class="login-help">
            {{ __('Lost your phone? Ask the gateway admin for a one-time code and enter it above.') }}
            <a href="{{ route('merchant.login') }}">{{ __('Back to sign in') }}</a>
        </div>
    </div>

    <div class="login-foot">© {{ date('Y') }} {{ config('app.name') }}</div>
</div>
</body>
</html>
