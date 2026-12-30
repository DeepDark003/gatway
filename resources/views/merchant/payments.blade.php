@extends('layouts.merchant')

@section('title', __('Payments'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Payments') }}</h1>
            <p>{{ __('Every pay-in request, its status and amounts. Times are Pakistan time.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.payments.export', request()->query()) }}" class="btn"><x-icon name="download" :size="16" /> {{ __('Export CSV') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="q">{{ __('Search') }}</label>
                    <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('Order, transaction, payment ID or mobile') }}">
                </div>
                <div class="form-row">
                    <label for="status">{{ __('Status') }}</label>
                    <select id="status" name="status">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ __($status->label()) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="from">{{ __('From') }}</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}">
                </div>
                <div class="form-row">
                    <label for="to">{{ __('To') }}</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}">
                </div>
                <button type="submit" class="btn btn--primary">{{ __('Filter') }}</button>
                @if (request()->hasAny(['q', 'status', 'from', 'to']))
                    <a href="{{ route('merchant.payments') }}" class="btn">{{ __('Reset') }}</a>
                @endif
            </form>
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Payments') }}</div>
            <div class="stat-value">{{ number_format($summary['total']) }}</div>
            <div class="stat-note">{{ __(':paid paid · :rate% success', ['paid' => number_format($summary['paid']), 'rate' => $summary['total'] ? round($summary['paid'] / $summary['total'] * 100, 1) : 0]) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Paid volume') }}</div>
            <div class="stat-value">{{ number_format($summary['volume'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['volume'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Fees') }}</div>
            <div class="stat-value">{{ number_format($summary['fees'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['fees'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Net received') }}</div>
            <div class="stat-value" style="color: var(--success)">{{ number_format($summary['net'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['net'], 2) }}</div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.4rem">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Transaction') }}</th>
                    <th>{{ __('Order') }}</th>
                    <th class="num">{{ __('Amount') }}</th>
                    <th class="num">{{ __('Fee') }}</th>
                    <th class="num">{{ __('Net') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Payer number') }}</th>
                    <th>{{ __('Created') }}</th>
                    <th>{{ __('Paid') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <a href="{{ route('merchant.payments.show', $payment->payment_id) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: .75rem">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono nowrap">{{ $payment->order_id }}</td>
                        <td class="num nowrap">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td class="num nowrap muted">{{ number_format($payment->fee_amount, 2) }}</td>
                        <td class="num nowrap">{{ number_format($payment->net_amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span></td>
                        <td class="mono nowrap">{{ $payment->payer_phone ?: ($payment->claimed_phone ?: '—') }}</td>
                        <td class="nowrap">{{ $payment->created_at->timezone('Asia/Karachi')->translatedFormat(__('d M Y, h:i A')) }}</td>
                        <td class="nowrap">{{ $payment->paid_at?->timezone('Asia/Karachi')->translatedFormat(__('d M Y, h:i A')) ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">{{ __('No payments match.') }} @if (! request()->hasAny(['q', 'status', 'from', 'to']))<a href="{{ route('merchant.test') }}">{{ __('Run a test Pay-In') }}</a>.@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>
@endsection
