@extends('layouts.admin')

@section('title', 'Transactions')

@section('content')
    @php($canManage = auth()->user()->hasPermission('transactions.manage'))
    <div class="page-head">
        <div>
            <h1>{{ __('Transactions') }}</h1>
            <p>{{ __('Every payment request, its status and verification.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.transactions.export', request()->query()) }}" class="btn">{{ __('Export CSV') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="q">{{ __('Search') }}</label>
                    <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ID, order, ref or mobile number') }}">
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
                    <label for="merchant_id">{{ __('Merchant') }}</label>
                    <select id="merchant_id" name="merchant_id">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($merchants as $id => $name)
                            <option value="{{ $id }}" @selected((string) request('merchant_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="account_id">{{ __('Account') }}</label>
                    <select id="account_id" name="account_id">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($accounts as $id => $name)
                            <option value="{{ $id }}" @selected((string) request('account_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="method">{{ __('Verified via') }}</label>
                    <select id="method" name="method">
                        <option value="">{{ __('Any') }}</option>
                        @foreach ($methods as $key => $label)
                            <option value="{{ $key }}" @selected(request('method') === $key)>{{ __($label) }}</option>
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
                <a href="{{ route('admin.transactions.index') }}" class="btn">{{ __('Reset') }}</a>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Transaction') }}</th>
                    <th>{{ __('Order') }}</th>
                    <th>{{ __('Merchant') }}</th>
                    <th>{{ __('Account') }}</th>
                    <th class="num">{{ __('Amount') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Verified via') }}</th>
                    <th>{{ __('Payer number') }}</th>
                    <th>{{ __('Created') }}</th>
                    <th>{{ __('Paid') }}</th>
                    @if ($canManage)<th>{{ __('Actions') }}</th>@endif
                </tr>
                </thead>
                <tbody>
                @forelse ($payments as $payment)
                    @php($method = $payment->verified_by === null ? null : (str_starts_with($payment->verified_by, 'admin') ? 'admin' : $payment->verified_by))
                    <tr>
                        <td>
                            <a href="{{ route('admin.transactions.show', $payment) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: .75rem">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono">{{ $payment->order_id }}</td>
                        <td>{{ $payment->merchant?->name }}</td>
                        <td>{{ $payment->account?->name ?? '—' }}</td>
                        <td class="num">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ __($payment->status->label()) }}</span></td>
                        <td class="nowrap">
                            @if ($method === 'sms')<span class="badge badge--success">SMS</span>
                            @elseif ($method === 'admin')<span class="badge badge--info">{{ __('Admin') }}</span>
                            @elseif ($method === 'api')<span class="badge badge--info">API</span>
                            @else <span class="muted">—</span>@endif
                        </td>
                        <td class="mono nowrap">{{ $payment->payer_phone ?? $payment->claimed_phone ?? '—' }}</td>
                        <td class="nowrap">{{ $payment->created_at->format('m-d H:i:s') }}</td>
                        <td class="nowrap muted">{{ $payment->paid_at?->format('m-d H:i:s') ?? '—' }}</td>
                        @if ($canManage)
                            <td class="nowrap">
                                <div class="actions" style="flex-wrap: nowrap">
                                    @if ($payment->status->value !== 'paid')
                                        <form method="POST" action="{{ route('admin.transactions.paid', $payment) }}" class="inline-form"
                                              data-confirm="Approve {{ $payment->transaction_id }}: confirm that {{ $payment->currency }} {{ number_format($payment->amount, 2) }} was received?">
                                            @csrf
                                            <button type="submit" class="btn btn--sm btn--primary" title="{{ __('Approve (mark paid)') }}">{{ __('Approve') }}</button>
                                        </form>
                                    @endif
                                    @if ($payment->status->value === 'paid')
                                        {{-- Reversing a paid payment needs a reason: done on the detail page. --}}
                                        <a href="{{ route('admin.transactions.show', $payment) }}#review" class="btn btn--sm btn--danger" title="{{ __('Rejecting a paid payment needs a reason') }}">{{ __('Reject…') }}</a>
                                    @elseif ($payment->status->value !== 'failed')
                                        <form method="POST" action="{{ route('admin.transactions.failed', $payment) }}" class="inline-form"
                                              data-confirm="Reject {{ $payment->transaction_id }} ({{ $payment->currency }} {{ number_format($payment->amount, 2) }})?">
                                            @csrf
                                            <button type="submit" class="btn btn--sm btn--danger" title="{{ __('Reject (mark failed)') }}">{{ __('Reject') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManage ? 11 : 10 }}" class="empty">{{ __('No transactions match these filters.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>
@endsection
