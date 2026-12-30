@extends('layouts.merchant')

@section('title', __('Withdraw (Pay-Out)'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Withdraw (Pay-Out)') }}</h1>
            <p>{{ __('Request a withdrawal of your balance to easypaisa or JazzCash. An admin sends the money and marks it paid.') }}</p>
        </div>
    </div>

    <div class="grid grid-3">
        <div class="stat">
            <div class="stat-label">{{ __('Available balance') }}</div>
            <div class="stat-value">{{ number_format($balance['available'], 2) }}</div>
            <div class="stat-note">{{ __('PKR you can withdraw') }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('On hold') }}</div>
            <div class="stat-value" style="color: var(--warning)">{{ number_format($balance['frozen'], 2) }}</div>
            <div class="stat-note">{{ __('Withdrawals awaiting payment') }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Total paid out') }}</div>
            <div class="stat-value" style="color: var(--success)">{{ number_format($balance['paid_out'], 2) }}</div>
            <div class="stat-note">{{ __('Settled to you') }}</div>
        </div>
    </div>

    <div class="grid grid-2" style="margin-top: 1.4rem">
        <div class="card">
            <div class="card-head"><h2>{{ __('Request a withdrawal') }}</h2></div>
            <div class="card-body">
                @unless ($enabled)
                    <div class="alert alert--warning">{{ __('Pay-Out is currently disabled by the admin.') }}</div>
                @endunless
                <form method="POST" action="{{ route('merchant.payouts.request') }}">
                    @csrf
                    <div class="form-row">
                        <label for="method">{{ __('Method') }}</label>
                        <select id="method" name="method" required @disabled(! $enabled)>
                            @foreach ($methods as $key => $label)
                                <option value="{{ $key }}" @selected(old('method') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-2">
                        <div class="form-row">
                            <label for="account_number">{{ __('Mobile number') }}</label>
                            <input id="account_number" type="tel" name="account_number" value="{{ old('account_number') }}" inputmode="numeric" maxlength="15" placeholder="03XXXXXXXXX" required @disabled(! $enabled)>
                            <div class="hint">{{ __('The :wallet / JazzCash number to receive the money.', ['wallet' => $methods['easypaisa'] ?? __('wallet')]) }}</div>
                        </div>
                        <div class="form-row">
                            <label for="account_name">{{ __('Account title (optional)') }}</label>
                            <input id="account_name" type="text" name="account_name" value="{{ old('account_name') }}" maxlength="100" @disabled(! $enabled)>
                        </div>
                    </div>
                    <div class="form-row">
                        <label for="amount">{{ __('Amount (PKR)') }}</label>
                        <input id="amount" type="number" name="amount" value="{{ old('amount') }}" min="{{ $min }}" max="{{ $max }}" step="0.01" required @disabled(! $enabled)>
                        <div class="hint">{{ __('Between :min and :max. Available: PKR :available.', ['min' => number_format($min, 0), 'max' => number_format($max, 0), 'available' => number_format($balance['available'], 2)]) }}</div>
                    </div>
                    <div class="form-row">
                        <label for="note">{{ __('Note (optional)') }}</label>
                        <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" @disabled(! $enabled)>
                    </div>
                    <button type="submit" class="btn btn--primary" @disabled(! $enabled)><x-icon name="payout" :size="16" /> {{ __('Request withdrawal') }}</button>
                </form>
                <p class="hint" style="margin-top: .75rem">{{ __('When you request a withdrawal, the amount is put on hold (removed from your available balance) until an admin sends the money and marks it paid. If it is rejected, the amount returns to your balance.') }}</p>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>API</h2></div>
            <div class="card-body">
                <p class="muted mt-0">{{ __('Query your balance and request payouts from your server too') }} (<a href="{{ route('docs') }}#balance" target="_blank">{{ __('docs') }}</a>):</p>
                <pre class="json">GET  {{ url('/api/v1/balance') }}
POST {{ url('/api/v1/payouts') }}
GET  {{ url('/api/v1/payouts') }}</pre>
                <p class="hint">{{ __('Same signed headers as the payment API.') }}</p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>{{ __('Your withdrawals') }}</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Ref') }}</th><th>{{ __('Requested') }}</th><th>{{ __('Method') }}</th><th>{{ __('To number') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Paid / note') }}</th></tr></thead>
                <tbody>
                @forelse ($payouts as $payout)
                    <tr>
                        <td class="mono">{{ $payout->payout_ref }}</td>
                        <td class="nowrap">{{ $payout->created_at->timezone('Asia/Karachi')->translatedFormat(__('d M, H:i')) }}</td>
                        <td>{{ $payout->methodLabel() }}</td>
                        <td class="mono">{{ $payout->account_number }}</td>
                        <td class="num">{{ number_format($payout->amount, 2) }}</td>
                        <td><span class="badge badge--{{ ['pending' => 'warning', 'paid' => 'success', 'rejected' => 'danger'][$payout->status] }}">{{ __($payout->statusLabel()) }}</span></td>
                        <td class="muted">
                            @if ($payout->status === 'paid'){{ $payout->processed_at?->timezone('Asia/Karachi')->translatedFormat(__('d M, H:i')) }}{{ $payout->reference ? ' · '.$payout->reference : '' }}
                            @elseif ($payout->status === 'rejected'){{ $payout->admin_note ?: __('Rejected') }}
                            @else {{ __('Awaiting payment') }} @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No withdrawals yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payouts->links() }}
    </div>
@endsection
