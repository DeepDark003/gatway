@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Settings') }}</h1>
            <p>{{ __('Changes apply to new payment requests immediately and are recorded in the audit log.') }}</p>
        </div>
    </div>

    <nav class="tabs">
        <a href="{{ route('admin.settings.edit', 'payin') }}" @class(['active' => $tab === 'payin'])>{{ __('Pay-In') }}</a>
        <a href="{{ route('admin.settings.edit', 'payout') }}" @class(['active' => $tab === 'payout'])>{{ __('Pay-Out') }}</a>
        <a href="{{ route('admin.settings.edit', 'fees') }}" @class(['active' => $tab === 'fees'])>{{ __('Fees') }}</a>
        <a href="{{ route('admin.settings.edit', 'api') }}" @class(['active' => $tab === 'api'])>API</a>
        <a href="{{ route('admin.settings.edit', 'verification') }}" @class(['active' => $tab === 'verification'])>{{ __('Verification') }}</a>
        <a href="{{ route('admin.settings.edit', 'telegram') }}" @class(['active' => $tab === 'telegram'])>{{ __('Telegram') }}</a>
        <a href="{{ route('admin.settings.edit', 'security') }}" @class(['active' => $tab === 'security'])>{{ __('Security') }}</a>
    </nav>

    <div class="card" style="max-width: 720px">
        <div class="card-body">
            @if ($tab === 'verification')
                @if (session('verifier_key'))
                    <div class="alert alert--warning">
                        <strong>{{ __('Verifier key: copy it now.') }}</strong> {{ __('Only a hash is stored; it will not be shown again.') }}
                        <div class="secret-box">{{ session('verifier_key') }}</div>
                    </div>
                @endif

                <h2>{{ __('Verification API') }}</h2>
                <p class="muted">
                    {{ __('A trusted verifier (for example a bank-notification forwarder) can confirm payments by calling') }}
                    <code>POST {{ url('/api/v1/verifications') }}</code> {{ __('with the header') }} <code>X-Verifier-Key</code>{{ __('. Payments can always be verified manually from the transaction page.') }}
                </p>
                <p>{{ __('Status:') }}
                    @if ($settings['verification.key_hash'])
                        <span class="badge badge--success">{{ __('Enabled') }}</span>
                    @else
                        <span class="badge badge--inactive">{{ __('Disabled (no key)') }}</span>
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.settings.verifier-key') }}"
                      onsubmit="return confirm(@js(__('Generate a new verifier key? The current key stops working.')))">
                    @csrf
                    <button type="submit" class="btn btn--primary">{{ $settings['verification.key_hash'] ? __('Regenerate key') : __('Generate key') }}</button>
                </form>
            @elseif ($tab === 'telegram')
                @php
                    $tg = app(\App\Telegram\TelegramConfig::class);
                    $tgConfigured = $tg->configured();
                    $tgFromDb = $tg->hasDbToken();
                    $tgUsername = $tg->botUsername();
                    $tgSecretSet = $tg->webhookSecret() !== '';
                @endphp
                <h2>{{ __('Telegram bot') }}</h2>
                <div class="alert alert--info">{{ __('New to this? Follow the') }} <a href="{{ route('admin.telegram.guide') }}">{{ __('step-by-step Telegram bot guide') }} →</a></div>
                <p class="muted">
                    {{ __('Merchants and staff connect their Telegram to get payment, callback, withdrawal and channel-maintenance alerts, and to check balance / transactions with commands (') }}<code>/balance</code>, <code>/txns</code>, <code>/health</code>, <code>/channels</code>{{ __('). Create a bot with') }} <code>@@BotFather</code>{{ __(', paste its token below, then register the webhook. The token is stored encrypted and never shown again.') }}
                </p>

                <form method="POST" action="{{ route('admin.telegram.save') }}" autocomplete="off">
                    @csrf
                    <div class="form-row">
                        <label for="bot_token">{{ __('Bot token') }} @if ($tgConfigured)<span class="badge badge--success">{{ __('Set') }}</span>@endif</label>
                        <input id="bot_token" type="password" name="bot_token" autocomplete="off"
                               placeholder="{{ $tgConfigured ? __('Leave blank to keep the current token') : '123456:ABC-DEF1234ghIkl...' }}">
                        @error('bot_token')<div class="hint" style="color:var(--danger)">{{ $message }}</div>@enderror
                        @if ($tgFromDb)
                            <label class="checkbox" style="margin-top:.4rem"><input type="checkbox" name="remove_token" value="1"> {{ __('Remove the saved token') }}</label>
                        @endif
                    </div>
                    <div class="form-row">
                        <label for="bot_username">{{ __('Bot username') }}</label>
                        <input id="bot_username" type="text" name="bot_username" value="{{ $tgUsername }}" placeholder="{{ __('YourBotName') }}">
                        <div class="hint">{{ __('Without the @@ symbol, e.g.') }} <span class="mono">{{ __('PKPayBot') }}</span>{{ __('. Used for the connect link.') }}</div>
                        @error('bot_username')<div class="hint" style="color:var(--danger)">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn--primary">{{ __('Save Telegram settings') }}</button>
                </form>

                <hr style="margin:1.4rem 0; border:none; border-top:1px solid var(--border, #e5e7eb)">

                <h3>{{ __('Webhook') }}</h3>
                <p class="muted mt-0">{{ __('Status:') }} @if ($tgSecretSet)<span class="badge badge--success">{{ __('Registered / secret set') }}</span>@else<span class="badge badge--inactive">{{ __('Not registered yet') }}</span>@endif</p>
                @if ($tgConfigured)
                    <div class="filters">
                        <form method="POST" action="{{ route('admin.telegram.webhook') }}">
                            @csrf
                            <button type="submit" class="btn btn--primary">{{ __('Register / refresh webhook') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.telegram.webhook.delete') }}"
                              onsubmit="return confirm(@js(__('Remove the webhook? The bot will stop receiving commands.')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn--danger">{{ __('Remove webhook') }}</button>
                        </form>
                    </div>
                    <p class="hint">{{ __('Registering generates a secret automatically and points Telegram at this server.') }}</p>
                @else
                    <div class="alert alert--info">{{ __('Save the bot token above first, then register the webhook.') }}</div>
                @endif
            @else
                <form method="POST" action="{{ route('admin.settings.update', $tab) }}">
                    @csrf
                    @method('PUT')

                    @if ($tab === 'payin')
                        <h2>{{ __('Pay-In settings') }}</h2>
                        <div class="form-row">
                            <label class="checkbox"><input type="checkbox" name="enabled" value="1" @checked($settings['payin.enabled'])> {{ __('Accept new payment requests') }}</label>
                        </div>
                        <div class="grid grid-2">
                            <div class="form-row">
                                <label for="min_amount">{{ __('Minimum amount (') }}{{ $settings['payin.currency'] }})</label>
                                <input id="min_amount" type="number" step="0.01" name="min_amount" value="{{ old('min_amount', $settings['payin.min_amount']) }}" required>
                            </div>
                            <div class="form-row">
                                <label for="max_amount">{{ __('Maximum amount (') }}{{ $settings['payin.currency'] }})</label>
                                <input id="max_amount" type="number" step="0.01" name="max_amount" value="{{ old('max_amount', $settings['payin.max_amount']) }}" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <label for="expiry_seconds">{{ __('QR expiry (seconds)') }}</label>
                            <input id="expiry_seconds" type="number" name="expiry_seconds" min="60" max="3600" value="{{ old('expiry_seconds', $settings['payin.expiry_seconds']) }}" required>
                            <div class="hint">{{ __('Default 300 seconds (5 minutes). After expiry the QR is disabled and the payment is marked expired.') }}</div>
                        </div>
                        <div class="form-row">
                            <label for="routing_strategy">{{ __('Account routing') }}</label>
                            <select id="routing_strategy" name="routing_strategy">
                                @foreach ($strategies as $key => $label)
                                    <option value="{{ $key }}" @selected($settings['payin.routing_strategy'] === $key)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                            <div class="hint">{{ __('Accounts that already have an open payment for the same amount are skipped when possible, so incoming credits match exactly one payment.') }}</div>
                        </div>
                    @elseif ($tab === 'payout')
                        <h2>{{ __('Pay-Out settings') }}</h2>
                        <div class="alert alert--info">{{ __('Payouts are processed manually for now. These limits apply to the payout module.') }}</div>
                        <div class="form-row">
                            <label class="checkbox"><input type="checkbox" name="enabled" value="1" @checked($settings['payout.enabled'])> {{ __('Enable payouts') }}</label>
                        </div>
                        <div class="grid grid-2">
                            <div class="form-row">
                                <label for="min_amount">{{ __('Minimum payout') }}</label>
                                <input id="min_amount" type="number" step="0.01" name="min_amount" value="{{ old('min_amount', $settings['payout.min_amount']) }}" required>
                            </div>
                            <div class="form-row">
                                <label for="max_amount">{{ __('Maximum payout') }}</label>
                                <input id="max_amount" type="number" step="0.01" name="max_amount" value="{{ old('max_amount', $settings['payout.max_amount']) }}" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <label for="daily_limit">{{ __('Daily payout limit') }}</label>
                            <input id="daily_limit" type="number" step="0.01" name="daily_limit" value="{{ old('daily_limit', $settings['payout.daily_limit']) }}" required>
                            <div class="hint">{{ __('Per merchant, per day (Pakistan time): pending and paid withdrawals together. 0 = no daily limit.') }}</div>
                        </div>
                    @elseif ($tab === 'fees')
                        <h2>{{ __('Fee settings') }}</h2>
                        <p class="muted">{{ __('Global fees. A merchant with its own fee values overrides these.') }}</p>
                        <h3>{{ __('Pay-In fee') }}</h3>
                        <div class="grid grid-2">
                            <div class="form-row">
                                <label for="payin_percent">{{ __('Percent (%)') }}</label>
                                <input id="payin_percent" type="number" step="0.01" min="0" max="100" name="payin_percent" value="{{ old('payin_percent', $settings['fees.payin_percent']) }}" required>
                            </div>
                            <div class="form-row">
                                <label for="payin_fixed">{{ __('Fixed amount') }}</label>
                                <input id="payin_fixed" type="number" step="0.01" min="0" name="payin_fixed" value="{{ old('payin_fixed', $settings['fees.payin_fixed']) }}" required>
                            </div>
                        </div>
                        <h3>{{ __('Pay-Out fee') }}</h3>
                        <div class="grid grid-2">
                            <div class="form-row">
                                <label for="payout_percent">{{ __('Percent (%)') }}</label>
                                <input id="payout_percent" type="number" step="0.01" min="0" max="100" name="payout_percent" value="{{ old('payout_percent', $settings['fees.payout_percent']) }}" required>
                            </div>
                            <div class="form-row">
                                <label for="payout_fixed">{{ __('Fixed amount') }}</label>
                                <input id="payout_fixed" type="number" step="0.01" min="0" name="payout_fixed" value="{{ old('payout_fixed', $settings['fees.payout_fixed']) }}" required>
                            </div>
                        </div>
                    @elseif ($tab === 'api')
                        <h2>{{ __('API settings') }}</h2>
                        <div class="form-row">
                            <label for="rate_limit">{{ __('Rate limit (requests per minute per API key)') }}</label>
                            <input id="rate_limit" type="number" min="1" max="10000" name="rate_limit" value="{{ old('rate_limit', $settings['api.rate_limit']) }}" required>
                        </div>
                        <p class="muted">
                            {{ __('Signature window:') }} {{ config('gateway.signature_tolerance') }} {{ __('seconds (') }}<code>GATEWAY_SIGNATURE_TOLERANCE</code>{{ __('). Each signature is accepted only once.') }}
                        </p>
                    @elseif ($tab === 'security')
                        <h2>{{ __('Merchant sign-in') }}</h2>
                        <div class="form-row">
                            <input type="hidden" name="merchant_2fa" value="0">
                            <label class="checkbox"><input type="checkbox" name="merchant_2fa" value="1" @checked(old('merchant_2fa', $settings['security.merchant_2fa']))> {{ __('Merchants must enter a Google Authenticator code to sign in') }}</label>
                            <div class="hint">{{ __('Each merchant gets its own QR / key when it is created (Merchant → Login security). Merchants cannot set it up themselves. Staff with the right permission can reset it, switch it off for one merchant, or issue a one-time bypass code.') }}</div>
                        </div>
                        <h2>{{ __('Staff approvals') }}</h2>
                        <div class="form-row">
                            <label for="admin_contact">{{ __('Admin contact on Telegram (username)') }}</label>
                            <input id="admin_contact" type="text" name="admin_contact" maxlength="64" value="{{ old('admin_contact', $settings['staff.admin_contact']) }}" placeholder="@zpay_admin">
                            <div class="hint">{{ __('Shown to staff who hit a limit (e.g. the same bank again). A role can set its own contact in Roles & limits.') }}</div>
                        </div>
                    @endif

                    <button type="submit" class="btn btn--primary">{{ __('Save settings') }}</button>
                </form>
            @endif
        </div>
    </div>
@endsection
