@extends('layouts.merchant')

@section('title', __('Dashboard'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Welcome back, :name', ['name' => $merchant->name]) }}</h1>
            <p>{{ __('Merchant ID') }} <span class="mono">{{ $merchant->merchant_code }}</span> · {{ now()->timezone('Asia/Karachi')->translatedFormat(__('l, d M Y')) }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.payouts') }}" class="btn"><x-icon name="payout" :size="16" /> {{ __('Withdraw') }}</a>
            <a href="{{ route('merchant.test') }}" class="btn btn--primary"><x-icon name="zap" :size="16" /> {{ __('Test Pay-In') }}</a>
        </div>
    </div>

    <nav class="tabs">
        @foreach (\App\Http\Controllers\Merchant\PortalController::PERIODS as $key => $label)
            <a href="{{ route('merchant.dashboard', ['period' => $key]) }}" @class(['active' => $period === $key])>{{ __($label) }}</a>
        @endforeach
    </nav>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Available balance') }} <span class="stat-icon" title="{{ __('Net of paid payments minus withdrawals') }}">i</span></div>
            <div class="stat-value" style="color: var(--primary)">PKR {{ number_format($balance['available'], 2) }}</div>
            <div class="stat-trend">
                <span>{{ __('On hold (withdrawing)') }} {{ number_format($balance['frozen'], 2) }}</span>
            </div>
            <div class="stat-note">{{ __('Paid out') }} PKR {{ number_format($balance['paid_out'], 2) }} · <a href="{{ route('merchant.payouts') }}">{{ __('Withdraw') }} →</a></div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Pay-In') }} · {{ __($periodLabel) }}</div>
            <div class="stat-value">PKR {{ number_format($stats['volume'], 2) }}</div>
            <div class="stat-trend">
                <span>{{ __('Fees') }} · {{ __($periodLabel) }} {{ number_format($stats['fees'], 2) }}</span>
            </div>
            <div class="stat-note">{{ __('Net') }} PKR {{ number_format($stats['net'], 2) }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Orders') }} · {{ __($periodLabel) }}</div>
            <div class="stat-value">{{ number_format($stats['total']) }}</div>
            <div class="progress" title="{{ $stats['success_rate'] }}%"><span style="width: {{ min(100, $stats['success_rate']) }}%"></span></div>
            <div class="stat-note">{{ __('Completed') }} · {{ __($periodLabel) }} {{ number_format($stats['paid']) }} · {{ __(':rate% success', ['rate' => $stats['success_rate']]) }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Pending now') }} <span class="stat-icon" title="{{ __('Awaiting payment') }}">i</span></div>
            <div class="stat-value">{{ number_format($stats['pending']) }}</div>
            <div class="stat-trend">
                <span>{{ __('Failed / expired') }} · {{ __($periodLabel) }} <b style="color: var(--danger)">{{ number_format($stats['failed'] + $stats['expired']) }}</b></span>
            </div>
            <div class="stat-note">{{ __('Pay-Out') }} · {{ __($periodLabel) }} PKR {{ number_format($stats['payout'], 2) }}</div>
        </div>
    </div>

    <div class="card" style="margin-top: 16px">
        <div class="card-head"><h2>{{ __('Quick actions') }}</h2></div>
        <div class="card-body">
            <div class="quick-grid">
                <a href="{{ route('merchant.test') }}" class="quick"><i style="background:#1677ff"><x-icon name="zap" :size="22" /></i>{{ __('Test Pay-In') }}</a>
                <a href="{{ route('merchant.links') }}" class="quick"><i style="background:#13c2c2"><x-icon name="qr" :size="22" /></i>{{ __('Payment links') }}</a>
                <a href="{{ route('merchant.payments') }}" class="quick"><i style="background:#52c41a"><x-icon name="transactions" :size="22" /></i>{{ __('Payments') }}</a>
                <a href="{{ route('merchant.payouts') }}" class="quick"><i style="background:#fa8c16"><x-icon name="payout" :size="22" /></i>{{ __('Withdraw') }}</a>
                <a href="{{ route('merchant.statement') }}" class="quick"><i style="background:#722ed1"><x-icon name="chart" :size="22" /></i>{{ __('Statement') }}</a>
                <a href="{{ route('merchant.developer') }}" class="quick"><i style="background:#eb2f96"><x-icon name="key" :size="22" /></i>{{ __('API integration') }}</a>
            </div>
        </div>
    </div>

    @include('merchant.partials.charts')

    <div class="card" style="margin-top: 16px">
        <div class="card-head">
            <h2>{{ __('Recent payments') }}</h2>
            @if ($paymentCount > 0)
                <a href="{{ route('merchant.payments') }}" class="btn btn--sm">{{ __('View all :count', ['count' => number_format($paymentCount)]) }} →</a>
            @endif
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Transaction') }}</th><th>{{ __('Order') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Net') }}</th><th>{{ __('Status') }}</th><th>{{ __('Created') }}</th></tr></thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <a href="{{ route('merchant.payments.show', $payment->payment_id) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: .75rem">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono nowrap">{{ $payment->order_id }}</td>
                        <td class="num nowrap">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td class="num nowrap">{{ number_format($payment->net_amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span></td>
                        <td class="nowrap">{{ $payment->created_at->timezone('Asia/Karachi')->translatedFormat(__('d M, h:i A')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No payments yet.') }} <a href="{{ route('merchant.test') }}">{{ __('Run a test Pay-In') }}</a>.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
