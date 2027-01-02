<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
@php
    $pageTitle = __(html_entity_decode(trim($__env->yieldContent('title', 'Merchant portal')), ENT_QUOTES));
@endphp
    <title>{{ $pageTitle }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=36">
    @include('partials.theme-head')
</head>
<body>
@php
    $merchant = auth('merchant')->user();
    $initials = collect(explode(' ', $merchant->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');
    $item = fn (string $route, string $label, string $icon, string $pattern) => [route($route), __($label), $icon, request()->routeIs($pattern)];
    $menu = [
        [__('Transaction management'), 'transactions', [
            $item('merchant.payments', 'Payments', 'transactions', 'merchant.payments*'),
            $item('merchant.links', 'Payment links', 'qr', 'merchant.links*'),
            $item('merchant.statement', 'Statement', 'chart', 'merchant.statement*'),
        ]],
        [__('Funds'), 'wallet', [
            $item('merchant.payouts', 'Withdraw (Pay-Out)', 'payout', 'merchant.payouts'),
        ]],
        [__('Developer'), 'code', [
            $item('merchant.developer', 'API integration', 'key', 'merchant.developer'),
            $item('merchant.test', 'Test Pay-In', 'zap', 'merchant.test'),
            $item('merchant.verify', 'Verify integration', 'check', 'merchant.verify'),
        ]],
        [__('Account settings'), 'lock', [
            $item('merchant.account', 'Account & security', 'lock', 'merchant.account*'),
        ]],
    ];
    $crumbGroup = null;
    foreach ($menu as [$groupLabel, , $groupItems]) {
        foreach ($groupItems as $entry) {
            if ($entry[3]) { $crumbGroup = [$groupLabel, $entry[1], $entry[0]]; break 2; }
        }
    }
@endphp
<div class="admin merchant-panel">
    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">Z</span>
            <span class="brand-name">{{ config('app.name') }}<span class="brand-sub">{{ __('Merchant portal') }}</span></span>
            <label for="nav-toggle" class="nav-burger" aria-label="{{ __('Toggle menu') }}" role="button">☰</label>
        </div>
        <nav class="nav">
            <a href="{{ route('merchant.dashboard') }}" title="{{ __('Dashboard') }}" @class(['active' => request()->routeIs('merchant.dashboard')])>
                <x-icon name="dashboard" /> <span class="nav-label">{{ __('Dashboard') }}</span>
            </a>
            @foreach ($menu as [$groupLabel, $groupIcon, $groupItems])
                @php $groupActive = collect($groupItems)->contains(fn ($entry) => $entry[3]); @endphp
                <div @class(['nav-group', 'is-open' => $groupActive, 'has-active' => $groupActive])>
                    <button type="button" class="nav-group-title" aria-expanded="{{ $groupActive ? 'true' : 'false' }}">
                        <x-icon :name="$groupIcon" /> <span class="nav-label">{{ $groupLabel }}</span><span class="nav-arrow"></span>
                    </button>
                    <div class="nav-group-items">
                        @foreach ($groupItems as [$url, $label, $icon, $active])
                            <a href="{{ $url }}" title="{{ $label }}" @class(['active' => $active])><x-icon :name="$icon" /> <span class="nav-label">{{ $label }}</span></a>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <a href="{{ route('docs') }}" target="_blank" rel="noopener" title="{{ __('API docs') }}"><x-icon name="book" /> <span class="nav-label">{{ __('API docs') }}</span> <x-icon name="external" :size="14" class="nav-external" /></a>
        </nav>
        <div class="sidebar-foot">{{ __('Merchant ID') }} <span class="mono">{{ $merchant->merchant_code }}</span></div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button type="button" class="topbar-fold" data-fold title="{{ __('Collapse / expand menu') }}" aria-label="{{ __('Collapse / expand menu') }}">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M9 12h12M3 18h18M7 9l-3 3 3 3"/></svg>
            </button>
            <nav class="breadcrumb" aria-label="{{ __('Breadcrumb') }}">
                <a href="{{ route('merchant.dashboard') }}">{{ __('Home') }}</a>
                @if ($crumbGroup)
                    <span class="sep">/</span><span>{{ $crumbGroup[0] }}</span>
                    <span class="sep">/</span><a href="{{ $crumbGroup[2] }}">{{ $crumbGroup[1] }}</a>
                    @if ($pageTitle !== $crumbGroup[1])<span class="sep">/</span><span>{{ $pageTitle }}</span>@endif
                @endif
            </nav>
            <span class="topbar-title">{{ $pageTitle }}</span>

            <div class="topbar-user">
                <a href="{{ route('docs') }}" target="_blank" rel="noopener" class="topbar-icon" title="{{ __('API docs') }}"><x-icon name="book" :size="18" /></a>
                <button type="button" class="topbar-icon" data-fullscreen title="{{ __('Full screen') }}" aria-label="{{ __('Full screen') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
                </button>
                @include('partials.theme-toggle')
                <details class="user-menu">
                    <summary class="user-chip"><span class="avatar">{{ $initials ?: 'M' }}</span> {{ $merchant->name }} <span class="nav-arrow" style="opacity:.5"></span></summary>
                    <div class="dropdown">
                        <a href="{{ route('merchant.account') }}"><x-icon name="lock" :size="16" /> {{ __('Account & security') }}</a>
                        <a href="{{ route('merchant.developer') }}"><x-icon name="key" :size="16" /> {{ __('API integration') }}</a>
                        <hr>
                        <form method="POST" action="{{ route('merchant.logout') }}">
                            @csrf
                            <button type="submit" class="danger"><x-icon name="logout" :size="16" /> {{ __('Log out') }}</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>
        <div class="tags-view" data-tags data-home="{{ route('merchant.dashboard') }}" data-home-label="{{ __('Dashboard') }}" data-title="{{ $pageTitle }}"></div>

        <main class="content">
            @if (session('success'))
                <div class="alert alert--success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert--danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
@include('partials.panel-script', ['tagsKey' => 'zpTagsMerchant_'.app()->getLocale()])
</body>
</html>
