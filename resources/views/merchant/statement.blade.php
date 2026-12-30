@extends('layouts.merchant')

@section('title', __('Statement'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Statement') }}</h1>
            <p>{{ __('Your balance day by day: payments received, withdrawals and returns. Pakistan time.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.statement.export', ['month' => $month]) }}" class="btn"><x-icon name="download" :size="16" /> {{ __('Download CSV') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="month">{{ __('Month') }}</label>
                    <select id="month" name="month" onchange="this.form.submit()">
                        @foreach ($months as $key => $label)
                            <option value="{{ $key }}" @selected($month === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="btn btn--primary">{{ __('Show') }}</button></noscript>
            </form>
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Opening balance') }}</div>
            <div class="stat-value">{{ number_format($opening, 2) }}</div>
            <div class="stat-note">{{ __('Start of :month', ['month' => $months[$month]]) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Received (net)') }}</div>
            <div class="stat-value" style="color: var(--success)">+{{ number_format($totals['received'], 2) }}</div>
            <div class="stat-note">{{ __(':count payments', ['count' => number_format($totals['payments'])]) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Withdrawals') }}</div>
            <div class="stat-value" style="color: var(--danger)">−{{ number_format($totals['withdrawn'] - $totals['returned'], 2) }}</div>
            <div class="stat-note">{{ __(':requested requested · :returned returned', ['requested' => number_format($totals['withdrawn'], 2), 'returned' => number_format($totals['returned'], 2)]) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Closing balance') }}</div>
            <div class="stat-value">{{ number_format($closing, 2) }}</div>
            <div class="stat-note">{{ __('End of :month', ['month' => $months[$month]]) }}</div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.4rem">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th class="num">{{ __('Payments') }}</th>
                    <th class="num">{{ __('Received') }}</th>
                    <th class="num">{{ __('Withdrawn') }}</th>
                    <th class="num">{{ __('Returned') }}</th>
                    <th class="num">{{ __('Closing balance') }}</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td class="muted">{{ __('Opening balance') }}</td><td></td><td></td><td></td><td></td>
                    <td class="num"><strong>{{ number_format($opening, 2) }}</strong></td>
                </tr>
                @forelse ($rows as $row)
                    <tr>
                        <td class="nowrap">{{ \Illuminate\Support\Carbon::parse($row['date'])->translatedFormat(__('D, d M Y')) }}</td>
                        <td class="num">{{ $row['payments'] ?: '—' }}</td>
                        <td class="num" style="color: var(--success)">{{ $row['received'] ? '+'.number_format($row['received'], 2) : '—' }}</td>
                        <td class="num" style="color: var(--danger)">{{ $row['withdrawn'] ? '−'.number_format($row['withdrawn'], 2) : '—' }}</td>
                        <td class="num">{{ $row['returned'] ? '+'.number_format($row['returned'], 2) : '—' }}</td>
                        <td class="num"><strong>{{ number_format($row['closing'], 2) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No activity in :month.', ['month' => $months[$month]]) }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="hint">{{ __('Balance = payments received (after fees) − withdrawals requested + withdrawals returned. A withdrawal is deducted when you request it.') }}</p>
@endsection
