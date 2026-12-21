/* Rank Bix SEO - light / dark switch and the sidebar collapse button for Rank Bix admin screens. Both saved per user. The dark
   stylesheet is only downloaded the first time someone switches to dark. */
(function () {
    var cfg = window.rankbixSeoTheme;
    if (!cfg) return;

    function ensureCss() {
        if (document.getElementById('rankbix-seo-dark-css')) return;
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.id = 'rankbix-seo-dark-css';
        link.href = cfg.css;
        document.head.appendChild(link);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-rbs-theme]');
        if (!btn) return;
        var dark = !document.body.classList.contains('rbs-theme-dark');
        if (dark) ensureCss();
        document.body.classList.toggle('rbs-theme-dark', dark);
        document.querySelectorAll('[data-rbs-theme]').forEach(function (b) {
            b.setAttribute('aria-pressed', dark ? 'true' : 'false');
            var label = b.querySelector('.rbs-theme-label');
            if (label) label.textContent = dark ? cfg.light : cfg.dark;
        });
        var body = new URLSearchParams();
        body.append('action', 'rankbix_seo_set_theme');
        body.append('nonce', cfg.nonce);
        body.append('theme', dark ? 'dark' : 'light');
        fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
    });

    // Collapse the Rank Bix sidebar to icons only, or expand it again. Saved per user; the server sets the
    // body class on the next page load, so it never jumps.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-rbs-side]');
        if (!btn) return;
        var folded = !document.body.classList.contains('rbs-side-folded');
        document.body.classList.toggle('rbs-side-folded', folded);
        var text = folded ? cfg.unfold : cfg.fold;
        btn.setAttribute('aria-expanded', folded ? 'false' : 'true');
        btn.setAttribute('data-rbs-tip', text);
        var label = btn.querySelector('.rankbix-seo-nav-label');
        if (label) label.textContent = text;
        var body = new URLSearchParams();
        body.append('action', 'rankbix_seo_set_side');
        body.append('nonce', cfg.nonce);
        body.append('folded', folded ? '1' : '0');
        fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
    });
})();
