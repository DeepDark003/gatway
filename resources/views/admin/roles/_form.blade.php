@php use App\Support\Permissions; @endphp
@csrf
<div class="grid grid-2">
    <div class="form-row">
        <label for="name">{{ __('Role name') }}</label>
        <input id="name" type="text" name="name" value="{{ old('name', $role->name) }}" required maxlength="60" placeholder="{{ __('e.g. Senior agent') }}">
    </div>
    <div class="form-row">
        <label for="level">{{ __('Level') }}</label>
        <select id="level" name="level" @disabled($role->is_system)>
            @foreach (Permissions::LEVELS as $key => $label)
                <option value="{{ $key }}" @selected(old('level', $role->level) === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
        @if ($role->is_system)<input type="hidden" name="level" value="{{ $role->level }}">@endif
        <div class="hint">{{ __('Admin level sees everyone\'s work; manager and agent levels see their own downline.') }}</div>
    </div>
</div>
<div class="grid grid-2">
    <div class="form-row">
        <label for="description">{{ __('Description (optional)') }}</label>
        <input id="description" type="text" name="description" value="{{ old('description', $role->description) }}" maxlength="255">
    </div>
    <div class="form-row">
        <label for="contact_telegram">{{ __('Approval contact (Telegram username)') }}</label>
        <input id="contact_telegram" type="text" name="contact_telegram" value="{{ old('contact_telegram', $role->contact_telegram) }}" maxlength="64" placeholder="@zpay_admin">
        <div class="hint">{{ __('Shown on the panel of staff on this role when they need admin approval.') }}</div>
    </div>
</div>

<fieldset class="fieldset">
    <legend>{{ __('Limits') }}</legend>
    @include('admin.partials.limit-fields', ['values' => $role->limits ?? []])
</fieldset>

<fieldset class="fieldset">
    <legend>{{ __('Permissions') }}</legend>
    @include('admin.partials.permission-picker', ['selected' => old('permissions', $role->permissions ?? []), 'pickerId' => 'role-perms'])
</fieldset>
