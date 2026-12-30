@extends('layouts.admin')

@section('title', $merchant->name.' · Downline')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $merchant->name }}</h1>
            <p>
                <span class="mono">{{ $merchant->merchant_code }}</span>
                @if ($merchant->agent) {{ __('· Agent:') }} {{ $merchant->agent->name }}@endif
                · <span class="badge badge--inactive">{{ __('View only') }}</span>
            </p>
        </div>
        <a href="{{ route('admin.downline.index') }}" class="btn">{{ __('Back') }}</a>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Transaction') }}</th>
                    <th>{{ __('Order') }}</th>
                    <th class="num">{{ __('Amount') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Created') }}</th>
                    <th>{{ __('Paid') }}</th>
                    <th>{{ __('Callback') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td class="mono">{{ $p->transaction_id }}<div class="muted mono" style="font-size: .72rem">{{ $p->payment_id }}</div></td>
                        <td class="mono">{{ $p->order_id }}</td>
                        <td class="num">{{ $p->currency }} {{ number_format($p->amount, 2) }}</td>
                        <td><span class="badge badge--{{ $p->status->value }}">{{ __($p->status->label()) }}</span></td>
                        <td class="nowrap">{{ $p->created_at->timezone('Asia/Karachi')->format('m-d H:i:s') }}</td>
                        <td class="nowrap">{{ $p->paid_at?->timezone('Asia/Karachi')->format('m-d H:i:s') ?? '—' }}</td>
                        <td class="nowrap">
                            @if ($p->callback_sent_at)
                                <span style="color: var(--success)">✓ {{ $p->callback_sent_at->timezone('Asia/Karachi')->format('m-d H:i') }}</span>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No payments yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>

    <p class="hint" style="margin-top: 1rem">{{ __('Read-only — no actions are available here. Callback shows when a signed callback was delivered to the merchant.') }}</p>
@endsection
