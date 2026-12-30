@extends('layouts.admin')

@section('title', 'Staff activity')

@section('content')
    @php($badge = [
        'login' => 'active', 'logout' => 'inactive', 'login_failed' => 'danger',
        'page' => 'info', 'action' => 'success', 'denied' => 'warning',
    ])
    <div class="page-head">
        <div>
            <h1>{{ __('Staff activity') }}</h1>
            <p>{{ __('When each staff member signed in or out, from which IP and device, which pages they opened and what they did. Only you (Super Admin) can see this. Kept for') }} {{ __(':days days.', ['days' => $keepDays]) }}</p>
        </div>
    </div>

    @if ($team)
        <div class="card">
            <div class="card-head"><h2>{{ __('Team today') }}</h2></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Staff') }}</th><th>{{ __('Last sign-in') }}</th><th>{{ __('Last seen') }}</th><th class="text-right">{{ __('Pages') }}</th><th class="text-right">{{ __('Actions') }}</th><th class="text-right">{{ __('Blocked / failed') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($team as $row)
                        @php($u = $row['user'])
                        @php($t = $row['today'])
                        <tr>
                            <td>
                                <strong>{{ $u->name }}</strong>
                                <div class="muted">{{ __($u->roleLabel()) }}@unless ($u->is_active) {{ __('· Disabled') }} @endunless</div>
                            </td>
                            <td class="nowrap">
                                @if ($row['last_login'])
                                    {{ $row['last_login']->created_at->format('m-d H:i') }}
                                    <div class="muted mono">{{ $row['last_login']->ip }}@if ($row['last_login']->device()) · {{ $row['last_login']->device() }}@endif</div>
                                @else
                                    <span class="muted">{{ __('Never') }}</span>
                                @endif
                            </td>
                            <td class="nowrap">{{ $row['last_seen']?->diffForHumans() ?? '—' }}</td>
                            <td class="text-right">{{ $t['page'] ?? 0 }}</td>
                            <td class="text-right">{{ $t['action'] ?? 0 }}</td>
                            <td class="text-right">{{ ($t['denied'] ?? 0) + ($t['login_failed'] ?? 0) }}</td>
                            <td class="text-right"><a href="{{ route('admin.staff-activity.index', ['user_id' => $u->id]) }}" class="btn btn--sm">{{ __('View all') }}</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="user_id">{{ __('Staff') }}</label>
                    <select id="user_id" name="user_id">
                        <option value="">{{ __('Everyone') }}</option>
                        @foreach ($staff as $s)
                            <option value="{{ $s->id }}" @selected((string) request('user_id') === (string) $s->id)>{{ $s->name }} ({{ __($s->roleLabel()) }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="type">{{ __('What') }}</label>
                    <select id="type" name="type">
                        <option value="">{{ __('Everything') }}</option>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected(request('type') === $key)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="ip">IP</label>
                    <input id="ip" type="text" name="ip" value="{{ request('ip') }}" placeholder="{{ __('e.g. 39.45.') }}">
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
                <a href="{{ route('admin.staff-activity.index') }}" class="btn">{{ __('Reset') }}</a>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Staff') }}</th><th>{{ __('What') }}</th><th>{{ __('Page / action') }}</th><th>{{ __('Result') }}</th><th>{{ __('IP / device') }}</th></tr></thead>
                <tbody>
                @forelse ($activities as $a)
                    <tr>
                        <td class="nowrap">{{ $a->created_at->format('Y-m-d H:i:s') }}</td>
                        <td>
                            @if ($a->user)
                                {{ $a->user->name }}
                                <div class="muted">{{ __($a->user->roleLabel()) }}</div>
                            @else
                                <span class="muted">{{ $a->email ?? __('Unknown') }}</span>
                            @endif
                        </td>
                        <td><span class="badge badge--{{ $badge[$a->type] ?? 'info' }}">{{ __($a->typeLabel()) }}</span></td>
                        <td>
                            @if ($a->route)
                                {{ $a->routeLabel() }}
                            @elseif ($a->type === 'login_failed' && $a->email)
                                {{ $a->email }}
                            @else
                                <span class="muted">—</span>
                            @endif
                            @if ($a->path)
                                <div class="muted mono">{{ $a->method }} {{ \Illuminate\Support\Str::limit($a->path, 80) }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($a->outcome === 'ok')
                                <span class="badge badge--success">{{ __('Done') }}</span>
                            @elseif ($a->outcome === 'failed')
                                <span class="badge badge--danger">{{ __('Failed') }}</span>
                            @elseif ($a->outcome === 'denied')
                                <span class="badge badge--warning">{{ __('No permission') }}</span>
                            @elseif ($a->type === 'page')
                                <span class="muted">{{ __('Viewed') }}</span>
                            @endif
                            @if ($a->note)
                                <div class="muted">{{ $a->note }}</div>
                            @endif
                        </td>
                        <td class="nowrap">
                            <span class="mono">{{ $a->ip ?? '—' }}</span>
                            @if ($a->device())<div class="muted">{{ $a->device() }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No staff activity yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $activities->links() }}
    </div>
@endsection
