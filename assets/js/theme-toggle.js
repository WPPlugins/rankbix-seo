/* Rank Bix SEO - light / dark switch for Rank Bix admin screens. Saved per user. The dark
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
})();
