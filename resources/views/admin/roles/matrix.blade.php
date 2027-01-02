@extends('layouts.admin')

@section('title', 'Permissions overview')

@php
    use App\Support\Permissions;
    $total = count(Permissions::all());
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Permissions overview') }}</h1>
            <p>{{ __('Every role side by side. Switch a permission on or off and it applies at once to everyone on that role. Only the Super Admin sees this page.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.roles.index') }}" class="btn">{{ __('Roles list') }}</a>
            <a href="{{ route('admin.proposals.edit') }}" class="btn">{{ __('Public roles page') }}</a>
            <a href="{{ route('admin.roles.create') }}" class="btn btn--primary"><x-icon name="plus" :size="16" /> {{ __('New role') }}</a>
        </div>
    </div>

    <div class="matrix-toast" id="matrix-toast" role="status" aria-live="polite"></div>

    {{-- Who is on which role --}}
    <div class="card">
        <div class="card-head"><h2>{{ __('Who is on which role') }}</h2></div>
        <div class="card-body">
            <div class="role-people">
                <div class="role-people__col">
                    <div class="role-people__head"><strong>{{ __('Super Admin') }}</strong> <span class="muted">· {{ __('full access') }}</span></div>
                    @foreach ($superAdmins as $u)<span class="chip">{{ $u->name }}</span>@endforeach
                </div>
                @foreach ($roles as $role)
                    <div class="role-people__col">
                        <div class="role-people__head"><strong>{{ $role->name }}</strong> <span class="muted">· {{ __($role->levelLabel()) }}</span></div>
                        @forelse ($role->users as $u)
                            <a class="chip {{ $u->permissions !== null ? 'chip--custom' : '' }} {{ $u->is_active ? '' : 'chip--off' }}" href="{{ route('admin.admins.edit', $u) }}"
                               title="{{ $u->permissions !== null ? __('Has custom permissions: role switches do not change this person.') : __('Follows the role') }}">{{ $u->name }}</a>
                        @empty
                            <span class="muted">{{ __('Nobody yet') }}</span>
                        @endforelse
                    </div>
                @endforeach
            </div>
            @if ($customStaff->isNotEmpty())
                <div class="alert alert--warning" style="margin: 14px 0 0">
                    <strong>{{ __('These people have custom permissions, so the switches below do not change them:') }}</strong>
                    <div class="custom-staff">
                        @foreach ($customStaff as $u)
                            <span class="custom-staff__item">
                                {{ $u->name }} <span class="muted">({{ $u->staffRole?->name ?? __($u->roleLabel()) }}, {{ count($u->permissions ?? []) }} {{ __('permission(s)') }})</span>
                                @if ($u->staffRole)
                                    <form method="POST" action="{{ route('admin.admins.follow-role', $u) }}" class="inline-form" data-confirm="{{ __('Replace this person\'s custom permissions with the role\'s?') }}">
                                        @csrf
                                        <button type="submit" class="btn btn--sm">{{ __('Follow role') }}</button>
                                    </form>
                                @endif
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Permission switches --}}
    <div class="card">
        <div class="card-head"><h2>{{ __('Permissions') }}</h2></div>
        <div class="matrix-wrap">
            <table class="matrix" id="perm-matrix">
                <thead>
                <tr>
                    <th class="matrix__name">{{ __('Permission') }}</th>
                    <th class="matrix__role">{{ __('Super Admin') }}<div class="muted">{{ $total }} / {{ $total }}</div></th>
                    @foreach ($roles as $role)
                        <th class="matrix__role">
                            <a href="{{ route('admin.roles.edit', $role) }}">{{ $role->name }}</a>
                            <div class="muted"><span data-count="{{ $role->id }}">{{ count($role->permissionList()) }}</span> / {{ $total }}</div>
                        </th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach (Permissions::GROUPS as $group => $perms)
                    <tr class="matrix__group">
                        <td>{{ __($group) }}</td>
                        <td></td>
                        @foreach ($roles as $role)
                            <td>
                                <button type="button" class="link-btn" data-group-set="1" data-role="{{ $role->id }}" data-keys="{{ implode(',', array_keys($perms)) }}">{{ __('All') }}</button>
                                ·
                                <button type="button" class="link-btn" data-group-set="0" data-role="{{ $role->id }}" data-keys="{{ implode(',', array_keys($perms)) }}">{{ __('None') }}</button>
                            </td>
                        @endforeach
                    </tr>
                    @foreach ($perms as $key => $label)
                        <tr>
                            <td class="matrix__name">{{ __($label) }}<div class="matrix__key">{{ $key }}</div></td>
                            <td><label class="switch is-locked" title="{{ __('Super Admin always has everything') }}"><input type="checkbox" checked disabled><span></span></label></td>
                            @foreach ($roles as $role)
                                <td>
                                    <label class="switch" title="{{ $role->name }}: {{ __($label) }}">
                                        <input type="checkbox" data-role="{{ $role->id }}" data-key="{{ $key }}" @checked(in_array($key, $role->permissionList(), true))>
                                        <span></span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Limits + approval contact --}}
    <div class="card" id="limits">
        <div class="card-head"><h2>{{ __('Limits & approval contact') }}</h2></div>
        <form method="POST" action="{{ route('admin.roles.matrix.limits') }}">
            @csrf
            @method('PUT')
            <div class="matrix-wrap">
                <table class="matrix">
                    <thead>
                    <tr>
                        <th class="matrix__name">{{ __('Limit') }}</th>
                        <th class="matrix__role">{{ __('Super Admin') }}</th>
                        @foreach ($roles as $role)<th class="matrix__role">{{ $role->name }}</th>@endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach (Permissions::LIMITS as $key => [$label, $hint])
                        <tr>
                            <td class="matrix__name">{{ __($label) }}<div class="matrix__hint">{{ __($hint) }}</div></td>
                            <td class="muted">{{ __('No limit') }}</td>
                            @foreach ($roles as $role)
                                <td><input type="number" class="matrix__input" name="limits[{{ $role->id }}][{{ $key }}]" min="0" step="{{ str_starts_with($key, 'accounts') ? '1' : '0.01' }}"
                                           value="{{ old('limits.'.$role->id.'.'.$key, $role->limit($key)) }}" placeholder="{{ __('No limit') }}"></td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <td class="matrix__name">{{ __('Approval contact (Telegram)') }}<div class="matrix__hint">{{ __('Shown to staff on this role when they need approval.') }}</div></td>
                        <td class="muted">—</td>
                        @foreach ($roles as $role)
                            <td><input type="text" class="matrix__input" name="contact[{{ $role->id }}]" maxlength="64" value="{{ old('contact.'.$role->id, $role->contact_telegram) }}" placeholder="@zpay_admin"></td>
                        @endforeach
                    </tr>
                    </tbody>
                </table>
            </div>
            <div class="card-body" style="padding-top: 12px">
                <button type="submit" class="btn btn--primary">{{ __('Save limits') }}</button>
                <span class="hint">{{ __('Empty = no limit. A person can still get their own limit on their staff page.') }}</span>
            </div>
        </form>
    </div>

    <script>
    (function () {
        var table = document.getElementById('perm-matrix');
        var toast = document.getElementById('matrix-toast');
        var token = @js(csrf_token());
        var url = @js(route('admin.roles.permissions', ['role' => '__ID__']));
        var timer;

        function say(text, bad) {
            toast.textContent = text;
            toast.className = 'matrix-toast is-on' + (bad ? ' is-bad' : '');
            clearTimeout(timer);
            timer = setTimeout(function () { toast.className = 'matrix-toast'; }, 1800);
        }

        function send(roleId, keys, on, boxes) {
            boxes.forEach(function (b) { b.disabled = true; });
            return fetch(url.replace('__ID__', roleId), {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest'},
                body: JSON.stringify({keys: keys, on: on ? 1 : 0})
            }).then(function (r) {
                if (!r.ok) throw new Error(r.status);
                return r.json();
            }).then(function (json) {
                boxes.forEach(function (b) { b.checked = on; });
                var c = table.querySelector('[data-count="' + roleId + '"]');
                if (c) c.textContent = json.count;
                say(@js(__('Saved')));
            }).catch(function () {
                boxes.forEach(function (b) { b.checked = !on; });
                say(@js(__('Not saved. Reload the page and try again.')), true);
            }).finally(function () {
                boxes.forEach(function (b) { b.disabled = false; });
            });
        }

        table.addEventListener('change', function (e) {
            var box = e.target;
            if (!box.matches('input[data-key]')) return;
            send(box.getAttribute('data-role'), [box.getAttribute('data-key')], box.checked, [box]);
        });

        table.querySelectorAll('[data-group-set]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var role = btn.getAttribute('data-role');
                var keys = btn.getAttribute('data-keys').split(',');
                var on = btn.getAttribute('data-group-set') === '1';
                var boxes = keys.map(function (k) { return table.querySelector('input[data-role="' + role + '"][data-key="' + k + '"]'); }).filter(Boolean);
                send(role, keys, on, boxes);
            });
        });
    })();
    </script>
@endsection
