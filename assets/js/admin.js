/* RankBix SEO - Admin Panel JS */
(function() {

    document.addEventListener('DOMContentLoaded', function() {
        // Check if URL has a hash
        var hash = window.location.hash.replace('#', '');
        if (hash) {
            // Find the corresponding tab button
            var btn = document.querySelector('.rankbix-seo-tab[data-tab="' + hash + '"]');
            if (btn) {
                rmsTab(hash, btn);
            }
        } else {
            // Fallback: activate the first tab if no hash
            var firstBtn = document.querySelector('.rankbix-seo-tab');
            if (firstBtn) rmsTab(firstBtn.dataset.tab, firstBtn);
        }
    });

    // Settings page tab switching
    // Settings page tab switching
    window.rmsTab = function(id, btn) {
        // Remove active class from all panels and tabs
        document.querySelectorAll('.rankbix-seo-panel').forEach(function(p) { p.classList.remove('active'); });
        document.querySelectorAll('.rankbix-seo-tab').forEach(function(b) { b.classList.remove('active'); });

        // Activate selected panel and button
        var panel = document.getElementById('tab-' + id);
        if (panel) panel.classList.add('active');
        if (btn) btn.classList.add('active');

        // Update URL hash without reloading page
        if (history.pushState) {
            history.pushState(null, null, '#' + id);
        } else {
            window.location.hash = '#' + id;
        }
    };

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

})();
