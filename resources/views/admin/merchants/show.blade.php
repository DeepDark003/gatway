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

    @php
        $me = auth()->user();
        $twoFaOn = (bool) app(\App\Support\Settings::class)->get('security.merchant_2fa');
        $canSeeTotp = $me->hasPermission('merchants.2fa_view');
    @endphp

    @if (session('new_bypass_code'))
        <div class="alert alert--warning">
            <strong>{{ __('One-time sign-in code: copy it now.') }}</strong> {{ __('It replaces the Google Authenticator code once, within 30 minutes. Only a hash is stored.') }}
            <div class="secret-box">{{ session('new_bypass_code') }}</div>
        </div>
    @endif

    <div class="grid grid-2">
        <div class="card" id="login-security">
            <div class="card-head"><h2>{{ __('Login security (Google Authenticator)') }}</h2></div>
            <div class="card-body">
                <p class="mt-0">
                    @if (! $twoFaOn)
                        <span class="badge badge--inactive">{{ __('Off for all merchants') }}</span> <span class="muted">{{ __('Settings → Security') }}</span>
                    @elseif ($merchant->two_factor_enabled)
                        <span class="badge badge--active">{{ __('Required at sign-in') }}</span>
                    @else
                        <span class="badge badge--warning">{{ __('Switched off for this merchant (password only)') }}</span>
                    @endif
                    @if ($merchant->two_factor_last_step)
                        <span class="muted">· {{ __('Used') }} {{ \Illuminate\Support\Carbon::createFromTimestamp($merchant->two_factor_last_step * 30)->diffForHumans() }}</span>
                    @else
                        <span class="muted">· {{ __('Not used yet') }}</span>
                    @endif
                </p>
                @if ($canSeeTotp && $merchant->twoFactorUri())
                    <div class="totp-card">
                        <div class="totp-qr">{!! \App\Support\Totp::qrSvg($merchant->twoFactorUri()) !!}</div>
                        <div>
                            <div class="muted">{{ __('Key (for typing in by hand)') }}</div>
                            <div class="totp-key">{{ \App\Support\Totp::formatted($merchant->two_factor_secret) }}</div>
                            <p class="hint">{{ __('The merchant scans this QR in Google Authenticator (or types the key), then signs in with the 6-digit code. Merchants cannot set this up themselves.') }}</p>
                        </div>
                    </div>
                @elseif (! $canSeeTotp)
                    <p class="muted">{{ __('You do not have permission to see the QR / key.') }}</p>
                @endif
                <div class="actions" style="margin-top: 1rem">
                    @if ($me->hasPermission('merchants.2fa_reset'))
                        <form method="POST" action="{{ route('admin.merchants.2fa.reset', $merchant) }}" class="inline-form" data-confirm="{{ __('Create a new key? The old QR stops working and the merchant is signed out.') }}">
                            @csrf
                            <button type="submit" class="btn">{{ __('Reset QR / key') }}</button>
                        </form>
                    @endif
                    @if ($me->hasPermission('merchants.2fa_toggle'))
                        <form method="POST" action="{{ route('admin.merchants.2fa.toggle', $merchant) }}" class="inline-form" data-confirm="{{ $merchant->two_factor_enabled ? __('Let this merchant sign in with the password only?') : __('Require Google Authenticator again?') }}">
                            @csrf
                            <button type="submit" class="btn {{ $merchant->two_factor_enabled ? 'btn--danger' : 'btn--primary' }}">{{ $merchant->two_factor_enabled ? __('Switch off for this merchant') : __('Switch on') }}</button>
                        </form>
                    @endif
                    @if ($me->hasPermission('merchants.2fa_bypass'))
                        <form method="POST" action="{{ route('admin.merchants.2fa.bypass', $merchant) }}" class="inline-form" data-confirm="{{ __('Create a one-time sign-in code for a merchant who lost the phone?') }}">
                            @csrf
                            <button type="submit" class="btn">{{ __('One-time bypass code') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="card" id="telegram-send">
            <div class="card-head"><h2>{{ __('Telegram group') }}</h2></div>
            <div class="card-body">
                @if ($merchant->isTelegramLinked())
                    <p class="mt-0"><span class="badge badge--active">{{ __('Linked') }}</span> <span class="mono">{{ $merchant->telegram_chat_id }}</span>{{ $merchant->telegram_username ? ' · @'.$merchant->telegram_username : '' }}</p>
                    @if ($me->hasPermission('merchants.telegram_send'))
                        <form method="POST" action="{{ route('admin.merchants.telegram.info', $merchant) }}" data-confirm="{{ __('Send these details to the merchant\'s Telegram group now?') }}">
                            @csrf
                            <p class="hint mt-0">{{ __('One click sends: merchant ID, portal login page and username, API key, endpoint and docs link.') }}</p>
                            @if ($canSeeTotp)
                                <label class="checkbox"><input type="checkbox" name="include_2fa" value="1" checked> {{ __('Google Authenticator QR + key') }}</label>
                            @endif
                            @if ($me->hasPermission('merchants.manage'))
                                <label class="checkbox"><input type="checkbox" name="include_password" value="1" @checked(! $merchant->last_login_at) @disabled(! $merchant->username)> {{ __('A new portal password (the current one stops working)') }}</label>
                                <label class="checkbox"><input type="checkbox" name="include_secret" value="1"> {{ __('A new API secret (the current one stops working)') }}</label>
                            @endif
                            <div class="actions" style="margin-top: .75rem">
                                <button type="submit" class="btn btn--primary"><x-icon name="send" :size="16" /> {{ __('Send details to Telegram') }}</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('admin.merchants.telegram.status', $merchant) }}" style="margin-top: .5rem">
                            @csrf
                            <button type="submit" class="btn">{{ __('Send status now') }}</button>
                        </form>
                    @endif
                @else
                    <p class="muted mt-0">{{ __('No Telegram group linked yet. Add the bot to the merchant\'s group, send /id there, then paste the chat id on the merchant\'s edit page.') }}</p>
                    <a href="{{ route('admin.merchants.edit', $merchant) }}" class="btn">{{ __('Link Telegram group') }}</a>
                @endif
            </div>
        </div>
    </div>

    @php($bal = $merchant->balance())
    <div class="card" id="balance">
        <div class="card-head"><h2>{{ __('Balance') }}</h2></div>
        <div class="card-body">
            <dl class="kv">
                <dt>{{ __('Available') }}</dt><dd><strong>PKR {{ number_format((float) $bal['available'], 2) }}</strong></dd>
                <dt>{{ __('Earned (paid, after fees)') }}</dt><dd>PKR {{ number_format((float) $bal['earned'], 2) }}</dd>
                <dt>{{ __('Manual adjustments') }}</dt><dd>PKR {{ number_format((float) $bal['adjustments'], 2) }}</dd>
                <dt>{{ __('Frozen (pending withdrawals)') }}</dt><dd>PKR {{ number_format((float) $bal['frozen'], 2) }}</dd>
                <dt>{{ __('Paid out') }}</dt><dd>PKR {{ number_format((float) $bal['paid_out'], 2) }}</dd>
            </dl>
            @if ($me->hasPermission('merchants.balance'))
                @php($adjMax = $me->limit('balance_adjust_max'))
                <form method="POST" action="{{ route('admin.merchants.balance', $merchant) }}" class="grid grid-2" style="margin-top: 1rem; align-items: end" data-confirm="{{ __('Change this merchant\'s balance?') }}">
                    @csrf
                    <div class="form-row">
                        <label for="adj_direction">{{ __('Add or deduct') }}</label>
                        <select id="adj_direction" name="direction">
                            <option value="add">{{ __('Add to balance') }}</option>
                            <option value="deduct">{{ __('Deduct from balance') }}</option>
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="adj_amount">{{ __('Amount (PKR)') }}</label>
                        <input id="adj_amount" type="number" name="amount" min="1" step="0.01" required @if ($adjMax !== null) max="{{ $adjMax }}" @endif>
                        @if ($adjMax !== null)<div class="hint">{{ __('Your limit: PKR :max per adjustment.', ['max' => number_format((float) $adjMax, 2)]) }}</div>@endif
                    </div>
                    <div class="form-row" style="grid-column: 1 / -1">
                        <label for="adj_reason">{{ __('Reason (kept on record, sent to the merchant)') }}</label>
                        <input id="adj_reason" type="text" name="reason" maxlength="255" required>
                    </div>
                    <div><button type="submit" class="btn btn--primary">{{ __('Save adjustment') }}</button></div>
                </form>
            @endif
            @php($adjustments = $merchant->balanceAdjustments()->with('creator:id,name')->latest('id')->limit(10)->get())
            @if ($adjustments->isNotEmpty())
                <div class="table-wrap" style="margin-top: 1rem">
                    <table>
                        <thead><tr><th>{{ __('When') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Reason') }}</th><th>{{ __('By') }}</th></tr></thead>
                        <tbody>
                        @foreach ($adjustments as $a)
                            <tr>
                                <td class="nowrap">{{ $a->created_at->format('Y-m-d H:i') }}</td>
                                <td class="num {{ $a->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $a->amount > 0 ? '+' : '' }}{{ number_format((float) $a->amount, 2) }}</td>
                                <td>{{ $a->reason }}</td>
                                <td>{{ $a->creator?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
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
