@extends('layouts.admin')

@section('title', 'Payment Accounts')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Payment accounts') }}</h1>
            <p>{{ __('Authorized QR codes that receive payments. Customers never see which account is used.') }}</p>
        </div>
        <div class="actions">
            @if (auth()->user()->hasPermission('accounts.create'))
                <a href="{{ route('admin.accounts.create') }}" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('Add account') }}</a>
            @endif
        </div>
    </div>

    @if ($pendingApproval > 0 && auth()->user()->hasPermission('accounts.approve'))
        <div class="alert alert--warning">{{ trans_choice(':count account is waiting for your approval (added over a limit or the same bank again).|:count accounts are waiting for your approval (added over a limit or the same bank again).', $pendingApproval, ['count' => $pendingApproval]) }}</div>
    @endif

    @if ($usableCount === 0 && $accounts->total() > 0)
        <div class="alert alert--warning">{{ __('No account can accept payments right now (all disabled, in maintenance or over their limit). New payment requests will be rejected until one is available.') }}</div>
    @endif

    @if ($channels->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2>{{ __('Payment channels') }}</h2></div>
            <div class="card-body">
                <p class="hint mt-0">{{ __('Put a whole payment method (channel) into maintenance — every account of that channel stops receiving new payments, while other channels and the website keep working.') }}</p>
                <div class="table-wrap">
                <table class="codes-table">
                    <thead><tr><th>{{ __('Channel') }}</th><th class="num">{{ __('Accounts') }}</th><th>{{ __('State') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($channels as $ch)
                        <tr>
                            <td><strong>{{ $ch['name'] }}</strong></td>
                            <td class="num">{{ $ch['active'] }} {{ __('active /') }} {{ $ch['total'] }}</td>
                            <td>
                                @if ($ch['maintenance'])
                                    <span class="badge badge--warning">{{ __('In maintenance') }}</span>
                                @elseif ($ch['working'])
                                    <span class="badge badge--active">{{ __('Working (') }}{{ $ch['usable'] }}/{{ $ch['total'] }})</span>
                                @else
                                    <span class="badge badge--inactive">{{ __('No capacity') }}</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('admin.accounts.channels.maintenance') }}" class="inline-form"
                                      data-confirm="{{ $ch['maintenance'] ? __('Resume') : __('Put in maintenance') }} the “{{ $ch['name'] }}” channel?">
                                    @csrf
                                    <input type="hidden" name="channel" value="{{ $ch['name'] }}">
                                    <input type="hidden" name="on" value="{{ $ch['maintenance'] ? 0 : 1 }}">
                                    <button type="submit" class="btn btn--sm {{ $ch['maintenance'] ? 'btn--primary' : 'btn--danger' }}">
                                        {{ $ch['maintenance'] ? __('Resume') : __('Maintenance') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Account') }}</th>
                    <th>{{ __('Channel') }}</th>
                    <th>{{ __('Provider') }}</th>
                    <th class="num">{{ __('Today / limit') }}</th>
                    <th class="num">{{ __('This month / limit') }}</th>
                    <th>{{ __('Last used') }}</th>
                    <th>{{ __('State') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($accounts as $account)
                    @php($reason = $account->maintenanceReason())
                    <tr>
                        <td>
                            <a href="{{ route('admin.accounts.show', $account) }}"><strong>{{ $account->name }}</strong></a>
                            @if ($account->merchant)
                                <span class="badge badge--info" title="{{ __('Only this merchant\'s payments use this account') }}">{{ __('Reserved ·') }} {{ $account->merchant->name }}</span>
                            @endif
                            @if ($account->payload_summary)
                                <div class="muted" style="font-size: .8rem">{{ $account->payload_summary['label'] ?? $account->payload_summary['merchant_name'] ?? '' }}</div>
                            @endif
                            @if ($account->creator)
                                <div class="muted" style="font-size: .8rem">{{ __('Added by') }} {{ $account->creator->name }}</div>
                            @endif
                        </td>
                        <td>{{ $account->channel ?: '—' }}</td>
                        <td>
                            {{ $account->providerName() }}
                            <div><span class="badge badge--{{ $account->decode_status->value }}">{{ __($account->decode_status->label()) }}</span></div>
                        </td>
                        <td class="num">
                            {{ number_format($account->usedToday(), 0) }}
                            <span class="muted">/ {{ $account->daily_limit !== null ? number_format($account->daily_limit, 0) : '∞' }}</span>
                        </td>
                        <td class="num">
                            {{ number_format($account->usedThisMonth(), 0) }}
                            <span class="muted">/ {{ $account->monthly_limit !== null ? number_format($account->monthly_limit, 0) : '∞' }}</span>
                        </td>
                        <td class="nowrap">{{ $account->last_used_at?->diffForHumans() ?? __('Never') }}</td>
                        <td class="nowrap">
                            @if ($reason)
                                <span class="badge badge--{{ $account->awaitingApproval() || ($account->is_active && $account->isDecoded()) ? 'warning' : 'inactive' }}">{{ __($reason) }}</span>
                            @else
                                <span class="badge badge--active">{{ __('Live') }}</span>
                            @endif
                        </td>
                        <td class="text-right nowrap">
                            @if ($account->awaitingApproval() && auth()->user()->hasPermission('accounts.approve'))
                                <form method="POST" action="{{ route('admin.accounts.approve', $account) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="btn btn--sm btn--primary">{{ __('Approve') }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.accounts.reject', $account) }}" class="inline-form" data-confirm="{{ __('Reject this account?') }}">
                                    @csrf
                                    <button type="submit" class="btn btn--sm btn--danger">{{ __('Reject') }}</button>
                                </form>
                            @endif
                            <a href="{{ route('admin.accounts.show', $account) }}" class="btn btn--sm">{{ __('Manage') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="empty">
                            {{ __('No payment accounts yet.') }} <a href="{{ route('admin.accounts.create') }}">{{ __('Add your first authorized QR') }}</a>.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $accounts->links() }}
    </div>
@endsection
