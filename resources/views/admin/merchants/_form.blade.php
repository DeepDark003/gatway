@csrf
<div class="grid grid-2">
    <div class="form-row">
        <label for="name">{{ __('Merchant name') }}</label>
        <input id="name" type="text" name="name" value="{{ old('name', $merchant->name) }}" required maxlength="100">
        <div class="hint">{{ __('Shown to customers on the checkout page.') }}</div>
    </div>
    <div class="form-row">
        <label for="email">{{ __('Contact email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $merchant->email) }}" maxlength="150">
    </div>
</div>

<div class="form-row">
    <label for="website">{{ __('Website') }}</label>
    <input id="website" type="url" name="website" value="{{ old('website', $merchant->website) }}" placeholder="{{ __('https://shop.example.com') }}">
</div>

<div class="form-row">
    <label for="callback_url">{{ __('Default callback URL') }}</label>
    <input id="callback_url" type="url" name="callback_url" value="{{ old('callback_url', $merchant->callback_url) }}" placeholder="{{ __('https://shop.example.com/payments/callback') }}">
    <div class="hint">{{ __('Signed status updates are POSTed here. A callback_url sent with a payment request overrides it.') }}</div>
</div>

<fieldset class="fieldset">
    <legend>{{ __('API IP allowlist') }}</legend>
    <div class="alert alert--warning mt-0">{{ __('Strict mode: a side with an') }} <strong>{{ __('empty') }}</strong> {{ __('list is blocked. Add at least one IP or CIDR per side, or that side\'s public API stays off (the admin/portal test Pay-In is server-side and keeps working). One entry per line — IPv4, IPv6 or CIDR (e.g.') }} <span class="mono">203.0.113.0/24</span>).</div>
    <div class="grid grid-2">
        <div class="form-row">
            <label for="payin_ip_allowlist">{{ __('Pay-In (deposit) IPs') }}</label>
            <textarea id="payin_ip_allowlist" name="payin_ip_allowlist" rows="4" class="mono" placeholder="203.0.113.10&#10;203.0.113.0/24">{{ old('payin_ip_allowlist', $merchant->payin_ip_allowlist) }}</textarea>
            <div class="hint">{{ __('May call') }} <span class="mono">{{ __('POST /payments') }}</span> {{ __('and') }} <span class="mono">{{ __('GET /payments/{id}') }}</span>.</div>
        </div>
        <div class="form-row">
            <label for="payout_ip_allowlist">{{ __('Pay-Out (withdrawal) IPs') }}</label>
            <textarea id="payout_ip_allowlist" name="payout_ip_allowlist" rows="4" class="mono" placeholder="203.0.113.10">{{ old('payout_ip_allowlist', $merchant->payout_ip_allowlist) }}</textarea>
            <div class="hint">{{ __('May call the') }} <span class="mono">/payouts</span> {{ __('endpoints. Balance works from either list.') }}</div>
        </div>
    </div>
</fieldset>

<div class="grid grid-2">
    <div class="form-row">
        <label for="fee_percent">{{ __('Fee % (optional)') }}</label>
        <input id="fee_percent" type="number" name="fee_percent" value="{{ old('fee_percent', $merchant->fee_percent) }}" min="0" max="100" step="0.01">
    </div>
    <div class="form-row">
        <label for="fee_fixed">{{ __('Fixed fee (optional)') }}</label>
        <input id="fee_fixed" type="number" name="fee_fixed" value="{{ old('fee_fixed', $merchant->fee_fixed) }}" min="0" step="0.01">
    </div>
</div>
<p class="hint mt-0">{{ __('Leave both fee fields empty to use the global fee settings.') }}</p>

<div class="form-row">
    <label class="checkbox"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $merchant->is_active))> {{ __('Active (API key accepted)') }}</label>
</div>

<fieldset class="fieldset" id="payment-accounts">
    <legend>{{ __('Payment accounts') }}</legend>
    <p class="hint mt-0">
        {{ __('Nothing ticked = the') }} <strong>{{ __('shared pool') }}</strong>{{ __(': payments go to any account that is not reserved, picked by the routing strategy in') }} <a href="{{ route('admin.settings.edit', 'payin') }}">{{ __('Settings → Pay-In') }}</a>{{ __('. Tick one or more accounts to') }} <strong>{{ __('reserve') }}</strong> {{ __('them: this merchant\'s payments then go') }} <strong>{{ __('only') }}</strong> {{ __('to these accounts, and no other merchant\'s payments use them. If all of them are off, in maintenance or over their limit, this merchant\'s payments are refused (no fallback to the shared pool).') }}
    </p>
    <input type="hidden" name="dedicated_accounts_sent" value="1">
    @php
        $ticked = old('dedicated_accounts_sent')
            ? old('dedicated_accounts', [])
            : ($merchant->exists ? $merchant->dedicatedAccounts()->pluck('id')->all() : []);
        $ticked = array_map('intval', (array) $ticked);
    @endphp
    @forelse (($paymentAccounts ?? []) as $account)
        @php
            $reservedForOther = $account->merchant_id && $account->merchant_id !== $merchant->id;
        @endphp
        <label class="checkbox" style="margin-bottom: .45rem{{ $reservedForOther ? '; opacity: .6' : '' }}">
            <input type="checkbox" name="dedicated_accounts[]" value="{{ $account->id }}" @checked(in_array($account->id, $ticked, true)) @disabled($reservedForOther)>
            <span>
                <strong>{{ $account->name }}</strong>
                <span class="muted">{{ $account->channel ? '· '.$account->channel : '' }} · {{ $account->providerName() }}</span>
                @if ($reason = $account->maintenanceReason())
                    <span class="badge badge--warning">{{ $reason }}</span>
                @endif
                @if ($reservedForOther)
                    <span class="badge badge--inactive">{{ __('Reserved for') }} {{ $account->merchant?->name ?? __('another merchant') }}</span>
                @endif
            </span>
        </label>
    @empty
        <p class="muted mb-0">{{ __('No payment accounts yet.') }} <a href="{{ route('admin.accounts.index') }}">{{ __('Add one') }}</a> first.</p>
    @endforelse
    @error('dedicated_accounts')<div class="field-error">{{ $message }}</div>@enderror
</fieldset>

<fieldset class="fieldset">
    <legend>{{ __('Merchant portal login') }}</legend>
    <p class="hint mt-0">{{ __('The merchant signs in at') }} <span class="mono">{{ route('merchant.login') }}</span> {{ __('to see its Merchant ID and API credentials, check its integration and run a test Pay-In.') }}</p>

    <div class="form-row">
        <label class="checkbox"><input type="checkbox" name="portal_enabled" value="1" @checked(old('portal_enabled', $merchant->portal_enabled))> {{ __('Portal login enabled') }}</label>
    </div>

    <div class="grid grid-2">
        <div class="form-row">
            <label for="username">{{ __('Username') }}</label>
            <input id="username" type="text" name="username" value="{{ old('username', $merchant->username) }}" maxlength="50" autocomplete="off" placeholder="{{ __('e.g. demostore') }}">
            <div class="hint">{{ __('Letters, digits, . _ - (3-50 characters).') }}</div>
        </div>
        <div class="form-row">
            <label for="portal_password">{{ __('Password') }}</label>
            <input id="portal_password" type="password" name="portal_password" autocomplete="new-password">
            <div class="hint">
                @if ($merchant->exists && $merchant->password)
                    {{ __('Leave empty to keep the current password.') }}
                @else
                    {{ __('Leave empty to generate one (shown once).') }}
                @endif
                {{ __('Min 10 characters with letters and numbers.') }}
            </div>
        </div>
    </div>
</fieldset>

<fieldset class="fieldset">
    <legend>{{ __('Telegram notifications (optional)') }}</legend>
    @if (! ($telegramConfigured ?? false))
        <p class="hint mt-0">{{ __('The Telegram bot is not set up yet. Configure it in') }}
            <a href="{{ route('admin.settings.edit', 'telegram') }}">{{ __('Settings → Telegram') }}</a> {{ __('to attach a group here.') }}</p>
    @else
        @php
            $currentChat = (string) old('telegram_chat', $merchant->telegram_chat_id);
            $knownIds = collect($telegramChats ?? [])->map(fn ($c) => (string) $c->chat_id)->all();
            $showCurrentOption = $currentChat !== '' && ! in_array($currentChat, $knownIds, true);
            $connectedMeta = $merchant->isTelegramLinked()
                ? 'Connected'
                    .($merchant->telegram_linked_at ? ' '.$merchant->telegram_linked_at->timezone('Asia/Karachi')->format('Y-m-d H:i') : '')
                    .($merchant->telegram_username ? ' · @'.$merchant->telegram_username : '')
                    .'. Choose "Not connected" to disconnect.'
                : null;
        @endphp
        <p class="hint mt-0">{{ __('Attach a Telegram group/channel so this merchant\'s payment, callback and withdrawal alerts post there. Add the bot to the group (as') }} <strong>{{ __('admin') }}</strong> {{ __('for a channel) and send any message there once — it then appears in the list below. Optional: leave “Not connected”.') }}</p>
        <div class="form-row">
            <label for="telegram_chat">{{ __('Telegram group / channel') }}</label>
            <select id="telegram_chat" name="telegram_chat">
                <option value="">{{ __('— Not connected —') }}</option>
                @foreach (($telegramChats ?? []) as $chat)
                    <option value="{{ $chat->chat_id }}" @selected($currentChat === (string) $chat->chat_id)>{{ $chat->title ?: $chat->chat_id }} ({{ $chat->type }})</option>
                @endforeach
                @if ($showCurrentOption)
                    <option value="{{ $currentChat }}" selected>{{ __('Currently connected (') }}{{ $merchant->telegram_chat_type ?: 'chat' }})</option>
                @endif
            </select>
            @if ($connectedMeta)
                <div class="hint">{{ $connectedMeta }}</div>
            @endif
        </div>
        <div class="form-row">
            <label for="telegram_chat_manual">{{ __('…or enter a username / chat id') }}</label>
            <input id="telegram_chat_manual" type="text" name="telegram_chat_manual" value="{{ old('telegram_chat_manual') }}" placeholder="{{ __('@mygroup or -1001234567890') }}">
            <div class="hint">{{ __('Optional. Overrides the list above. The bot must already be in that chat.') }}</div>
        </div>
    @endif
</fieldset>
