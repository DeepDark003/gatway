@php
    use App\Support\Permissions;
    $values = (array) ($values ?? []);
    $placeholders = (array) ($placeholders ?? []);
@endphp
<div class="grid grid-2">
    @foreach (Permissions::LIMITS as $key => [$label, $hint])
        <div class="form-row">
            <label for="limit_{{ $key }}">{{ __($label) }}</label>
            <input id="limit_{{ $key }}" type="number" name="limits[{{ $key }}]" min="0" step="{{ str_starts_with($key, 'accounts') ? '1' : '0.01' }}"
                   value="{{ old('limits.'.$key, $values[$key] ?? '') }}"
                   placeholder="{{ array_key_exists($key, $placeholders) ? ($placeholders[$key] === null ? __('No limit') : $placeholders[$key]) : __('No limit') }}">
            <div class="hint">{{ __($hint) }}</div>
        </div>
    @endforeach
</div>
