@php
    use App\Models\StaffRole;
    use App\Models\User;
    use App\Support\Permissions;
    $roles = StaffRole::query()->get()->sortBy(fn ($r) => [$r->is_system ? 0 : 1, array_search($r->level, array_keys(Permissions::LEVELS), true), $r->name])->values();
    $currentChoice = old('role', $user->isSuperAdmin() ? User::ROLE_SUPER : ($user->staff_role_id ? 'r'.$user->staff_role_id : $user->role));
    $mode = old('permissions_mode', $user->exists && $user->permissions !== null && ! $user->isSuperAdmin() ? 'custom' : 'role');
    $current = old('permissions', $user->permissions ?? ($user->staffRole?->permissionList() ?? []));
    $roleData = $roles->mapWithKeys(fn ($r) => ['r'.$r->id => [
        'permissions' => $r->permissionList(),
        'limits' => collect(Permissions::limitKeys())->mapWithKeys(fn ($k) => [$k => $r->limit($k)])->all(),
        'contact' => $r->contact_telegram,
    ]]);
@endphp
@csrf
<div class="grid grid-2">
    <div class="form-row">
        <label for="name">{{ __('Name') }}</label>
        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100">
    </div>
    <div class="form-row">
        <label for="email">{{ __('Email (login)') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="150">
    </div>
</div>

<div class="grid grid-2">
    <div class="form-row">
        <label for="role">{{ __('Role') }}</label>
        <select id="role" name="role" required>
            <option value="super_admin" @selected($currentChoice === 'super_admin')>{{ __('Super Admin (full access)') }}</option>
            @foreach ($roles as $r)
                <option value="r{{ $r->id }}" @selected($currentChoice === 'r'.$r->id || ($r->is_system && $currentChoice === $r->level))>{{ $r->name }}@if ($r->name !== $r->levelLabel()) · {{ __($r->levelLabel()) }}@endif</option>
            @endforeach
        </select>
        <div class="hint">{{ __('Roles are set up in') }} <a href="{{ route('admin.roles.index') }}">{{ __('Roles & limits') }}</a>. {{ __('Super Admin has full access and is the only one who manages staff and roles.') }}</div>
    </div>
    <div class="form-row" data-staff-only>
        <label for="parent_id">{{ __('Supervisor (optional)') }}</label>
        <select id="parent_id" name="parent_id">
            <option value="">{{ __('— None —') }}</option>
            @foreach ($managers as $m)
                <option value="{{ $m->id }}" @selected((string) old('parent_id', $user->parent_id) === (string) $m->id)>{{ $m->name }} ({{ __($m->roleLabel()) }})</option>
            @endforeach
        </select>
    </div>
</div>

<div class="grid grid-2">
    <div class="form-row">
        <label for="password">{{ __('Password') }}</label>
        <input id="password" type="password" name="password" autocomplete="new-password" @required(! $user->exists)>
        <div class="hint">@if ($user->exists){{ __('Leave blank to keep the current password.') }} @endif {{ __('At least 10 characters, letters and numbers.') }}</div>
    </div>
    <div class="form-row">
        <label for="password_confirmation">{{ __('Confirm password') }}</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" @required(! $user->exists)>
    </div>
</div>

<fieldset class="fieldset" data-staff-only>
    <legend>{{ __('Pay') }}</legend>
    <div class="grid grid-3">
        <div class="form-row">
            <label for="salary">{{ __('Monthly salary (PKR)') }}</label>
            <input id="salary" type="number" name="salary" value="{{ old('salary', $user->salary) }}" min="0" step="0.01" placeholder="{{ __('None') }}">
        </div>
        <div class="form-row">
            <label for="payin_commission">{{ __('Pay-In commission (%)') }}</label>
            <input id="payin_commission" type="number" name="payin_commission" value="{{ old('payin_commission', $user->payin_commission) }}" min="0" max="100" step="0.01" placeholder="0">
        </div>
        <div class="form-row">
            <label for="payout_commission">{{ __('Pay-Out commission (%)') }}</label>
            <input id="payout_commission" type="number" name="payout_commission" value="{{ old('payout_commission', $user->payout_commission) }}" min="0" max="100" step="0.01" placeholder="0">
        </div>
    </div>
    <p class="hint mt-0">{{ __('Set a monthly salary, a commission, or both. Commissions apply to the person\'s own merchants (used in settlement — coming next).') }}</p>
</fieldset>

<fieldset class="fieldset" data-staff-only>
    <legend>{{ __('Permissions') }}</legend>
    <label class="checkbox"><input type="radio" name="permissions_mode" value="role" @checked($mode === 'role')> <strong>{{ __('Follow the role') }}</strong> <span class="muted">{{ __('(recommended: changes to the role apply to this person too)') }}</span></label>
    <label class="checkbox"><input type="radio" name="permissions_mode" value="custom" @checked($mode === 'custom')> <strong>{{ __('Custom permissions for this person only') }}</strong></label>
    <div id="custom-perms" style="margin-top: 12px">
        @include('admin.partials.permission-picker', ['selected' => $current, 'pickerId' => 'staff-perms'])
    </div>
    <div id="role-perms-note" class="hint"></div>
</fieldset>

<fieldset class="fieldset" data-staff-only>
    <legend>{{ __('Limits for this person') }}</legend>
    <p class="hint mt-0">{{ __('Leave empty to use the role\'s limit (shown greyed). Fill in to give this person a different limit.') }}</p>
    @include('admin.partials.limit-fields', ['values' => $user->limits ?? [], 'placeholders' => []])
</fieldset>

<script id="role-data" type="application/json">@json($roleData)</script>
<script>
(function () {
    var role = document.getElementById('role');
    var data = {};
    try { data = JSON.parse(document.getElementById('role-data').textContent); } catch (e) {}
    var custom = document.getElementById('custom-perms');
    var note = document.getElementById('role-perms-note');
    var picker = document.getElementById('staff-perms');

    function mode() { var r = document.querySelector('input[name="permissions_mode"]:checked'); return r ? r.value : 'role'; }
    function sync() {
        var isSuper = role.value === 'super_admin';
        document.querySelectorAll('[data-staff-only]').forEach(function (el) { el.style.display = isSuper ? 'none' : ''; });
        var d = data[role.value] || {permissions: [], limits: {}};
        custom.style.display = mode() === 'custom' ? '' : 'none';
        note.textContent = mode() === 'role' ? @js(__('This person gets the role\'s :count permission(s).')).replace(':count', d.permissions.length) : '';
        Object.keys(d.limits || {}).forEach(function (k) {
            var input = document.getElementById('limit_' + k);
            if (input) { input.placeholder = d.limits[k] === null ? @js(__('No limit')) : @js(__('Role: ')) + d.limits[k]; }
        });
    }
    role.addEventListener('change', function () {
        var d = data[role.value];
        if (d && mode() === 'custom' && picker) {
            var any = [].some.call(picker.querySelectorAll('input[type="checkbox"]'), function (cb) { return cb.checked; });
            if (!any) { picker.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = d.permissions.indexOf(cb.value) !== -1; }); }
        }
        sync();
    });
    document.querySelectorAll('input[name="permissions_mode"]').forEach(function (r) {
        r.addEventListener('change', function () {
            var d = data[role.value];
            if (mode() === 'custom' && d && picker) {
                var any = [].some.call(picker.querySelectorAll('input[type="checkbox"]'), function (cb) { return cb.checked; });
                if (!any) { picker.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = d.permissions.indexOf(cb.value) !== -1; }); }
            }
            sync();
        });
    });
    sync();
})();
</script>
