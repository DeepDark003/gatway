@extends('layouts.admin')

@section('title', 'Roles & limits')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Roles & limits') }}</h1>
            <p>{{ __('Each role is a set of permissions and limits, from the smallest to the biggest. Staff on a role get exactly what it allows; change the role and all of them change.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.admins.index') }}" class="btn">{{ __('Staff') }}</a>
            <a href="{{ route('admin.roles.matrix') }}" class="btn">{{ __('Permissions overview (switches)') }}</a>
            <a href="{{ route('admin.roles.create') }}" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('New role') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>{{ __('Role') }}</th>
                    <th>{{ __('Level') }}</th>
                    <th>{{ __('Permissions') }}</th>
                    <th>{{ __('Limits') }}</th>
                    <th>{{ __('Approval contact') }}</th>
                    <th>{{ __('Staff') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td><strong>{{ __('Super Admin') }}</strong><div class="muted">{{ __('Built in · cannot be limited') }}</div></td>
                    <td>{{ __('Super Admin') }}</td>
                    <td><span class="muted">{{ __('Everything, including staff and roles') }}</span></td>
                    <td><span class="muted">{{ __('None') }}</span></td>
                    <td>—</td>
                    <td>{{ \App\Models\User::query()->where('role', 'super_admin')->count() }}</td>
                    <td></td>
                </tr>
                @foreach ($roles as $role)
                    <tr>
                        <td>
                            <strong>{{ $role->name }}</strong>
                            @if ($role->is_system)<span class="badge">{{ __('Built in') }}</span>@endif
                            @if ($role->description)<div class="muted">{{ $role->description }}</div>@endif
                        </td>
                        <td>{{ __($role->levelLabel()) }}</td>
                        <td>{{ count($role->permissionList()) }} / {{ count(\App\Support\Permissions::all()) }}</td>
                        <td class="nowrap">
                            @php($bits = collect(\App\Support\Permissions::LIMITS)->keys()->filter(fn ($k) => $role->limit($k) !== null)->map(fn ($k) => __(\App\Support\Permissions::LIMITS[$k][0]).': '.$role->limit($k)))
                            @forelse ($bits as $bit)<div class="muted">{{ $bit }}</div>@empty<span class="muted">{{ __('No limits') }}</span>@endforelse
                        </td>
                        <td class="mono">{{ $role->contact_telegram ?: '—' }}</td>
                        <td>{{ $role->users_count }}</td>
                        <td class="text-right nowrap">
                            <a href="{{ route('admin.roles.create', ['copy' => $role->id]) }}" class="btn btn--sm">{{ __('Copy') }}</a>
                            <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn--sm">{{ __('Edit') }}</a>
                            @unless ($role->is_system)
                                <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="inline-form" data-confirm="{{ __('Delete this role?') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn--sm btn--danger">{{ __('Delete') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>{{ __('How roles work') }}</h2></div>
        <div class="card-body">
            <ul class="mt-0">
                <li>{{ __('A person follows their role, unless you give them custom permissions on their staff page.') }}</li>
                <li>{{ __('Limits can be set on the role and overridden for one person. Empty means no limit.') }}</li>
                <li>{{ __('When someone hits a limit (too many accounts, or the same bank again), the account waits for someone with "Approve accounts over a limit" and their panel shows the approval contact.') }}</li>
                <li>{{ __('Google Authenticator for merchants: who may see the QR, reset it, switch it off or issue a one-time bypass code is set per role too.') }}</li>
            </ul>
        </div>
    </div>
@endsection
