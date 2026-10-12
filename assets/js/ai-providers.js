/* Rank Bix SEO - AI Content: provider connection test */
(function () {
    var cfg = window.rankbixAiProviders;
    var root = document.querySelector('.rbs-ai-providers');
    if (!cfg || !root) return;

    root.addEventListener('click', function (e) {
        var btn = e.target.closest('.rbs-ai-test');
        if (!btn) return;
        var row = btn.closest('.rbs-ai-row');
        var out = row.querySelector('.rbs-ai-result');
        var body = new URLSearchParams();
        body.append('action', 'rankbix_seo_ai_test_provider');
        body.append('nonce', cfg.nonce);
        body.append('provider', row.getAttribute('data-provider'));

        btn.disabled = true;
        out.className = 'rbs-ai-result';
        out.textContent = cfg.i18n.testing;
        fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                out.classList.add(res && res.success ? 'is-ok' : 'is-err');
                out.textContent = res && res.data ? res.data : cfg.i18n.failed;
            })
            .catch(function () {
                out.classList.add('is-err');
                out.textContent = cfg.i18n.failed;
            })
            .then(function () { btn.disabled = false; });
    });
})();
