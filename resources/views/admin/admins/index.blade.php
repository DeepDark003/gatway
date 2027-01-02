@extends('layouts.admin')

@section('title', 'Staff & Roles')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Staff & roles') }}</h1>
            <p>{{ __('Super admins, managers and agents who can sign in to this panel, and what each can do.') }}</p>
        </div>
        <a href="{{ route('admin.admins.create') }}" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('Add staff') }}</a>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Role') }}</th>
                    <th>{{ __('Supervisor') }}</th>
                    <th>{{ __('Access') }}</th>
                    <th>{{ __('Pay') }}</th>
                    <th>{{ __('Last sign-in') }}</th>
                    <th>{{ __('State') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($users as $u)
                    <tr>
                        <td>
                            <strong>{{ $u->name }}</strong>
                            <div class="muted">{{ $u->email }}</div>
                        </td>
                        <td><span class="badge badge--{{ $u->isAdminLevel() ? 'active' : ($u->isManager() ? 'warning' : 'inactive') }}">{{ __($u->roleLabel()) }}</span></td>
                        <td>{{ $u->parent?->name ?? '—' }}</td>
                        <td>
                            @if ($u->isSuperAdmin())
                                <span class="muted">{{ __('Full access') }}</span>
                            @else
                                {{ count($u->effectivePermissions()) }} {{ __('permission(s)') }}
                                <div class="muted">{{ $u->followsRole() ? __('from role') : __('custom') }}</div>
                            @endif
                        </td>
                        <td class="nowrap">
                            @php($bits = [])
                            @if ($u->salary > 0)@php($bits[] = 'PKR '.number_format($u->salary, 0).'/mo')@endif
                            @if ($u->payin_commission > 0)@php($bits[] = 'In '.rtrim(rtrim(number_format($u->payin_commission, 2), '0'), '.').'%')@endif
                            @if ($u->payout_commission > 0)@php($bits[] = 'Out '.rtrim(rtrim(number_format($u->payout_commission, 2), '0'), '.').'%')@endif
                            {{ $bits ? implode(' · ', $bits) : '—' }}
                        </td>
                        <td class="nowrap">
                            {{ $u->last_login_at?->diffForHumans() ?? __('Never') }}
                            @if ($u->last_login_ip)<div class="muted mono">{{ $u->last_login_ip }}</div>@endif
                        </td>
                        <td><span class="badge badge--{{ $u->is_active ? 'active' : 'inactive' }}">{{ $u->is_active ? __('Active') : __('Disabled') }}</span></td>
                        <td class="text-right nowrap">
                            <a href="{{ route('admin.staff-activity.index', ['user_id' => $u->id]) }}" class="btn btn--sm">{{ __('Activity') }}</a>
                            <a href="{{ route('admin.admins.edit', $u) }}" class="btn btn--sm">{{ __('Edit') }}</a>
                            @unless ($u->is(auth()->user()))
                                <form method="POST" action="{{ route('admin.admins.toggle', $u) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="btn btn--sm {{ $u->is_active ? 'btn--danger' : '' }}">{{ $u->is_active ? __('Disable') : __('Enable') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
