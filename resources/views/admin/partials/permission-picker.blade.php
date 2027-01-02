@php
    use App\Support\Permissions;
    $pickerId = $pickerId ?? 'perm-picker';
    $selected = (array) ($selected ?? []);
@endphp
<div class="perm-picker" id="{{ $pickerId }}">
    <p class="hint mt-0">
        <button type="button" class="btn btn--sm" data-perm-all="1">{{ __('Tick all') }}</button>
        <button type="button" class="btn btn--sm" data-perm-all="0">{{ __('Clear all') }}</button>
        <span class="muted">{{ __('Anything not ticked is hidden and blocked.') }}</span>
    </p>
    <div class="perm-groups">
        @foreach (Permissions::GROUPS as $group => $perms)
            <div class="perm-group" data-perm-group>
                <div class="perm-group-title">{{ __($group) }}
                    <span class="perm-group-tools"><button type="button" class="link-btn" data-perm-set="1">{{ __('All') }}</button> · <button type="button" class="link-btn" data-perm-set="0">{{ __('None') }}</button></span>
                </div>
                @foreach ($perms as $key => $label)
                    <label class="checkbox"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selected, true))> {{ __($label) }}</label>
                @endforeach
            </div>
        @endforeach
    </div>
</div>
<script>
(function () {
    var box = document.getElementById(@js($pickerId));
    if (!box) return;
    function setAll(scope, on) { scope.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = on; }); }
    box.querySelectorAll('[data-perm-all]').forEach(function (btn) {
        btn.addEventListener('click', function () { setAll(box, btn.getAttribute('data-perm-all') === '1'); });
    });
    box.querySelectorAll('[data-perm-set]').forEach(function (btn) {
        btn.addEventListener('click', function () { setAll(btn.closest('[data-perm-group]'), btn.getAttribute('data-perm-set') === '1'); });
    });
})();
</script>
