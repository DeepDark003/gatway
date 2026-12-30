@extends('layouts.admin')

@section('title', 'SMS Inbox')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('SMS inbox') }}</h1>
            <p>{{ __('SMS forwarded by your phones. Amounts are detected automatically; "possible match" is a hint for manual verification, nothing is changed on its own.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.sms.devices') }}" class="btn"><x-icon name="phone" :size="16" /> {{ __('Devices') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="device_id">{{ __('Device') }}</label>
                    <select id="device_id" name="device_id">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($devices as $id => $name)
                            <option value="{{ $id }}" @selected((string) request('device_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="sender">{{ __('Sender') }}</label>
                    <input id="sender" type="text" name="sender" value="{{ request('sender') }}" placeholder="{{ __('e.g. 8558') }}">
                </div>
                <div class="form-row">
                    <label for="from">{{ __('From') }}</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}">
                </div>
                <div class="form-row">
                    <label for="to">{{ __('To') }}</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}">
                </div>
                <div class="form-row">
                    <label class="checkbox" style="text-transform: none; letter-spacing: 0"><input type="checkbox" name="with_amount" value="1" @checked(request()->boolean('with_amount'))> {{ __('Only with an amount') }}</label>
                </div>
                <button type="submit" class="btn btn--primary">{{ __('Filter') }}</button>
                <a href="{{ route('admin.sms.index') }}" class="btn">{{ __('Reset') }}</a>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Received') }}</th>
                    <th>{{ __('From') }}</th>
                    <th>{{ __('Payer') }}</th>
                    <th>{{ __('Message') }}</th>
                    <th class="num">{{ __('Amount') }}</th>
                    <th>{{ __('Match / verification') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($messages as $sms)
                    <tr>
                        <td class="nowrap">
                            {{ $sms->received_at->timezone('Asia/Karachi')->format('m-d H:i:s') }}
                            <div class="muted" style="font-size: .75rem">
                                {{ $sms->device?->name }}@if ($sms->sim_slot !== null) {{ __('· SIM') }} {{ $sms->sim_slot + 1 }}@endif{{ $sms->sim_name ? ' ('.$sms->sim_name.')' : '' }}
                            </div>
                        </td>
                        <td class="mono nowrap">{{ $sms->sender }}</td>
                        <td class="mono nowrap">
                            {{ $sms->payer_phone ?? '—' }}
                            @if ($sms->bank_ref)<div class="muted" style="font-size: .75rem">{{ __('ref') }} {{ $sms->bank_ref }}</div>@endif
                        </td>
                        <td style="min-width: 300px; white-space: pre-line">{{ $sms->body }}</td>
                        <td class="num">{{ $sms->amount !== null ? number_format($sms->amount, 2) : '—' }}</td>
                        <td class="nowrap">
                            @if ($sms->duplicate_of_id)
                                <span class="badge badge--inactive" title="{{ __('The same SMS arrived again; it cannot verify another payment') }}">{{ __('Duplicate of #') }}{{ $sms->duplicate_of_id }}</span>
                            @elseif ($sms->auto_verified && $sms->matchedPayment)
                                <span class="badge badge--success">{{ __('Auto-verified') }} {{ $sms->match_score }}%</span>
                                <div><a href="{{ route('admin.transactions.show', $sms->matchedPayment) }}" class="mono">{{ $sms->matchedPayment->transaction_id }}</a></div>
                            @elseif ($sms->matchedPayment)
                                <span class="badge badge--warning">{{ __('Possible') }} {{ $sms->match_score }}%</span>
                                <div><a href="{{ route('admin.transactions.show', $sms->matchedPayment) }}" class="mono">{{ $sms->matchedPayment->transaction_id }}</a></div>
                            @else
                                @php($suggestions = $sms->possibleMatches())
                                @forelse ($suggestions as $payment)
                                    <div style="margin-bottom: .25rem">
                                        <a href="{{ route('admin.transactions.show', $payment) }}" class="mono">{{ $payment->transaction_id }}</a>
                                        <span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span>
                                    </div>
                                @empty
                                    <span class="muted">—</span>
                                @endforelse
                                @if ($suggestions->count() > 1)<div class="muted" style="font-size: .75rem">{{ __('ambiguous · verify manually') }}</div>@endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No SMS yet.') }} <a href="{{ route('admin.sms.devices') }}">{{ __('Add a device') }}</a> {{ __('and install the app on the phone.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $messages->links() }}
    </div>
@endsection
