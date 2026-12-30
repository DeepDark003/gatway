@extends('layouts.admin')

@section('title', 'Reports')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Pay-In report') }}</h1>
            <p>{{ $from->format('Y-m-d') }} {{ __('to') }} {{ $to->format('Y-m-d') }}</p>
        </div>
        <form method="GET" class="filters">
            <div class="form-row">
                <label for="from">{{ __('From') }}</label>
                <input id="from" type="date" name="from" value="{{ $from->toDateString() }}">
            </div>
            <div class="form-row">
                <label for="to">{{ __('To') }}</label>
                <input id="to" type="date" name="to" value="{{ $to->toDateString() }}">
            </div>
            <button type="submit" class="btn btn--primary">{{ __('Apply') }}</button>
            <button type="submit" name="export" value="csv" class="btn">{{ __('Export CSV') }}</button>
        </form>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Paid volume') }}</div>
            <div class="stat-value">{{ number_format($totals['volume'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Fees earned') }}</div>
            <div class="stat-value">{{ number_format($totals['fees'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Paid / requests') }}</div>
            <div class="stat-value">{{ $totals['paid'] }} / {{ $totals['total'] }}</div>
            <div class="stat-note">{{ $totals['total'] ? round($totals['paid'] / $totals['total'] * 100, 1) : 0 }}{{ __('% conversion') }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">{{ __('Expired QR codes') }}</div>
            <div class="stat-value">{{ $totals['expired'] }}</div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.25rem">
        <div class="card-head"><h2>{{ __('Daily breakdown') }}</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Date') }}</th><th class="num">{{ __('Requests') }}</th><th class="num">{{ __('Paid') }}</th><th class="num">{{ __('Expired') }}</th><th class="num">{{ __('Paid volume') }}</th><th class="num">{{ __('Fees') }}</th></tr></thead>
                <tbody>
                @forelse ($daily as $row)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($row->day)->translatedFormat(__('l, j F Y')) }}</td>
                        <td class="num">{{ $row->total }}</td>
                        <td class="num">{{ $row->paid }}</td>
                        <td class="num">{{ $row->expired }}</td>
                        <td class="num">{{ number_format($row->volume, 2) }}</td>
                        <td class="num">{{ number_format($row->fees, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No payments in this period.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-2">
        @foreach (['By merchant' => $byMerchant, 'By payment account' => $byAccount] as $title => $rows)
            <div class="card">
                <div class="card-head"><h2>{{ __($title) }}</h2></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>{{ __('Name') }}</th><th class="num">{{ __('Paid') }}</th><th class="num">{{ __('Volume') }}</th><th class="num">{{ __('Fees') }}</th></tr></thead>
                        <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $row->name }}</td>
                                <td class="num">{{ $row->paid }}</td>
                                <td class="num">{{ number_format($row->volume, 2) }}</td>
                                <td class="num">{{ number_format($row->fees, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty">{{ __('No paid payments.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>
@endsection
