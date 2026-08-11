(function () {
    var LS_KEY = 'rbx_toc';

    window.rbsTocToggle = function (btn) {
        var toc = btn.closest('.rankbix-seo-toc');
        if (!toc) return;
        var open = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        toc.classList.toggle('collapsed', open);
        try { localStorage.setItem(LS_KEY, open ? '0' : '1'); } catch (e) {}
    };

    document.addEventListener('DOMContentLoaded', function () {
        var toc = document.querySelector('.rankbix-seo-toc.collapsible');
        if (!toc) return;
        var btn = toc.querySelector('button.rankbix-seo-toc-title');
        if (!btn) return;
        try {
            if (localStorage.getItem(LS_KEY) === '0') {
                btn.setAttribute('aria-expanded', 'false');
                toc.classList.add('collapsed');
            }
        } catch (e) {}
    });
})();
