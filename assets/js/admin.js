/* RankBix SEO - Admin Panel JS */
(function() {

    var TAB_KEY    = 'rankbix_seo_tab';
    var _activeTab = '';

    // Settings page tab switching: defined first so DOMContentLoaded can call it.
    window.rmsTab = function(id, btn) {
        document.querySelectorAll('.rankbix-seo-panel').forEach(function(p) { p.classList.remove('active'); });
        document.querySelectorAll('.rankbix-seo-tab').forEach(function(b) { b.classList.remove('active'); });
        var panel = document.getElementById('tab-' + id);
        if (panel) panel.classList.add('active');
        if (btn)   btn.classList.add('active');
        if (btn)   rmsTabIntoView(btn);
        _activeTab = id;
        try { sessionStorage.setItem(TAB_KEY, id); } catch(e) {}
        if (history.pushState) { history.pushState(null, null, '#' + id); }
        else { window.location.hash = '#' + id; }
        // Show sticky save bar only when the active panel is inside the settings form.
        var saveBar = document.querySelector('.rbs-settings-save-bar');
        if (saveBar) {
            var settingsForm = document.querySelector('form[action="options.php"]');
            var activePanel  = document.getElementById('tab-' + id);
            var insideForm   = settingsForm && activePanel && settingsForm.contains(activePanel);
            saveBar.style.display = insideForm ? '' : 'none';
        }
    };

    // The tab row scrolls sideways when it is wider than the page: keep the open tab in view and fade the edge
    // that has more tabs behind it, so a cut-off tab (".htaccess") is never the only hint.
    function rmsTabFade(bar) {
        var more = bar.scrollWidth - bar.clientWidth > 2;
        bar.classList.toggle('rbs-tabs-more-right', more && bar.scrollLeft + bar.clientWidth < bar.scrollWidth - 2);
        bar.classList.toggle('rbs-tabs-more-left', more && bar.scrollLeft > 2);
    }
    window.rmsTabIntoView = function(btn) {
        var bar = btn.closest('.rankbix-seo-tabs');
        if (!bar) return;
        var br = bar.getBoundingClientRect(), tr = btn.getBoundingClientRect();
        if (tr.right > br.right) bar.scrollLeft += tr.right - br.right + 32;
        else if (tr.left < br.left) bar.scrollLeft -= br.left - tr.left + 32;
        rmsTabFade(bar);
    };
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.rankbix-seo-tabs').forEach(function(bar) {
            var on = bar.querySelector('.rankbix-seo-tab.active');
            if (on) rmsTabIntoView(on); else rmsTabFade(bar);
            bar.addEventListener('scroll', function() { rmsTabFade(bar); }, { passive: true });
            window.addEventListener('resize', function() { rmsTabFade(bar); });
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        // URL-based nav tabs (Technical SEO, Content, Schema) use PHP to set the active
        // class: they have no data-tab attribute. Skip JS init for those pages.
        var firstTab = document.querySelector('.rankbix-seo-tab');
        if (!firstTab || !firstTab.hasAttribute('data-tab')) return;

        // Priority 1: explicit hash in URL (direct link, browser back/forward).
        // Priority 2: last saved tab in sessionStorage (survives save-redirect).
        // Priority 3: first tab.
        var hash   = window.location.hash.replace('#', '');
        var saved  = '';
        try { saved = sessionStorage.getItem(TAB_KEY) || ''; } catch(e) {}
        var target = hash || saved;

        var btn = target && document.querySelector('.rankbix-seo-tab[data-tab="' + target + '"]');
        if (!btn) {
            var fb = document.querySelector('.rankbix-seo-tab');
            btn = fb || null;
            if (fb) target = fb.dataset.tab || '';
        }
        if (btn) rmsTab(target, btn);
    });

    // OG image media picker (settings page)
    window.rmsMedia = function() {
        if (typeof wp === 'undefined' || !wp.media) return;
        var frame = wp.media({ title: 'Select Default OG Image', button: { text: 'Use this image' }, multiple: false });
        frame.on('select', function() {
            var att = frame.state().get('selection').first().toJSON();
            var inp = document.getElementById('rankbix_seo_og_image');
            var prev = document.getElementById('rankbix_seo_og_preview_img');
            var placeholder = document.getElementById('rankbix_seo_og_preview_placeholder');
            if (inp) inp.value = att.id;
            if (prev) prev.src = att.url;
            if (placeholder) placeholder.style.display = 'none';
            if (!prev && placeholder) {
                // create preview img
            }
        });
        frame.open();
    };

    window.rmsRemoveDefaultOg = function() {
        var inp = document.getElementById('rankbix_seo_og_image');
        var prev = document.getElementById('rankbix_seo_og_preview_img');
        var placeholder = document.getElementById('rankbix_seo_og_preview_placeholder');
        if (inp) inp.value = '';
        if (prev) prev.src = '';
        if (placeholder) placeholder.style.display = '';
    };

    // Org logo media picker (settings page)
    window.rmsOrgLogo = function() {
        if (typeof wp === 'undefined' || !wp.media) return;
        var frame = wp.media({
            title: 'Select Organization Logo',
            multiple: false,
            library: { type: 'image' },
            button: { text: 'Use as Logo' }
        });
        frame.on('select', function() {
            var attachment = frame.state().get('selection').first().toJSON();
            document.getElementById('rankbix_seo_org_logo').value = attachment.id;
            var preview = document.getElementById('rankbix_seo_org_logo_preview');
            preview.innerHTML = '<img id="rankbix_seo_org_logo_img" src="' + attachment.url + '" class="rankbix-seo-img-preview">';
        });
        frame.open();
    };

    window.rmsRemoveOrgLogo = function() {
        document.getElementById('rankbix_seo_org_logo').value = '';
        document.getElementById('rankbix_seo_org_logo_preview').innerHTML = '<span class="desc">No logo set</span>';
    };

    /* ---------------------------------------------------------------
     * Features page: switch a module on or off without reloading the page.
     * After the save, the page is fetched again in the background and the menus (WordPress sidebar, the plugin
     * menu, the toolbar) and the module cards are swapped for the fresh copy, so a new menu item shows up and a
     * switched-off one goes straight away. The server builds the menus, so they always match the saved state.
     * ------------------------------------------------------------- */
    var modSaving = 0, modSeq = 0, modTimer = null;
    var MOD_PARTS = [ '#toplevel_page_rankbix-seo', '.rankbix-seo-nav', '#wp-admin-bar-rankbix-seo-toolbar' ];
    var MOD_CARDS = '.rbs-module-card-body, .rankbix-pro-card-body';
    var ICON_ON   = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="2,8.5 6,12.5 14,4.5"/></svg>';
    var ICON_OFF  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="12" y2="12"/><line x1="12" y1="4" x2="4" y2="12"/></svg>';

    function modText(key, fallback) {
        var l10n = window.rankbixSeoModulesL10n || {};
        return l10n[key] || fallback;
    }

    window.rankbixSeoToast = function(name, type) {
        var old = document.querySelector('.rbs-toast');
        if (old) old.remove();
        var label = type === 'enabled' ? modText('enabled', 'Enabled successfully')
                  : type === 'failed'  ? modText('failed', 'Could not save. Please try again.')
                  : modText('disabled', 'Disabled successfully');
        var toast = document.createElement('div');
        toast.className = 'rbs-toast rbs-toast--' + type;
        toast.setAttribute('role', 'status');
        var icon = document.createElement('span');
        icon.className = 'rbs-toast-icon';
        icon.innerHTML = type === 'enabled' ? ICON_ON : ICON_OFF;
        var text = document.createElement('span');
        text.className = 'rbs-toast-text';
        var strong = document.createElement('strong');
        strong.textContent = name;
        var small = document.createElement('span');
        small.textContent = label;
        text.appendChild(strong);
        text.appendChild(small);
        toast.appendChild(icon);
        toast.appendChild(text);
        document.body.appendChild(toast);
        setTimeout(function() { toast.classList.add('rbs-toast--show'); }, 20);
        setTimeout(function() {
            toast.classList.remove('rbs-toast--show');
            setTimeout(function() { toast.remove(); }, 250);
        }, 3000);
    };

    function modSwap(fresh) {
        MOD_PARTS.forEach(function(sel) {
            var now = document.querySelector(sel), next = fresh.querySelector(sel);
            if (!now || !next) return;
            if (now.tagName === 'LI') now.className = next.className; // open/current state of the WordPress menu
            now.innerHTML = next.innerHTML;
        });
        var nowCards = document.querySelectorAll(MOD_CARDS), nextCards = fresh.querySelectorAll(MOD_CARDS);
        if (nowCards.length !== nextCards.length) return;
        nowCards.forEach(function(card, i) { card.innerHTML = nextCards[i].innerHTML; });
    }

    function modRefresh() {
        if (modSaving > 0) return; // wait for the last save, then refresh once
        clearTimeout(modTimer);
        modTimer = setTimeout(function() {
            var seq = ++modSeq;
            fetch(window.location.href.split('#')[0], { credentials: 'same-origin' })
                .then(function(r) { if (!r.ok) throw new Error(r.status); return r.text(); })
                .then(function(html) {
                    if (seq !== modSeq || modSaving > 0) return; // a newer save or refresh is on its way
                    modSwap(new DOMParser().parseFromString(html, 'text/html'));
                })
                .catch(function() {});
        }, 120);
    }

    /**
     * Save one module switch. o = { ajaxUrl, action, nonce, slug, enabled, name, onFail }.
     * Used by the free Features page below and by the Pro Features page (pro.js).
     */
    window.rankbixSeoSaveModule = function(o) {
        var body = new FormData();
        body.append('action', o.action);
        body.append('nonce', o.nonce);
        body.append('slug', o.slug);
        body.append('enabled', o.enabled ? '1' : '0');
        modSaving++;
        fetch(o.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res || !res.success) throw new Error('save');
                window.rankbixSeoToast(o.name, o.enabled ? 'enabled' : 'disabled');
            })
            .catch(function() {
                if (o.onFail) o.onFail();
                window.rankbixSeoToast(o.name, 'failed');
            })
            .then(function() {
                modSaving = Math.max(0, modSaving - 1);
                modRefresh();
            });
    };

    // Free Features page: each switch saves on its own, so the Save button is only needed without JavaScript.
    document.addEventListener('DOMContentLoaded', function() {
        var cfg  = window.rankbixFreeModules;
        var form = document.querySelector('form input[name="option_page"][value="rankbix_seo_modules_free_group"]');
        form = form && form.form;
        if (!cfg || !form || !window.fetch) return;
        var submit = form.querySelector('p.submit');
        if (submit) submit.hidden = true;
        form.addEventListener('submit', function(e) { e.preventDefault(); });
        form.addEventListener('change', function(e) {
            var box = e.target;
            var m   = box.type === 'checkbox' && /^rankbix_seo_modules\[([a-z0-9_]+)\]$/.exec(box.name || '');
            if (!m) return;
            var card  = box.closest('.rbs-module-card');
            var title = card && card.querySelector('strong');
            window.rankbixSeoSaveModule({
                ajaxUrl: cfg.ajaxUrl,
                action:  'rankbix_toggle_free_module',
                nonce:   cfg.nonce,
                slug:    m[1],
                enabled: box.checked,
                name:    title ? title.textContent.trim() : m[1],
                onFail:  function() { box.checked = !box.checked; }
            });
        });
    });

})();
