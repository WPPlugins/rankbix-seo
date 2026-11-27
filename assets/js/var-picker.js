/* Rank Bix SEO - "Insert variable" menu for SEO titles, descriptions and templates.
 * A button with class rbs-var-btn, data-target (field id) and data-scope (post, archive or site) opens the menu.
 * Data: rankbixSeoVars (RankBixSEO_Meta::var_picker_data()). */
(function () {
    'use strict';
    var cfg  = window.rankbixSeoVars || {};
    var t    = cfg.i18n || {};
    var open = null; // { menu, btn }

    function close(focusBtn) {
        if (!open) return;
        var btn = open.btn;
        open.menu.parentNode && open.menu.parentNode.removeChild(open.menu);
        btn.setAttribute('aria-expanded', 'false');
        open = null;
        document.removeEventListener('mousedown', outside, true);
        if (focusBtn) btn.focus();
    }

    function outside(e) {
        if (open && !open.menu.contains(e.target) && !open.btn.contains(e.target)) close(false);
    }

    // Put the token at the cursor with a space on each side where needed, then tell the field it changed.
    function insert(field, token) {
        var v = field.value;
        var s = typeof field.selectionStart === 'number' ? field.selectionStart : v.length;
        var e = typeof field.selectionEnd === 'number' ? field.selectionEnd : v.length;
        var before = v.slice(0, s), after = v.slice(e);
        var pre  = before && !/\s$/.test(before) ? ' ' : '';
        var post = after && !/^\s/.test(after) ? ' ' : '';
        field.value = before + pre + token + post + after;
        var pos = (before + pre + token + post).length;
        field.focus();
        try { field.setSelectionRange(pos, pos); } catch (err) {}
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    function item(label, token, field) {
        var b = el('button', 'rbs-var-item');
        b.type = 'button';
        b.setAttribute('role', 'menuitem');
        b.setAttribute('data-search', (label + ' ' + token).toLowerCase());
        b.appendChild(el('span', 'rbs-var-label', label));
        b.appendChild(el('code', 'rbs-var-token', token));
        b.addEventListener('click', function () { insert(field, token); close(false); });
        return b;
    }

    function build(btn, field) {
        var scope = btn.getAttribute('data-scope') || 'post';
        var menu  = el('div', 'rbs-var-menu');
        menu.setAttribute('role', 'menu');

        var search = el('input', 'rbs-var-search');
        search.type = 'search';
        search.placeholder = t.search || 'Search variables';
        search.setAttribute('aria-label', t.search || 'Search variables');
        menu.appendChild(search);

        var list = el('div', 'rbs-var-list');
        menu.appendChild(list);

        list.appendChild(el('div', 'rbs-var-head', t.vars || 'Variables'));
        (cfg.list || []).forEach(function (v) {
            // The homepage has no post or archive of its own: only site-wide variables fit there.
            if (scope === 'site' ? v.scope !== 'all' : (v.scope !== 'all' && v.scope !== scope)) return;
            list.appendChild(item(v.label, v.token, field));
        });

        if (scope !== 'site') {
            list.appendChild(el('div', 'rbs-var-head', t.fields || 'Custom fields'));
            (cfg.fields || []).forEach(function (key) { list.appendChild(item(key, '%cf_' + key + '%', field)); });

            // Any field name, also one not used yet (a field added later, or on other posts).
            // A div, not a form: the menu sits inside the post or settings form, and Enter must not submit it.
            var other = el('div', 'rbs-var-other');
            var name  = el('input', 'rbs-var-other-input');
            name.type = 'text';
            name.placeholder = t.other || 'Other custom field name';
            name.setAttribute('aria-label', t.other || 'Other custom field name');
            var add = el('button', 'rankbix-seo-btn rankbix-seo-sm', t.add || 'Insert');
            add.type = 'button';
            other.appendChild(name);
            other.appendChild(add);
            function addOther() {
                var key = name.value.trim().replace(/[^A-Za-z0-9_-]/g, '');
                if (!key) { name.focus(); return; }
                insert(field, '%cf_' + key + '%');
                close(false);
            }
            add.addEventListener('click', addOther);
            name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addOther(); } });
            menu.appendChild(other);
            if (t.help) menu.appendChild(el('p', 'rbs-var-help', t.help));
        }

        var none = el('div', 'rbs-var-none', t.none || 'No matching variables');
        none.hidden = true;
        list.appendChild(none);

        search.addEventListener('input', function () {
            var q = search.value.trim().toLowerCase(), shown = 0;
            list.querySelectorAll('.rbs-var-item').forEach(function (b) {
                var hit = !q || b.getAttribute('data-search').indexOf(q) !== -1;
                b.hidden = !hit;
                if (hit) shown++;
            });
            list.querySelectorAll('.rbs-var-head').forEach(function (h) { h.hidden = !!q; });
            none.hidden = shown > 0;
        });

        // Arrow keys move through the visible items; Escape closes and returns to the button.
        menu.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
            if (e.key === 'Enter' && e.target === search) { e.preventDefault(); return; } // never submit the page form
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
            var items = Array.prototype.filter.call(list.querySelectorAll('.rbs-var-item'), function (b) { return !b.hidden; });
            if (!items.length) return;
            e.preventDefault();
            var i = items.indexOf(document.activeElement);
            i = e.key === 'ArrowDown' ? (i + 1) % items.length : (i <= 0 ? items.length - 1 : i - 1);
            items[i].focus();
        });

        return { menu: menu, search: search };
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.rbs-var-btn') : null;
        if (!btn) return;
        e.preventDefault();
        if (open && open.btn === btn) { close(true); return; }
        close(false);
        var field = document.getElementById(btn.getAttribute('data-target'));
        if (!field) return;
        var b = build(btn, field);
        // The menu sits in the field wrapper (position: relative) so it scrolls with the field.
        var row = btn.closest('.rbs-var-field') || btn.parentNode;
        row.appendChild(b.menu);
        btn.setAttribute('aria-expanded', 'true');
        open = { menu: b.menu, btn: btn };
        document.addEventListener('mousedown', outside, true);
        b.search.focus();
    });
})();
