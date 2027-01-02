@extends('layouts.admin')

@section('title', 'Add Payment Account')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Add payment account') }}</h1>
            <p>{{ __('Upload the authorized QR (read automatically), paste its text, or add a Raast account by IBAN.') }}</p>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-body">
                @if ($limits->limited())
                    @php($maxAcc = $limits->maxAccounts())
                    @php($usedAcc = $limits->used())
                    @php($contact = auth()->user()->adminContact())
                    <div class="limit-box">
                        <h3>{{ __('Your account limits') }}</h3>
                        @if ($maxAcc !== null)
                            <div>{{ __('Accounts added: :used of :max', ['used' => $usedAcc, 'max' => $maxAcc]) }}</div>
                            <div class="limit-meter {{ $usedAcc >= $maxAcc ? 'is-full' : '' }}"><span style="width: {{ $maxAcc > 0 ? min(100, round($usedAcc / $maxAcc * 100)) : 100 }}%"></span></div>
                        @endif
                        @if ($limits->maxPerBank() !== null)
                            <div>{{ trans_choice('Up to :n account per bank / wallet.|Up to :n accounts per bank / wallet.', $limits->maxPerBank(), ['n' => $limits->maxPerBank()]) }}
                                @if ($limits->bankNamesUsed()) {{ __('Already used:') }} <strong>{{ implode(', ', $limits->bankNamesUsed()) }}</strong>@endif
                            </div>
                        @endif
                        <div class="hint">{{ __('Going over a limit saves the account as "waiting for admin approval"; it cannot receive payments until an admin approves it.') }}
                            @if ($contact) {{ __('Admin on Telegram:') }} <a href="https://t.me/{{ $contact }}" target="_blank" rel="noopener">{{ '@'.$contact }}</a>@endif
                        </div>
                    </div>
                @endif
                <form method="POST" action="{{ route('admin.accounts.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="form-row">
                        <label for="name">{{ __('Account name') }}</label>
                        <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="{{ __('e.g. Main shop account') }}">
                        <div class="hint">{{ __('Internal label, never shown to customers.') }}</div>
                    </div>

                    <div class="form-row">
                        <label for="channel">{{ __('Channel (payment method / company)') }}</label>
                        <input id="channel" type="text" name="channel" value="{{ old('channel') }}" maxlength="50" @required($limits->limited()) list="channel-list" placeholder="{{ __('e.g. easypaisa, JazzCash, Raast, Bank') }}">
                        <div class="hint">{{ $limits->limited() ? __('Required: the bank / wallet this account belongs to.') : __('Group accounts by method so you can put a whole method into maintenance at once. Optional.') }}</div>
                        <datalist id="channel-list">
                            @foreach ($channels as $ch)<option value="{{ $ch }}">@endforeach
                            <option value="easypaisa"><option value="JazzCash"><option value="Raast"><option value="Bank">
                        </datalist>
                    </div>

                    @include('admin.accounts._qr-source', ['providers' => $providers, 'selectedProvider' => 'auto'])

                    <div class="grid grid-2">
                        <div class="form-row">
                            <label for="priority">{{ __('Priority') }}</label>
                            <input id="priority" type="number" name="priority" value="{{ old('priority', 100) }}" min="1" max="1000">
                            <div class="hint">{{ __('Lower is preferred (priority routing).') }}</div>
                        </div>
                        <div class="form-row">
                            <label for="daily_limit">{{ __('Daily limit (PKR, optional)') }}</label>
                            <input id="daily_limit" type="number" name="daily_limit" value="{{ old('daily_limit') }}" min="0" step="0.01" placeholder="{{ __('No limit') }}">
                        </div>
                    </div>
                    <div class="form-row">
                        <label for="monthly_limit">{{ __('Monthly limit (PKR, optional)') }}</label>
                        <input id="monthly_limit" type="number" name="monthly_limit" value="{{ old('monthly_limit') }}" min="0" step="0.01" placeholder="{{ __('No limit') }}">
                        <div class="hint">{{ __('When a day\'s or month\'s received total reaches the limit, the account goes into maintenance and stops getting new payments. The monthly counter resets on the 1st.') }}</div>
                    </div>

                    <div class="form-row">
                        <label class="checkbox"><input type="checkbox" name="activate" value="1" @checked(old('activate', true))> {{ __('Activate automatically if the QR is verified') }}</label>
                    </div>

                    <button type="submit" class="btn btn--primary">{{ __('Add & verify account') }}</button>
                    <a href="{{ route('admin.accounts.index') }}" class="btn">{{ __('Cancel') }}</a>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('What happens next') }}</h2></div>
            <div class="card-body">
                <ol style="padding-left: 1.1rem; margin: 0">
                    <li>{{ __('The image is decoded on the server (or your pasted text / IBAN is used) and the QR payload is extracted.') }}</li>
                    <li>{{ __('The selected provider adapter identifies the format and verifies the structure and checksum (CRC).') }}</li>
                    <li>{{ __('Only if verification passes is a payload template saved, encrypted at rest.') }}</li>
                    <li>{{ __('For each payment, only the fields the specification allows are changed: amount, reference (transaction ID), initiation method and checksum.') }}</li>
                </ol>
                <p class="muted" style="margin-top: .75rem">
                    {{ __('QR codes that cannot be identified and verified are marked') }} <em>{{ __('Unsupported') }}</em> {{ __('and can never be activated. The system never edits an unknown QR blindly.') }}
                </p>
            </div>
        </div>
    </div>
@endsection
