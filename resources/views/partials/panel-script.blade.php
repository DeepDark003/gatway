{{-- Shared behaviour of the admin and merchant panels: menu fold, menu groups,
     full screen, user menu and the visited-page tags. Param: $tagsKey (localStorage key). --}}
<script>
(function () {
    var root = document.documentElement;

    document.querySelectorAll('[data-fold]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (window.matchMedia('(max-width: 820px)').matches) {
                var t = document.getElementById('nav-toggle'); if (t) { t.checked = !t.checked; }
                return;
            }
            var mini = root.classList.toggle('sidebar-collapsed');
            try { localStorage.setItem('rqSidebar', mini ? 'mini' : 'full'); } catch (e) {}
        });
    });

    document.querySelectorAll('.nav-group-title').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var open = btn.parentElement.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.querySelectorAll('[data-fullscreen]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen && document.exitFullscreen(); }
            else if (root.requestFullscreen) { root.requestFullscreen().catch(function () {}); }
        });
    });

    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.user-menu[open]').forEach(function (d) {
            if (!d.contains(e.target)) { d.removeAttribute('open'); }
        });
    });

    // Visited-page tags (like the tab bar of Chinese admin consoles).
    var bar = document.querySelector('[data-tags]');
    if (!bar) { return; }
    var key = @json($tagsKey);
    var home = new URL(bar.getAttribute('data-home'), location.href);
    var here = location.pathname;
    var tags = [];
    try { tags = JSON.parse(localStorage.getItem(key) || '[]'); } catch (e) {}
    if (!Array.isArray(tags)) { tags = []; }
    tags = tags.filter(function (t) { return t && typeof t.p === 'string' && typeof t.t === 'string' && t.p !== home.pathname; });

    if (here !== home.pathname) {
        var found = tags.find(function (t) { return t.p === here; });
        if (found) { found.u = here + location.search; found.t = bar.getAttribute('data-title'); }
        else { tags.push({ p: here, u: here + location.search, t: bar.getAttribute('data-title') }); }
        if (tags.length > 10) { tags = tags.slice(tags.length - 10); }
    }
    function save() { try { localStorage.setItem(key, JSON.stringify(tags)); } catch (e) {} }
    save();

    function tag(url, title, active, closable) {
        var a = document.createElement('a');
        a.className = 'tag-item' + (active ? ' active' : '');
        a.href = url;
        a.appendChild(document.createTextNode(title));
        if (closable) {
            var x = document.createElement('span');
            x.className = 'tag-close';
            x.textContent = '×';
            x.setAttribute('aria-label', 'close');
            x.addEventListener('click', function (e) {
                e.preventDefault(); e.stopPropagation();
                tags = tags.filter(function (t) { return t.u !== url; });
                save();
                if (active) { location.href = tags.length ? tags[tags.length - 1].u : home.href; }
                else { a.remove(); }
            });
            a.appendChild(x);
        }
        bar.appendChild(a);
        if (active) { setTimeout(function () { a.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }, 0); }
    }
    tag(home.href, bar.getAttribute('data-home-label'), here === home.pathname, false);
    tags.forEach(function (t) { tag(t.u, t.t, t.p === here, true); });
})();
</script>
