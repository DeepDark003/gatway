@extends('layouts.admin')

@section('title', __('Dashboard'))

@php
    $volumes = array_column($trend, 'volume');
    $orders = array_column($trend, 'orders');
    $maxVolume = max($volumes) ?: 1;
    $maxOrders = max($orders) ?: 1;

    // Mini area chart (7 days of paid volume) for the first stat card.
    $pts = [];
    foreach ($volumes as $i => $v) {
        $pts[] = round($i * (200 / 6), 1).','.round(44 - ($v / $maxVolume) * 40, 1);
    }
    $line = implode(' ', $pts);
    $area = '0,46 '.$line.' 200,46';

    $change = fn (float $now, float $before) => $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    $volumeChange = $change($stats['today_volume'], $yesterday['volume']);
    $ordersChange = $change($stats['today_total'], $yesterday['orders']);
    $accountRate = $stats['total_accounts'] ? round($stats['active_accounts'] / $stats['total_accounts'] * 100) : 0;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Welcome back, :name', ['name' => auth()->user()->name]) }}</h1>
            <p>{{ now()->timezone('Asia/Karachi')->translatedFormat(__('l, j F Y')) }} · {{ __('Today at a glance') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.transactions.index') }}" class="btn"><x-icon name="transactions" :size="16" /> {{ __('Transactions') }}</a>
            @if (auth()->user()->hasPermission('accounts.create'))
                <a href="{{ route('admin.accounts.create') }}" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('Add payment account') }}</a>
            @endif
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">{{ __('Paid volume today') }} <span class="stat-icon" title="{{ __('Sum of paid payments since 00:00 (Pakistan time)') }}">i</span></div>
            <div class="stat-value">PKR {{ number_format($stats['today_volume'], 2) }}</div>
            <div class="stat-chart">
                <svg viewBox="0 0 200 46" preserveAspectRatio="none" aria-hidden="true">
                    <polygon points="{{ $area }}" fill="#975fe4" fill-opacity=".18"/>
                    <polyline points="{{ $line }}" fill="none" stroke="#975fe4" stroke-width="2" vector-effect="non-scaling-stroke"/>
                </svg>
            </div>
            <div class="stat-note">{{ __('Fees') }} PKR {{ number_format($stats['today_fees'], 2) }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Payments today') }} <span class="stat-icon" title="{{ __('Paid / all payments created today') }}">i</span></div>
            <div class="stat-value">{{ number_format($stats['today_paid']) }} / {{ number_format($stats['today_total']) }}</div>
            <div class="stat-chart" style="gap:4px">
                @foreach ($orders as $count)
                    <span style="flex:1;background:var(--primary);height:{{ max(4, round($count / $maxOrders * 100)) }}%;border-radius:1px" title="{{ $trend[$loop->index]['label'] }}: {{ $count }}"></span>
                @endforeach
            </div>
            <div class="stat-note">{{ __('Success rate') }} {{ $stats['success_rate'] }}%</div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Open (pending) QR codes') }} <span class="stat-icon" title="{{ __('Expire automatically') }}">i</span></div>
            <div class="stat-value">{{ number_format($stats['pending']) }}</div>
            <div class="stat-trend">
                <span>{{ __('Day over day') }} @if ($volumeChange !== null)<span class="{{ $volumeChange >= 0 ? 'up' : 'down' }}">{{ abs($volumeChange) }}%</span>@else — @endif</span>
                <span>{{ __('Orders') }} @if ($ordersChange !== null)<span class="{{ $ordersChange >= 0 ? 'up' : 'down' }}">{{ abs($ordersChange) }}%</span>@else — @endif</span>
            </div>
            <div class="stat-note">{{ __('Failed') }} {{ $statusToday['failed'] }} · {{ __('Expired') }} {{ $statusToday['expired'] }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">{{ __('Active accounts') }} <span class="stat-icon" title="{{ __('Payment accounts that can receive money now') }}">i</span></div>
            <div class="stat-value">{{ $stats['active_accounts'] }} / {{ $stats['total_accounts'] }}</div>
            <div class="progress" title="{{ $accountRate }}%"><span style="width: {{ $accountRate }}%"></span></div>
            <div class="stat-note">{{ __(':count active merchant(s)', ['count' => $stats['merchants']]) }}</div>
        </div>
    </div>

    <div class="card periods-card" style="margin-top: 16px">
        <div class="card-head">
            <h3 style="margin:0">{{ __('Transactions by period') }}</h3>
            <span class="muted">{{ __('Pakistan time · paid volume, orders and success rate') }}</span>
        </div>
        <div class="periods">
            @foreach ($periods as $key => $p)
                <div class="period period--{{ $key }}" data-period="{{ $key }}">
                    <div class="period-head">
                        <span class="period-name">{{ $p['label'] }}</span>
                        <span class="period-range">{{ $p['range'] }}</span>
                    </div>
                    <div class="period-volume" title="PKR {{ number_format($p['volume'], 2) }}"><small>PKR</small> {{ number_format($p['volume'], 2) }}</div>
                    <div class="period-orders">
                        <b>{{ number_format($p['paid']) }}</b> / {{ number_format($p['total']) }} {{ __('paid orders') }}
                    </div>
                    <div class="period-rate">
                        <div class="progress"><span style="width: {{ min(100, $p['rate']) }}%"></span></div>
                        <span>{{ __('Success') }} <b>{{ $p['rate'] }}%</b></span>
                    </div>
                    <div class="period-fees">{{ __('Fees') }} PKR {{ number_format($p['fees'], 2) }}</div>
                </div>
            @endforeach
        </div>
    </div>

    @if ($stats['active_accounts'] === 0)
        <div class="alert alert--warning" style="margin-top: 16px">
            {{ __('No active payment account. New payment requests will be rejected until you upload an authorized QR and activate it.') }}
            <a href="{{ route('admin.accounts.create') }}">{{ __('Add payment account') }} →</a>
        </div>
    @endif

    <div class="card" style="margin-top: 16px">
        <div class="card-head">
            <nav class="tabs"><a class="active">{{ __('Paid volume') }}</a></nav>
            <span class="muted">{{ __('Last 7 days') }}</span>
        </div>
        <div class="card-body">
            <div class="split">
                <div>
                    <h3>{{ __('Paid volume trend') }}</h3>
                    <div class="bar-chart">
                        @foreach ($trend as $day)
                            <div class="b" title="{{ $day['label'] }} · PKR {{ number_format($day['volume'], 2) }} · {{ __(':paid / :orders paid', ['paid' => $day['paid'], 'orders' => $day['orders']]) }}">
                                <em>{{ $day['volume'] >= 1000 ? number_format($day['volume'] / 1000, 1).'k' : number_format($day['volume']) }}</em>
                                <span style="height: {{ round($day['volume'] / $maxVolume * 85) }}%"></span>
                            </div>
                        @endforeach
                    </div>
                    <div class="bar-x">@foreach ($trend as $day)<span>{{ $day['label'] }}</span>@endforeach</div>
                </div>
                <div>
                    <h3>{{ __('Merchant ranking (today)') }}</h3>
                    @if ($ranking->isEmpty())
                        <div class="empty">{{ __('No paid payments today yet.') }}</div>
                    @else
                        <ol class="rank">
                            @foreach ($ranking as $row)
                                <li><span class="no">{{ $loop->iteration }}</span><span class="name">{{ $row['name'] }}</span><span class="val">{{ number_format($row['volume'], 2) }}</span></li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>{{ __('Recent transactions') }}</h2>
            <a href="{{ route('admin.transactions.index') }}">{{ __('View all') }} →</a>
        </div>
        @include('admin.transactions._table', ['payments' => $recent])
    </div>

    @if ($attention->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2>{{ __('Accounts needing attention') }}</h2></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Account') }}</th><th>{{ __('QR decode status') }}</th><th>{{ __('Reason') }}</th></tr></thead>
                    <tbody>
                    @foreach ($attention as $account)
                        <tr>
                            <td><a href="{{ route('admin.accounts.show', $account) }}">{{ $account->name }}</a></td>
                            <td><span class="badge badge--{{ $account->decode_status->value }}">{{ __($account->decode_status->label()) }}</span></td>
                            <td class="muted">{{ $account->decode_error ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
