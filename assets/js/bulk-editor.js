/* RankBix SEO - Bulk SEO Editor JS */
(function() {
    var originals = {};

    // Snapshot original values on load so we can detect changes / undo
    document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
        var id = row.getAttribute('data-id');
        originals[id] = {
            title:   row.querySelector('.rankbix-seo-title-input')  ? row.querySelector('.rankbix-seo-title-input').value  : '',
            desc:    row.querySelector('.rankbix-seo-desc-input')   ? row.querySelector('.rankbix-seo-desc-input').value   : '',
            kw:      row.querySelector('.rankbix-seo-kw-input')     ? row.querySelector('.rankbix-seo-kw-input').value     : '',
            noindex: row.querySelector('.rankbix-seo-noindex-input') ? (row.querySelector('.rankbix-seo-noindex-input').checked ? '1' : '0') : '0',
        };
    });

    // Mark rows dirty on change
    document.querySelectorAll('.rankbix-seo-bulk-input, .rankbix-seo-noindex-input').forEach(function(el) {
        el.addEventListener('input', function() { markDirty(this); });
        el.addEventListener('change', function() { markDirty(this); });
    });

    function markDirty(el) {
        var row = el.closest('tr');
        if (row) row.classList.add('changed');
        setStatus('Unsaved changes');
    }

    // Character counter
    window.rmsBulkCount = function(el, type, warn, max) {
        var len = el.value.length;
        var countEl = el.parentNode.querySelector('.rankbix-seo-cc');
        var countWrap = el.parentNode.querySelector('.rankbix-seo-char-count');
        if (countEl) countEl.textContent = len;
        if (countWrap) {
            countWrap.className = 'rankbix-seo-char-count ' + (len > max ? 'bad' : (len >= warn ? 'good' : (len > 0 ? 'warn' : '')));
        }
        el.className = el.className.replace(/\b(good|warn)\b/g, '').trim();
        if (len >= warn && len <= max) el.classList.add('good');
        else if (len > 0) el.classList.add('warn');
    };

    // Check all checkbox
    window.rmsCheckAll = function(cb) {
        document.querySelectorAll('.rankbix-seo-row-check').forEach(function(el) { el.checked = cb.checked; });
    };

    // Save changed rows
    window.rmsBulkSave = function() {
        var btn = document.getElementById('rankbix_seo_bulk_save_btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving\u2026'; }

        var rows = [];
        document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
            var id      = row.getAttribute('data-id');
            var titleEl = row.querySelector('.rankbix-seo-title-input');
            var descEl  = row.querySelector('.rankbix-seo-desc-input');
            var kwEl    = row.querySelector('.rankbix-seo-kw-input');
            var noiEl   = row.querySelector('.rankbix-seo-noindex-input');
            rows.push({
                id:      id,
                title:   titleEl  ? titleEl.value    : '',
                desc:    descEl   ? descEl.value      : '',
                kw:      kwEl     ? kwEl.value        : '',
                noindex: noiEl    ? (noiEl.checked ? '1' : '0') : '0',
            });
        });

        fetch((typeof rankbixSeoBulkData !== 'undefined' ? rankbixSeoBulkData.ajaxUrl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '')) || ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_bulk_save&nonce=' + (typeof rankbixSeoBulkData !== 'undefined' ? rankbixSeoBulkData.nonce : '') + '&rows=' + encodeURIComponent(JSON.stringify(rows))
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) { btn.disabled = false; btn.textContent = 'Save All Changes'; }
            if (data.success) {
                document.querySelectorAll('tr.changed').forEach(function(r) { r.classList.remove('changed'); });
                setStatus('Saved ' + data.data.saved + ' post' + (data.data.saved !== 1 ? 's' : ''));
                // Update originals snapshot
                document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
                    var id = row.getAttribute('data-id');
                    originals[id] = {
                        title:   row.querySelector('.rankbix-seo-title-input')   ? row.querySelector('.rankbix-seo-title-input').value   : '',
                        desc:    row.querySelector('.rankbix-seo-desc-input')    ? row.querySelector('.rankbix-seo-desc-input').value    : '',
                        kw:      row.querySelector('.rankbix-seo-kw-input')      ? row.querySelector('.rankbix-seo-kw-input').value      : '',
                        noindex: row.querySelector('.rankbix-seo-noindex-input') ? (row.querySelector('.rankbix-seo-noindex-input').checked ? '1' : '0') : '0',
                    };
                });
            } else {
                setStatus('Save failed. Please try again.');
            }
        })
        .catch(function() {
            if (btn) { btn.disabled = false; btn.textContent = 'Save All Changes'; }
            setStatus('Request failed.');
        });
    };

    // Undo: restore to last saved values
    window.rmsBulkReset = function() {
        document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
            var id  = row.getAttribute('data-id');
            var ori = originals[id];
            if (!ori) return;
            var titleEl = row.querySelector('.rankbix-seo-title-input');
            var descEl  = row.querySelector('.rankbix-seo-desc-input');
            var kwEl    = row.querySelector('.rankbix-seo-kw-input');
            var noiEl   = row.querySelector('.rankbix-seo-noindex-input');
            if (titleEl) titleEl.value     = ori.title;
            if (descEl)  descEl.value      = ori.desc;
            if (kwEl)    kwEl.value        = ori.kw;
            if (noiEl)   noiEl.checked     = ori.noindex === '1';
            row.classList.remove('changed');
        });
        setStatus('Changes reverted');
    };

    function setStatus(msg) {
        var el = document.getElementById('rankbix_seo_bulk_status');
        if (el) el.textContent = msg;
    }

})();
