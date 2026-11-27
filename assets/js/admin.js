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

})();
