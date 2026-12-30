{{-- Light / dark switch. Params: $float (bool) pins it to the top-right corner (login pages). --}}
<button type="button" @class(['theme-toggle', 'theme-toggle--float' => $float ?? false]) data-theme-toggle
        title="{{ __('Light / dark theme') }}" aria-label="{{ __('Light / dark theme') }}">
    <svg class="theme-toggle__moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
    <svg class="theme-toggle__sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
</button>
<script>
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        if (btn.dataset.bound) { return; }
        btn.dataset.bound = '1';
        btn.addEventListener('click', function () {
            var root = document.documentElement;
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('zpTheme', next); } catch (e) {}
        });
    });
</script>
