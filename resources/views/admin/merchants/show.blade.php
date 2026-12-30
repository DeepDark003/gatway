@extends('layouts.admin')

@section('title', $merchant->name)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $merchant->name }}</h1>
            <p>
                <span class="mono">{{ $merchant->merchant_code }}</span> ·
                <span class="badge badge--{{ $merchant->is_active ? 'active' : 'inactive' }}">{{ $merchant->is_active ? __('Active') : __('Disabled') }}</span>
                @if ($merchant->website) · <a href="{{ $merchant->website }}" target="_blank" rel="noopener noreferrer">{{ $merchant->website }}</a>@endif
            </p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.merchants.edit', $merchant) }}" class="btn">{{ __('Edit') }}</a>
            <form method="POST" action="{{ route('admin.merchants.toggle', $merchant) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn {{ $merchant->is_active ? 'btn--danger' : 'btn--primary' }}">{{ $merchant->is_active ? __('Disable') : __('Enable') }}</button>
            </form>
        </div>
    </div>

    @if (session('new_secret'))
        <div class="alert alert--warning">
            <strong>{{ __('API secret: copy it now.') }}</strong> {{ __('It is stored encrypted and will not be shown again.') }}
            <div class="secret-box">{{ session('new_secret') }}</div>
        </div>
    @endif

    @if (session('new_portal_password'))
        <div class="alert alert--warning">
            <strong>{{ __('Portal password for "') }}{{ $merchant->username }}{{ __('": copy it now.') }}</strong> {{ __('Only a hash is stored; it will not be shown again.') }}
            <div class="secret-box">{{ session('new_portal_password') }}</div>
            {{ __('Login page:') }} <span class="mono">{{ route('merchant.login') }}</span>
        </div>
    @endif

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>{{ __('API credentials') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Merchant ID') }}</dt><dd class="mono">{{ $merchant->merchant_code }}</dd>
                    <dt>{{ __('API key') }}</dt><dd class="mono">{{ $merchant->api_key }}</dd>
                    <dt>{{ __('API secret') }}</dt><dd class="mono">{{ __('sk_••••••••••••••••') }}</dd>
                    <dt>{{ __('Secret rotated') }}</dt><dd>{{ $merchant->secret_rotated_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                    <dt>{{ __('Endpoint') }}</dt><dd class="mono">{{ url('/api/v1/payments') }}</dd>
                </dl>
                <form method="POST" action="{{ route('admin.merchants.rotate', $merchant) }}" style="margin-top: 1rem"
                      onsubmit="return confirm(@js(__('Rotate the API secret? The current secret stops working immediately.')))">
                    @csrf
                    <button type="submit" class="btn btn--danger">{{ __('Rotate secret') }}</button>
                    <a href="{{ route('docs') }}" target="_blank" class="btn">{{ __('Integration docs') }}</a>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Merchant portal login') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Status') }}</dt>
                    <dd>
                        @if ($merchant->portal_enabled && $merchant->hasPortalLogin())
                            <span class="badge badge--active">{{ __('Enabled') }}</span>
                        @else
                            <span class="badge badge--inactive">{{ __('Off') }}</span>
                        @endif
                    </dd>
                    <dt>{{ __('Username') }}</dt><dd class="mono">{{ $merchant->username ?? '—' }}</dd>
                    <dt>{{ __('Login page') }}</dt><dd class="mono">{{ route('merchant.login') }}</dd>
                    <dt>{{ __('Last login') }}</dt><dd>{{ $merchant->last_login_at?->format('Y-m-d H:i') ?? __('Never') }}{{ $merchant->last_login_ip ? ' · '.$merchant->last_login_ip : '' }}</dd>
                </dl>
                <div class="actions" style="margin-top: 1rem">
                    @if ($merchant->username)
                        <form method="POST" action="{{ route('admin.merchants.portal-password', $merchant) }}" class="inline-form"
                              onsubmit="return confirm(@js(__('Generate a new portal password? The merchant is signed out everywhere.')))">
                            @csrf
                            <button type="submit" class="btn">{{ __('Reset portal password') }}</button>
                        </form>
                    @endif
                    <a href="{{ route('admin.merchants.edit', $merchant) }}" class="btn">{{ $merchant->username ? __('Change login') : __('Create portal login') }}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
            <div class="card-head"><h2>{{ __('Settings') }}</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>{{ __('Contact') }}</dt><dd>{{ $merchant->email ?: '—' }}</dd>
                    <dt>{{ __('Callback URL') }}</dt><dd class="mono">{{ $merchant->callback_url ?: '—' }}</dd>
                    <dt>{{ __('Pay-In IP allowlist') }}</dt>
                    <dd>@if ($merchant->payinIps())<span class="mono">{{ implode(', ', $merchant->payinIps()) }}</span>@else<span class="badge badge--inactive">{{ __('Empty — pay-in API blocked') }}</span>@endif</dd>
                    <dt>{{ __('Pay-Out IP allowlist') }}</dt>
                    <dd>@if ($merchant->payoutIps())<span class="mono">{{ implode(', ', $merchant->payoutIps()) }}</span>@else<span class="badge badge--inactive">{{ __('Empty — pay-out API blocked') }}</span>@endif</dd>
                    <dt>{{ __('Fees') }}</dt>
                    <dd>
                        @if ($merchant->fee_percent !== null || $merchant->fee_fixed !== null)
                            {{ $merchant->fee_percent ?? 0 }}% + {{ $merchant->fee_fixed ?? 0 }} {{ __('(merchant specific)') }}
                        @else
                            {{ __('Global fee settings') }}
                        @endif
                    </dd>
                    <dt>{{ __('Payment accounts') }}</dt>
                    <dd>
                        @forelse ($merchant->dedicatedAccounts as $account)
                            <a href="{{ route('admin.accounts.show', $account) }}">{{ $account->name }}</a>@if ($reason = $account->maintenanceReason()) <span class="badge badge--warning">{{ $reason }}</span>@endif{{ $loop->last ? '' : ',' }}
                            @if ($loop->last)<div class="hint">{{ __('Reserved: this merchant\'s payments use only these accounts.') }}</div>@endif
                        @empty
                            {{ __('Shared pool') }} <span class="muted">{{ __('(any account not reserved for a merchant)') }}</span>
                        @endforelse
                    </dd>
                    <dt>{{ __('Created') }}</dt><dd>{{ $merchant->created_at->format('Y-m-d') }}</dd>
                </dl>
            </div>
    </div>

    @include('partials.payin-test', ['action' => route('admin.merchants.test', $merchant), 'test' => $test, 'adminLinks' => true])

    <div class="card">
        <div class="card-head">
            <h2>{{ __('Recent payments') }}</h2>
            <a href="{{ route('admin.transactions.index', ['merchant_id' => $merchant->id]) }}">{{ __('View all →') }}</a>
        </div>
        @include('admin.transactions._table', ['payments' => $payments, 'hideMerchant' => true])
    </div>
@endsection
