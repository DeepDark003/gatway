<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
@php
    // Views give their title in English or already translated; __() handles both.
    $pageTitle = __(html_entity_decode(trim($__env->yieldContent('title', 'Admin')), ENT_QUOTES));
@endphp
    <title>{{ $pageTitle }} · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=34">
    @include('partials.theme-head')
</head>
<body>
@php
    $admin = auth()->user();
    $initials = collect(explode(' ', $admin->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');
    $tab = request()->route('tab');
    $can = fn (string $p) => $admin->hasPermission($p);
    $pendingPayouts = $can('payouts.view') ? \App\Support\DataScope::for($admin)->payouts(\App\Models\Payout::query())->where('status', 'pending')->count() : 0;
    $pendingRequests = $can('requests.review') ? \App\Models\MerchantRequest::query()->where('status', 'pending')->count() : 0;
    $pendingAccounts = $can('accounts.approve') ? \App\Models\PaymentAccount::query()->where('approval_status', 'pending')->count() : 0;

    // Side menu: [label, icon, items]; item = [url, label, icon, active, allowed, badge].
    $item = fn (string $route, string $label, string $icon, string $pattern, ?string $perm = null, $badge = null, array $params = []) => [
        route($route, $params), __($label), $icon, request()->routeIs($pattern), ! $perm || $can($perm), $badge ?: null,
    ];
    $settingsItem = fn (string $key, string $label, string $icon) => [
        route('admin.settings.edit', $key), __($label), $icon, request()->routeIs('admin.settings.*') && ($tab ?? 'payin') === $key, $can('settings.manage'), null,
    ];
    $menu = [
        [__('Finance'), 'transactions', [
            $item('admin.transactions.index', 'Transactions', 'transactions', 'admin.transactions.*', 'transactions.view'),
            $item('admin.payouts.index', 'Payouts', 'payout', 'admin.payouts.*', 'payouts.view', $pendingPayouts),
            $item('admin.settlements.index', 'Settlements', 'percent', 'admin.settlements.*', 'settlements.view'),
            $item('admin.reports', 'Reports', 'chart', 'admin.reports', 'reports.view'),
        ]],
        [__('Merchant management'), 'store', [
            $item('admin.merchants.index', 'Merchants & API Keys', 'store', 'admin.merchants.*', 'merchants.view'),
            $item('admin.downline.index', 'Downline', 'users', 'admin.downline.*', 'downline.view'),
            [route('admin.requests.index'), __('Account Requests'), 'clipboard', request()->routeIs('admin.requests.*'), $can('requests.submit') || $can('requests.review'), $pendingRequests ?: null],
        ]],
        [__('Collection setup'), 'qr', [
            $item('admin.accounts.index', 'Payment Accounts', 'qr', 'admin.accounts.*', 'accounts.view'),
            $item('admin.checkout.edit', 'Checkout Page', 'wallet', 'admin.checkout.*', 'checkout.manage'),
        ]],
        [__('SMS forwarder'), 'message', [
            $item('admin.sms.index', 'SMS Inbox', 'message', 'admin.sms.index', 'sms.view'),
            $item('admin.sms.devices', 'SMS Devices', 'phone', 'admin.sms.devices', 'sms.view'),
        ]],
        [__('System settings'), 'code', [
            $settingsItem('payin', 'Pay-In', 'payin'),
            $settingsItem('payout', 'Pay-Out', 'payout'),
            $settingsItem('fees', 'Fees', 'percent'),
            $settingsItem('api', 'API', 'code'),
            $settingsItem('verification', 'Verification', 'shield'),
            $settingsItem('telegram', 'Telegram', 'send'),
            $item('admin.telegram.campaigns', 'Telegram campaigns', 'send', 'admin.telegram.campaigns*', 'telegram.broadcast'),
            $item('admin.telegram.guide', 'Telegram bot guide', 'book', 'admin.telegram.guide', 'settings.manage'),
        ]],
        [__('Logs'), 'list', [
            $item('admin.logs.events', 'Transaction Logs', 'list', 'admin.logs.events', 'logs.view'),
            $item('admin.logs.callbacks', 'Callback Logs', 'send', 'admin.logs.callbacks', 'logs.view'),
            $item('admin.logs.audit', 'Audit Log', 'clipboard', 'admin.logs.audit', 'logs.view'),
        ]],
        [__('Staff management'), 'users', [
            [route('admin.admins.index'), __('Staff'), 'users', request()->routeIs('admin.admins.*'), $admin->isSuperAdmin(), null],
            [route('admin.roles.index'), __('Roles & limits'), 'shield', request()->routeIs('admin.roles.*') && ! request()->routeIs('admin.roles.matrix'), $admin->isSuperAdmin(), null],
            [route('admin.roles.matrix'), __('Permissions overview'), 'check', request()->routeIs('admin.roles.matrix'), $admin->isSuperAdmin(), null],
            [route('admin.proposals.edit'), __('Public roles page'), 'external', request()->routeIs('admin.proposals.*'), $admin->isSuperAdmin(), null],
            [route('admin.staff-activity.index'), __('Staff Activity'), 'activity', request()->routeIs('admin.staff-activity.*'), $admin->isSuperAdmin(), null],
        ]],
    ];

    // Breadcrumb: the menu group and page the current route belongs to.
    $crumbGroup = null;
    foreach ($menu as [$groupLabel, , $groupItems]) {
        foreach ($groupItems as $entry) {
            if ($entry[3] && $entry[4]) { $crumbGroup = [$groupLabel, $entry[1], $entry[0]]; break 2; }
        }
    }
    $alerts = $pendingPayouts + $pendingRequests + $pendingAccounts;
@endphp
<div class="admin">
    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">Z</span>
            <span class="brand-name">{{ config('app.name') }}<span class="brand-sub">{{ __('Payment admin console') }}</span></span>
            <label for="nav-toggle" class="nav-burger" aria-label="{{ __('Toggle menu') }}" role="button">☰</label>
        </div>

        <nav class="nav">
            <a href="{{ route('admin.dashboard') }}" title="{{ __('Dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>
                <x-icon name="dashboard" /> <span class="nav-label">{{ __('Dashboard') }}</span>
            </a>

            @foreach ($menu as [$groupLabel, $groupIcon, $groupItems])
                @php
                    $visible = array_filter($groupItems, fn ($entry) => $entry[4]);
                    $groupActive = collect($visible)->contains(fn ($entry) => $entry[3]);
                    $groupBadge = collect($visible)->sum(fn ($entry) => (int) $entry[5]);
                @endphp
                @continue(! $visible)
                <div @class(['nav-group', 'is-open' => $groupActive, 'has-active' => $groupActive]) data-group="{{ $loop->index }}">
                    <button type="button" class="nav-group-title" aria-expanded="{{ $groupActive ? 'true' : 'false' }}">
                        <x-icon :name="$groupIcon" /> <span class="nav-label">{{ $groupLabel }}</span>
                        @if ($groupBadge && ! $groupActive)<span class="nav-badge">{{ $groupBadge }}</span>@endif
                        <span class="nav-arrow"></span>
                    </button>
                    <div class="nav-group-items">
                        @foreach ($visible as [$url, $label, $icon, $active, , $badge])
                            <a href="{{ $url }}" title="{{ $label }}" @class(['active' => $active])>
                                <x-icon :name="$icon" /> <span class="nav-label">{{ $label }}</span>
                                @if ($badge)<span class="nav-badge">{{ $badge }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <a href="{{ route('docs') }}" target="_blank" rel="noopener" title="{{ __('API Docs') }}"><x-icon name="book" /> <span class="nav-label">{{ __('API Docs') }}</span> <x-icon name="external" :size="14" class="nav-external" /></a>
        </nav>
        <div class="sidebar-foot">© {{ now()->year }} {{ config('app.name') }} · v3.0</div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button type="button" class="topbar-fold" data-fold title="{{ __('Collapse / expand menu') }}" aria-label="{{ __('Collapse / expand menu') }}">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M9 12h12M3 18h18M7 9l-3 3 3 3"/></svg>
            </button>
            <nav class="breadcrumb" aria-label="{{ __('Breadcrumb') }}">
                <a href="{{ route('admin.dashboard') }}">{{ __('Home') }}</a>
                @if ($crumbGroup)
                    <span class="sep">/</span><span>{{ $crumbGroup[0] }}</span>
                    <span class="sep">/</span><a href="{{ $crumbGroup[2] }}">{{ $crumbGroup[1] }}</a>
                    @if ($pageTitle !== $crumbGroup[1])<span class="sep">/</span><span>{{ $pageTitle }}</span>@endif
                @elseif (! request()->routeIs('admin.dashboard'))
                    <span class="sep">/</span><span>{{ $pageTitle }}</span>
                @endif
            </nav>
            <span class="topbar-title">{{ $pageTitle }}</span>

            <div class="topbar-user">
                @if (! $admin->isSuperAdmin() && ($adminContact = $admin->adminContact()))
                    <a href="https://t.me/{{ $adminContact }}" target="_blank" rel="noopener" class="topbar-contact" title="{{ __('Need approval or a higher limit? Message your admin on Telegram.') }}"><x-icon name="send" :size="14" /> {{ __('Admin') }}: {{ '@'.$adminContact }}</a>
                @endif
                <a href="{{ route('docs') }}" target="_blank" rel="noopener" class="topbar-icon" title="{{ __('API Docs') }}"><x-icon name="book" :size="18" /></a>
                @if ($alerts)
                    <a href="{{ $pendingPayouts ? route('admin.payouts.index') : ($pendingRequests ? route('admin.requests.index') : route('admin.accounts.index')) }}" class="topbar-icon" title="{{ __('Pending items') }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                        <span class="dot">{{ $alerts }}</span>
                    </a>
                @endif
                <button type="button" class="topbar-icon" data-fullscreen title="{{ __('Full screen') }}" aria-label="{{ __('Full screen') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
                </button>
                @include('partials.theme-toggle')
                <details class="user-menu">
                    <summary class="user-chip"><span class="avatar">{{ $initials ?: 'A' }}</span> {{ $admin->name }} <span class="nav-arrow" style="opacity:.5"></span></summary>
                    <div class="dropdown">
                        <a href="{{ route('admin.profile.edit') }}"><x-icon name="users" :size="16" /> {{ __('My profile') }}</a>
                        <hr>
                        <form method="POST" action="{{ route('admin.logout') }}">
                            @csrf
                            <button type="submit" class="danger"><x-icon name="logout" :size="16" /> {{ __('Log out') }}</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>
        <div class="tags-view" data-tags data-home="{{ route('admin.dashboard') }}" data-home-label="{{ __('Dashboard') }}" data-title="{{ $pageTitle }}"></div>

        <main class="content">
            @if (session('success'))
                <div class="alert alert--success">{{ session('success') }}</div>
            @endif
            @if (session('warning'))
                <div class="alert alert--warning">{{ session('warning') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert--danger">
                    {{ __('Please fix the following:') }}
                    <ul>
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
<script>
    // <form data-confirm="..."> asks before submitting. The message is read as
    // plain text from the attribute, so stored values can never run as script.
    document.addEventListener('submit', function (e) {
        var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
</script>
@include('partials.panel-script', ['tagsKey' => 'zpTagsAdmin_'.app()->getLocale()])
</body>
</html>
