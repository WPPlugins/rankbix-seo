/* Rank Bix SEO - search that lists only Rank Bix screens, modules and settings.
   Opens from the header search box or the / key on Rank Bix pages. On WordPress 6.9+ the Ctrl K
   palette belongs to WordPress: the Rank Bix items are added to it too, and Ctrl K is left alone.
   Older WordPress has no such palette, so Ctrl K opens this search as well. */
(function () {
    var cfg = window.rankbixSeoCmd;
    if (!cfg || !cfg.items || !cfg.items.length) return;

    function coreStore() {
        try {
            if (window.wp && wp.coreCommands && wp.data && wp.data.dispatch) {
                var d = wp.data.dispatch('core/commands');
                if (d && d.registerCommand) return d;
            }
        } catch (e) {}
        return null;
    }

    function addToCore(store) {
        cfg.items.forEach(function (it, i) {
            if (it.s) return; // screens in the menu: WordPress lists those already
            store.registerCommand({
                name: 'rankbix-seo/' + i,
                label: cfg.i18n.prefix + it.t,
                searchLabel: it.t + ' ' + it.w + ' ' + (it.k || '') + ' ' + (it.f || '') + ' rank bix seo',
                callback: function (o) { if (o && o.close) o.close(); window.location.href = it.u; }
            });
        });
    }

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Scroll to the section whose heading starts with (or contains) text, and highlight it briefly. */
    function focusSection(text) {
        if (!text) return false;
        var want = text.toLowerCase().replace(/\s+/g, ' ').trim();
        var scope = document.querySelector('.rankbix-seo-panel.active') || document.querySelector('.rankbix-seo-main') || document;
        var nodes = scope.querySelectorAll('h2, h3, h4, legend, label, strong, summary, .rbp-audit-title');
        var hit = null, partial = null;
        for (var i = 0; i < nodes.length; i++) {
            var n = nodes[i];
            if (!n.offsetParent && n.getClientRects().length === 0) continue; // hidden
            var t = (n.textContent || '').toLowerCase().replace(/\s+/g, ' ').trim();
            if (t.indexOf(want) === 0) { hit = n; break; }
            if (!partial && t.indexOf(want) !== -1) partial = n;
        }
        hit = hit || partial;
        if (!hit) return false;
        var box = hit.closest('.rankbix-seo-card, .rbs-hf-section, .rankbix-seo-field, .postbox, section') || hit;
        box.style.scrollMarginTop = '56px';
        box.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
        box.classList.remove('rbs-focus-flash');
        void box.offsetWidth;
        box.classList.add('rbs-focus-flash');
        setTimeout(function () { box.classList.remove('rbs-focus-flash'); }, 2600);
        return true;
    }

    /* Panels switched by script (Site Audit and similar) open from a #anchor that names the panel. */
    function openPanel(id) {
        if (!id || !/^[a-z0-9_-]+$/i.test(id)) return false;
        var btn = document.querySelector('[data-panel="' + id + '"]');
        if (btn) { btn.click(); return true; }
        return false;
    }

    function onArrive() {
        openPanel(window.location.hash.replace('#', ''));
        var url = new URL(window.location.href), focus = url.searchParams.get('rbs_focus');
        if (!focus) return;
        url.searchParams.delete('rbs_focus');
        if (history.replaceState) history.replaceState(null, '', url.pathname + url.search + url.hash);
        // Let the page show its tab first, then find the section.
        setTimeout(function () { focusSection(focus); }, 120);
    }

    function start() {
        var store = coreStore();
        if (store) addToCore(store);
        ownPalette(!store);
        onArrive();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

    function ownPalette(ctrlK) {

    var scrim, input, list, shown = [], sel = 0, last = null;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text) n.textContent = text;
        return n;
    }

    function build() {
        scrim = el('div', 'rbs-cmd-scrim');
        scrim.hidden = true;
        var box = el('div', 'rbs-cmd');
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-label', cfg.i18n.title);

        var bar = el('div', 'rbs-cmd-in');
        bar.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
        input = el('input');
        input.type = 'search';
        input.id = 'rbs-cmd-input';
        input.placeholder = cfg.i18n.placeholder;
        input.setAttribute('aria-label', cfg.i18n.title);
        input.setAttribute('aria-controls', 'rbs-cmd-list');
        input.setAttribute('autocomplete', 'off');
        bar.appendChild(input);
        bar.appendChild(el('kbd', '', 'Esc'));

        list = el('ul');
        list.id = 'rbs-cmd-list';
        list.setAttribute('role', 'listbox');

        var foot = el('div', 'rbs-cmd-foot');
        foot.innerHTML = '<span><kbd>&uarr;</kbd> <kbd>&darr;</kbd> ' + cfg.i18n.move + '</span><span><kbd>Enter</kbd> ' + cfg.i18n.open + '</span><span><kbd>Esc</kbd> ' + cfg.i18n.close + '</span>';

        box.appendChild(bar);
        box.appendChild(list);
        box.appendChild(foot);
        scrim.appendChild(box);
        document.body.appendChild(scrim);

        input.addEventListener('input', function () { sel = 0; render(); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); sel = Math.min(sel + 1, shown.length - 1); render(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); sel = Math.max(sel - 1, 0); render(); }
            else if (e.key === 'Enter') { e.preventDefault(); go(sel); }
        });
        list.addEventListener('click', function (e) {
            var li = e.target.closest('li[data-i]');
            if (li) go(parseInt(li.getAttribute('data-i'), 10));
        });
        list.addEventListener('mousemove', function (e) {
            var li = e.target.closest('li[data-i]');
            if (li && +li.getAttribute('data-i') !== sel) { sel = +li.getAttribute('data-i'); render(); }
        });
        scrim.addEventListener('click', function (e) { if (e.target === scrim) close(); });
    }

    function match(item, words) {
        var hay = (item.t + ' ' + item.w + ' ' + (item.k || '') + ' ' + (item.f || '')).toLowerCase();
        for (var i = 0; i < words.length; i++) if (hay.indexOf(words[i]) === -1) return false;
        return true;
    }

    function render() {
        var q = input.value.toLowerCase().trim(), words = q ? q.split(/\s+/) : [];
        shown = cfg.items.filter(function (it) { return match(it, words); });
        // Names that start with the search come first.
        if (q) shown.sort(function (a, b) { return (b.t.toLowerCase().indexOf(q) === 0) - (a.t.toLowerCase().indexOf(q) === 0); });
        shown = shown.slice(0, 10);
        sel = Math.min(sel, Math.max(shown.length - 1, 0));
        list.innerHTML = '';
        if (!shown.length) {
            var none = el('li', 'rbs-cmd-empty', cfg.i18n.empty);
            list.appendChild(none);
            input.removeAttribute('aria-activedescendant');
            return;
        }
        shown.forEach(function (it, i) {
            var li = el('li', i === sel ? 'is-sel' : '');
            li.id = 'rbs-cmd-opt-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', i === sel ? 'true' : 'false');
            li.setAttribute('data-i', i);
            li.appendChild(el('span', 'rbs-cmd-what', it.t));
            li.appendChild(el('span', 'rbs-cmd-where', it.w));
            list.appendChild(li);
        });
        input.setAttribute('aria-activedescendant', 'rbs-cmd-opt-' + sel);
        var cur = list.children[sel];
        if (cur && cur.scrollIntoView) cur.scrollIntoView({ block: 'nearest' });
    }

    function open() {
        if (!scrim) build();
        last = document.activeElement;
        scrim.hidden = false;
        input.value = '';
        sel = 0;
        render();
        input.focus();
    }

    function close() {
        if (!scrim || scrim.hidden) return;
        scrim.hidden = true;
        if (last && last.focus) last.focus();
    }

    function go(i) {
        var it = shown[i];
        if (!it) return;
        close();
        var url = it.u;
        // Already on that screen: switch tab and highlight the section without a reload.
        try {
            var to = new URL(url, window.location.href), now = new URL(window.location.href);
            var samePage = to.pathname === now.pathname && to.searchParams.get('page') === now.searchParams.get('page')
                && (to.searchParams.get('tab') || '') === (now.searchParams.get('tab') || '');
            if (samePage) {
                var tab = to.hash.replace('#', ''), done = false;
                var btn = tab && document.querySelector('.rankbix-seo-tab[data-tab="' + tab + '"]');
                if (btn && window.rmsTab) { window.rmsTab(tab, btn); done = true; }
                else if (tab && openPanel(tab)) { done = true; }
                else if (!tab) { done = true; }
                if (done) {
                    var f = to.searchParams.get('rbs_focus');
                    if (!(f && focusSection(f))) window.scrollTo(0, 0);
                    return;
                }
            }
        } catch (err) {}
        window.location.href = url;
    }

    function typing(t) {
        return t && t.closest && (t.closest('input, textarea, select, .CodeMirror, [contenteditable="true"], .mce-content-body') !== null);
    }

    document.addEventListener('keydown', function (e) {
        var isOpen = scrim && !scrim.hidden;
        if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !isOpen && !typing(e.target)) {
            e.preventDefault();
            open();
        } else if (ctrlK && (e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) {
            // Leave the shortcut to code editors and rich text fields.
            if (e.target && e.target.closest && e.target.closest('.CodeMirror, [contenteditable="true"], .mce-content-body')) return;
            e.preventDefault();
            if (isOpen) close(); else open();
        } else if (e.key === 'Escape' && isOpen) {
            close();
        }
    });

    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-rbs-cmd-open]');
        if (b) { e.preventDefault(); open(); }
    });

    } // ownPalette
})();
