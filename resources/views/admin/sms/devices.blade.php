@extends('layouts.admin')

@section('title', 'SMS Devices')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('SMS devices') }}</h1>
            <p>{{ __('Phones running the SMS forwarder app. Every new SMS on the phone is sent to this server.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.sms.index') }}" class="btn"><x-icon name="message" :size="16" /> {{ __('SMS inbox') }}</a>
            @if ($apkAvailable)
                <a href="{{ route('admin.sms.app') }}" class="btn btn--primary"><x-icon name="download" :size="16" /> {{ __('Download Android app (APK)') }}</a>
            @endif
        </div>
    </div>

    @if (session('new_device_key'))
        <div class="alert alert--warning">
            <strong>{{ __('Setup for "') }}{{ session('new_device_name') }}{{ __('": enter these two values in the app. The key is shown only once.') }}</strong>
            <div class="grid grid-2" style="margin-top: .5rem">
                <div>{{ __('Server URL') }}<div class="secret-box">{{ url('/') }}</div></div>
                <div>{{ __('Device key') }}<div class="secret-box">{{ session('new_device_key') }}</div></div>
            </div>
        </div>
    @endif

    <div class="grid grid-2">
        <div class="card">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Device') }}</th><th>{{ __('Last seen') }}</th><th class="num">SMS</th><th>{{ __('State') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($devices as $device)
                        <tr>
                            <td>
                                <strong>{{ $device->name }}</strong>
                                <div class="muted mono" style="font-size: .75rem">{{ __('key …') }}{{ $device->key_hint }}</div>
                                <div style="font-size: .75rem">
                                    @if ($device->accounts->isNotEmpty())
                                        {{ __('Verifies:') }} {{ $device->accounts->pluck('name')->implode(', ') }}
                                    @else
                                        <span class="muted">{{ __('Not linked: verifies only unlinked accounts') }}</span>
                                    @endif
                                </div>
                                @if ($device->device_info)
                                    <div class="muted" style="font-size: .75rem">
                                        {{ collect([$device->device_info['manufacturer'] ?? null, $device->device_info['model'] ?? null])->filter()->implode(' ') }}
                                        @if (! empty($device->device_info['android'])) {{ __('· Android') }} {{ $device->device_info['android'] }} @endif
                                        @if ($device->app_version) {{ __('· app') }} {{ $device->app_version }} @endif
                                    </div>
                                @endif
                            </td>
                            <td class="nowrap">
                                {{ $device->last_seen_at?->diffForHumans() ?? __('Never') }}
                                @if ($device->last_seen_at && $device->is_active && $device->last_seen_at->lt(now()->subMinutes(15)))
                                    <span class="badge badge--warning" title="{{ __('No contact for over 15 minutes: payments on its accounts are not being auto-verified') }}">{{ __('Silent') }}</span>
                                @endif
                                @if ($device->last_ip)<div class="muted mono" style="font-size: .75rem">{{ $device->last_ip }}</div>@endif
                            </td>
                            <td class="num">{{ $device->messages_count }}</td>
                            <td><span class="badge badge--{{ $device->is_active ? 'active' : 'inactive' }}">{{ $device->is_active ? __('Active') : __('Disabled') }}</span></td>
                            <td class="text-right nowrap">
                                <form method="POST" action="{{ route('admin.sms.devices.rotate', $device) }}" class="inline-form"
                                      onsubmit="return confirm(@js(__('Generate a new key? The app stops sending until you enter the new key.')))">
                                    @csrf
                                    <button type="submit" class="btn btn--sm">{{ __('New key') }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.sms.devices.toggle', $device) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="btn btn--sm {{ $device->is_active ? 'btn--danger' : '' }}">{{ $device->is_active ? __('Disable') : __('Enable') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">{{ __('No devices yet. Add the phone that receives payment SMS.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card-head"><h2>{{ __('Auto-verification') }}</h2></div>
                <div class="card-body">
                    <p class="muted mt-0">{{ __('When a forwarded SMS says money was received and it matches exactly one pending payment of that amount, the payment is marked paid automatically and the merchant callback is sent. Two payments of the same amount at once are never auto-verified.') }}</p>
                    <form method="POST" action="{{ route('admin.sms.settings') }}">
                        @csrf
                        <div class="form-row">
                            <label class="checkbox"><input type="checkbox" name="sms_auto_verify" value="1" @checked($settings['verification.sms_auto_verify'])> {{ __('Auto-verify payments from SMS') }}</label>
                        </div>
                        <div class="form-row">
                            <label for="sms_threshold">{{ __('Match threshold (%)') }}</label>
                            <input id="sms_threshold" type="number" name="sms_threshold" min="50" max="100" value="{{ $settings['verification.sms_threshold'] }}">
                            <div class="hint">{{ __('A unique pending payment with the exact amount scores ≥ 90%. Raise this to be stricter.') }}</div>
                        </div>
                        <div class="form-row">
                            <label for="sms_senders">{{ __('Trusted senders') }}</label>
                            <textarea id="sms_senders" name="sms_senders" rows="3" class="mono" placeholder="{{ __('easypaisa JazzCash 8558') }}">{{ old('sms_senders', $settings['verification.sms_senders'] ?? '') }}</textarea>
                            <div class="hint">
                                {{ __('One per line. Only SMS from these senders can auto-verify a payment. Leave empty to trust any short code or sender ID (less safe: a promotional SMS could match).') }}
                                @if ($recentSenders->isNotEmpty())
                                    {{ __('Senders of "received" SMS in the last 30 days:') }} <span class="mono">{{ $recentSenders->implode(', ') }}</span>.
                                @endif
                            </div>
                        </div>
                        @if ($unlinkedAccounts->isNotEmpty() && $devices->isNotEmpty())
                            <div class="alert alert--warning">{{ __('Not linked to a phone yet:') }} {{ $unlinkedAccounts->implode(', ') }}{{ __('. Link each account to the phone that receives its SMS (account → Edit), so an SMS can only verify payments made to that account.') }}</div>
                        @endif
                        <button type="submit" class="btn btn--primary">{{ __('Save') }}</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><h2>{{ __('Add a device') }}</h2></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.sms.devices.store') }}">
                        @csrf
                        <div class="form-row">
                            <label for="name">{{ __('Device name') }}</label>
                            <input id="name" type="text" name="name" required maxlength="100" placeholder="{{ __('e.g. easypaisa phone (SIM 1)') }}">
                        </div>
                        <button type="submit" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('Add device & create key') }}</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><h2>{{ __('Setup on the phone') }}</h2></div>
                <div class="card-body">
                    <ol style="padding-left: 1.1rem; margin: 0">
                        <li>{{ __('Download the APK above on the phone that receives the payment SMS and install it (allow "install unknown apps" once).') }}</li>
                        <li>{{ __('Open') }} <strong>{{ __('PKPay SMS Forwarder') }}</strong>{{ __(', tap') }} <strong>{{ __('Allow SMS access') }}</strong>.</li>
                        <li>{{ __('Enter the') }} <strong>{{ __('Server URL') }}</strong> {{ __('and') }} <strong>{{ __('Device key') }}</strong>{{ __(', tap') }} <strong>{{ __('Save') }}</strong>{{ __(', then') }} <strong>{{ __('Test connection') }}</strong>.</li>
                        <li>{{ __('Tap') }} <strong>{{ __('Battery settings') }}</strong> {{ __('and allow the app to run in the background, so no SMS is missed.') }}</li>
                    </ol>
                    <p class="muted" style="margin-top: .75rem">
                        {{ __('Every new SMS (sender, full text, time, SIM) is sent over HTTPS. SMS that fail to send are kept on the phone and retried automatically. In the app you can limit forwarding to certain senders (for example only easypaisa / JazzCash), so OTPs from other apps are not forwarded.') }}
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
