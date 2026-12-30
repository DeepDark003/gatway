<script>
    // Eye button: show / hide the password while typing it.
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!input) return;
        var labels = { show: @json(__('Show password')), hide: @json(__('Hide password')) };

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            var label = show ? labels.hide : labels.show;
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', label);
            btn.title = label;
            input.focus();
        });

        // Hide it again before sending, so the browser still treats it as a password.
        if (input.form) {
            input.form.addEventListener('submit', function () { input.type = 'password'; });
        }
    });
</script>
