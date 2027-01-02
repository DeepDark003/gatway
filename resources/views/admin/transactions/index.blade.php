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
        @if ($canManage)
            {{-- Bulk actions: tick rows, then approve, reject or edit them together. --}}
            <div class="bulk-bar" id="bulk-bar" hidden>
                <span class="bulk-count"><b id="bulk-n">0</b> {{ __('selected') }}</span>
                <span class="bulk-sum muted" id="bulk-sum"></span>
                <div class="actions">
                    <button type="button" class="btn btn--sm btn--primary" data-bulk-open="paid">{{ __('Mark paid') }}</button>
                    <button type="button" class="btn btn--sm btn--danger" data-bulk-open="reject">{{ __('Reject') }}</button>
                    <button type="button" class="btn btn--sm" data-bulk-open="edit">{{ __('Edit amount / fee') }}</button>
                    <button type="button" class="btn btn--sm btn--link" id="bulk-clear">{{ __('Clear') }}</button>
                </div>
            </div>
        @endif
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    @if ($canManage)<th class="check-col"><input type="checkbox" id="bulk-all" aria-label="{{ __('Select all on this page') }}"></th>@endif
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
                        @if ($canManage)
                            <td class="check-col"><input type="checkbox" class="bulk-pick" value="{{ $payment->id }}" data-status="{{ $payment->status->value }}" data-amount="{{ $payment->amount }}" aria-label="{{ __('Select') }} {{ $payment->transaction_id }}"></td>
                        @endif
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
                    <tr><td colspan="{{ $canManage ? 12 : 10 }}" class="empty">{{ __('No transactions match these filters.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>

    @if ($canManage)
        <dialog class="bulk-dialog" id="bulk-paid">
            <form method="POST" action="{{ route('admin.transactions.bulk') }}" data-bulk-form>
                @csrf
                <input type="hidden" name="action" value="paid">
                <h3>{{ __('Mark as paid') }} · <span data-bulk-n></span></h3>
                <p class="muted">{{ __('Confirm the money arrived for every ticked transaction. Already paid ones are skipped. Merchants get their callback and balance.') }}</p>
                <div class="form-row">
                    <label for="bulk-note">{{ __('Note (optional)') }}</label>
                    <input id="bulk-note" type="text" name="note" maxlength="255" placeholder="{{ __('e.g. checked in the bank statement') }}">
                </div>
                <div class="actions">
                    <button type="button" class="btn" data-bulk-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('Mark paid') }}</button>
                </div>
            </form>
        </dialog>

        <dialog class="bulk-dialog" id="bulk-reject">
            <form method="POST" action="{{ route('admin.transactions.bulk') }}" data-bulk-form>
                @csrf
                <input type="hidden" name="action" value="reject">
                <h3>{{ __('Reject') }} · <span data-bulk-n></span></h3>
                <p class="muted">{{ __('Ticked transactions are marked as failed. Already failed ones are skipped.') }}</p>
                <p class="alert alert--warning" data-bulk-paid-warn hidden>{{ __('Some ticked transactions are paid: rejecting them takes their money out of the merchant balance, so a reason is required.') }}</p>
                <div class="form-row">
                    <label for="bulk-reason">{{ __('Reason') }}</label>
                    <input id="bulk-reason" type="text" name="reason" maxlength="255" placeholder="{{ __('e.g. money never arrived') }}">
                </div>
                <div class="actions">
                    <button type="button" class="btn" data-bulk-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn--danger">{{ __('Reject') }}</button>
                </div>
            </form>
        </dialog>

        <dialog class="bulk-dialog" id="bulk-edit">
            <form method="POST" action="{{ route('admin.transactions.bulk') }}" data-bulk-form>
                @csrf
                <input type="hidden" name="action" value="edit">
                <h3>{{ __('Edit amount / fee') }} · <span data-bulk-n></span></h3>
                <p class="muted">{{ __('Only paid transactions are changed; others are skipped. Leave a box empty to keep each transaction\'s own value. Net = amount − fee, and merchant balances follow. No callback is sent.') }}</p>
                <div class="bulk-grid">
                    <div class="form-row">
                        <label for="bulk-amount">{{ __('New amount (PKR)') }}</label>
                        <input id="bulk-amount" type="number" name="amount" step="0.01" min="0.01" placeholder="{{ __('keep') }}">
                    </div>
                    <div class="form-row">
                        <label for="bulk-fee">{{ __('New fee') }}</label>
                        <div class="input-group">
                            <input id="bulk-fee" type="number" name="fee" step="0.01" min="0" placeholder="{{ __('keep') }}">
                            <select name="fee_type" aria-label="{{ __('Fee type') }}">
                                <option value="pkr">PKR</option>
                                <option value="percent">% {{ __('of amount') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <label for="bulk-edit-reason">{{ __('Reason (the merchant sees this)') }}</label>
                    <input id="bulk-edit-reason" type="text" name="reason" maxlength="255" required placeholder="{{ __('e.g. tax was not charged') }}">
                </div>
                <div class="actions">
                    <button type="button" class="btn" data-bulk-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('Save changes') }}</button>
                </div>
            </form>
        </dialog>

        <script>
            (function () {
                var picks = function () { return Array.prototype.slice.call(document.querySelectorAll('.bulk-pick')); };
                var chosen = function () { return picks().filter(function (c) { return c.checked; }); };
                var bar = document.getElementById('bulk-bar');
                var all = document.getElementById('bulk-all');

                function refresh() {
                    var sel = chosen();
                    var total = sel.reduce(function (s, c) { return s + parseFloat(c.dataset.amount || 0); }, 0);
                    bar.hidden = sel.length === 0;
                    document.getElementById('bulk-n').textContent = sel.length;
                    document.getElementById('bulk-sum').textContent = sel.length ? 'PKR ' + total.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '';
                    all.checked = sel.length > 0 && sel.length === picks().length;
                    all.indeterminate = sel.length > 0 && sel.length < picks().length;
                    picks().forEach(function (c) { c.closest('tr').classList.toggle('is-picked', c.checked); });
                }

                all.addEventListener('change', function () { picks().forEach(function (c) { c.checked = all.checked; }); refresh(); });
                picks().forEach(function (c) { c.addEventListener('change', refresh); });
                document.getElementById('bulk-clear').addEventListener('click', function () { picks().forEach(function (c) { c.checked = false; }); refresh(); });

                document.querySelectorAll('[data-bulk-open]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var sel = chosen();
                        var dlg = document.getElementById('bulk-' + btn.dataset.bulkOpen);
                        dlg.querySelectorAll('[data-bulk-n]').forEach(function (n) { n.textContent = sel.length + ' ' + (sel.length === 1 ? @json(__('transaction')) : @json(__('transactions'))); });
                        var paidPicked = sel.some(function (c) { return c.dataset.status === 'paid'; });
                        var warn = dlg.querySelector('[data-bulk-paid-warn]');
                        if (warn) {
                            warn.hidden = !paidPicked;
                            dlg.querySelector('[name=reason]').required = paidPicked;
                        }
                        dlg.showModal();
                    });
                });
                document.querySelectorAll('[data-bulk-close]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });

                // The ticked ids travel with whichever dialog is submitted.
                document.querySelectorAll('[data-bulk-form]').forEach(function (form) {
                    form.addEventListener('submit', function () {
                        form.querySelectorAll('input[name="ids[]"]').forEach(function (i) { i.remove(); });
                        chosen().forEach(function (c) {
                            var i = document.createElement('input');
                            i.type = 'hidden'; i.name = 'ids[]'; i.value = c.value;
                            form.appendChild(i);
                        });
                    });
                });
                refresh();
            })();
        </script>
    @endif
@endsection
