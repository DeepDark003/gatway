@extends('layouts.admin')

@section('title', $isAdmin ? __('Settlements') : __('My earnings'))

@php
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.').'%';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $isAdmin ? __('Settlements') : __('My earnings') }}</h1>
            <p>{{ $isAdmin
                ? __('Staff pay for the month: salary + commission on their downline’s paid volume.')
                : __('Your pay for the month: salary + commission on your merchants’ paid volume.') }}</p>
        </div>
        <form method="GET" class="filters">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()">
        </form>
    </div>

    @if ($isAdmin)
        <div class="grid grid-3">
            <div class="stat"><div class="stat-label">{{ __('Month') }}</div><div class="stat-value">{{ $month->translatedFormat(__('F Y')) }}</div></div>
            <div class="stat"><div class="stat-label">{{ __('Staff') }}</div><div class="stat-value">{{ $rows->count() }}</div></div>
            <div class="stat"><div class="stat-label">{{ __('Total payable') }}</div><div class="stat-value" style="color: var(--success)">PKR {{ number_format($grandTotal, 0) }}</div></div>
        </div>

        <div class="card" style="margin-top: 1.2rem">
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>{{ __('Staff') }}</th>
                        <th>{{ __('Role') }}</th>
                        <th class="num">{{ __('Pay-In vol.') }}</th>
                        <th class="num">{{ __('In %') }}</th>
                        <th class="num">{{ __('Pay-In comm.') }}</th>
                        <th class="num">{{ __('Pay-Out vol.') }}</th>
                        <th class="num">{{ __('Out %') }}</th>
                        <th class="num">{{ __('Pay-Out comm.') }}</th>
                        <th class="num">{{ __('Salary') }}</th>
                        <th class="num">{{ __('Total') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><strong>{{ $r['staff']->name }}</strong><div class="muted" style="font-size: .8rem">{{ $r['merchant_count'] }} {{ __('merchant(s)') }}</div></td>
                            <td><span class="badge badge--{{ $r['staff']->isManager() ? 'warning' : 'inactive' }}">{{ __($r['staff']->roleLabel()) }}</span></td>
                            <td class="num">{{ number_format($r['payin_volume'], 0) }}</td>
                            <td class="num">{{ $pct($r['payin_rate']) }}</td>
                            <td class="num">{{ number_format($r['payin_commission'], 2) }}</td>
                            <td class="num">{{ number_format($r['payout_volume'], 0) }}</td>
                            <td class="num">{{ $pct($r['payout_rate']) }}</td>
                            <td class="num">{{ number_format($r['payout_commission'], 2) }}</td>
                            <td class="num">{{ number_format($r['salary'], 0) }}</td>
                            <td class="num"><strong>{{ number_format($r['total'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="empty">{{ __('No managers or agents yet.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        @php($me = $rows->first())
        <div class="grid grid-4">
            <div class="stat">
                <div class="stat-label">{{ __('Pay-In commission') }}</div>
                <div class="stat-value">PKR {{ number_format($me['payin_commission'], 0) }}</div>
                <div class="stat-note">{{ $pct($me['payin_rate']) }} {{ __('of') }} {{ number_format($me['payin_volume'], 0) }}</div>
            </div>
            <div class="stat">
                <div class="stat-label">{{ __('Pay-Out commission') }}</div>
                <div class="stat-value">PKR {{ number_format($me['payout_commission'], 0) }}</div>
                <div class="stat-note">{{ $pct($me['payout_rate']) }} {{ __('of') }} {{ number_format($me['payout_volume'], 0) }}</div>
            </div>
            <div class="stat">
                <div class="stat-label">{{ __('Salary') }}</div>
                <div class="stat-value">PKR {{ number_format($me['salary'], 0) }}</div>
                <div class="stat-note">{{ $month->translatedFormat(__('F Y')) }}</div>
            </div>
            <div class="stat">
                <div class="stat-label">{{ __('Total this month') }}</div>
                <div class="stat-value" style="color: var(--success)">PKR {{ number_format($me['total'], 0) }}</div>
                <div class="stat-note">{{ $me['merchant_count'] }} {{ __('merchant(s)') }}</div>
            </div>
        </div>
    @endif

    <p class="hint" style="margin-top: 1rem">{{ __('Commission = rate × paid volume in the selected month. Volume is from merchants in the downline (your own, and a manager’s agents’). Amounts in PKR. Salary is a fixed monthly figure.') }}</p>
@endsection
