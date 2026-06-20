/* RankBix SEO - Redirections Page JS */
(function() {

    // Strip the site base URL from a full URL, leaving only the path.
    // e.g. 'https://example.com/old-page/?q=1' → '/old-page/'
    function stripSiteUrl(value) {
        var base = (typeof rankbixSeoRedirData !== 'undefined' && rankbixSeoRedirData.siteUrl)
            ? rankbixSeoRedirData.siteUrl.replace(/\/$/, '')
            : window.location.origin;

        value = value.trim();

        // If it starts with the site origin, strip it.
        if (value.indexOf(base) === 0) {
            value = value.slice(base.length) || '/';
        }

        // If it's still any http(s) URL (external full URL), keep only the path.
        if (/^https?:\/\//i.test(value)) {
            try { value = new URL(value).pathname; } catch (e) {}
        }

        return value;
    }

    // Attach live-strip behaviour to the from_url and to_url inputs.
    function attachUrlStrip() {
        var fromField = document.querySelector('input[name="from_url"]');
        var toField   = document.querySelector('input[name="to_url"]');

        if (fromField) {
            // Strip on every keystroke so user sees the path immediately.
            fromField.addEventListener('input', function() {
                var v = stripSiteUrl(this.value).split('?')[0];
                if (v !== this.value) this.value = v;
            });
            // Ensure leading slash on blur.
            fromField.addEventListener('blur', function() {
                var v = stripSiteUrl(this.value).split('?')[0].trim();
                if (v && v.charAt(0) !== '/') v = '/' + v;
                this.value = v;
            });
        }

        if (toField) {
            // For to_url only strip same-site base URL on blur (external targets are kept).
            toField.addEventListener('blur', function() {
                var raw = this.value.trim();
                var base = (typeof rankbixSeoRedirData !== 'undefined' && rankbixSeoRedirData.siteUrl)
                    ? rankbixSeoRedirData.siteUrl.replace(/\/$/, '')
                    : window.location.origin;
                if (raw.indexOf(base) === 0) {
                    raw = raw.slice(base.length) || '/';
                    this.value = raw;
                }
            });
        }
    }

    // Live search filter
    window.rmsSearch = function(val) {
        var q = val.toLowerCase();
        document.querySelectorAll('#rankbix-seo-tbl tbody tr').forEach(function(row) {
            row.style.display = (row.getAttribute('data-s') || '').indexOf(q) !== -1 ? '' : 'none';
        });
    };

    // Export redirects as CSV download
    window.rmsExportRedirects = function() {
        if (typeof rankbixSeoRedirData === 'undefined') return;
        fetch((typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.ajaxUrl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '')) || ajaxurl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_export_redirects&nonce=' + (typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.nonceExport : '')
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.success || !data.data.csv) { alert('Export failed.'); return; }
            var blob = new Blob([data.data.csv], { type: 'text/csv' });
            var url  = URL.createObjectURL(blob);
            var a    = document.createElement('a');
            a.href     = url;
            a.download = 'redirections-' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        })
        .catch(function() { alert('Export request failed.'); });
    };

    // Open file picker
    window.rmsTriggerImport = function() {
        var f = document.getElementById('rankbix-seo-import-file');
        if (f) f.click();
    };

    // File input change
    var fileInput = document.getElementById('rankbix-seo-import-file');
    if (fileInput) {
        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) rmsDoImport(this.files[0]);
        });
    }

    // Drag and drop zone
    var zone = document.getElementById('rankbix-seo-import-zone');
    if (zone) {
        zone.addEventListener('dragover',  function(e) { e.preventDefault(); zone.style.borderColor = 'var(--wp-rankbix-seo-color)'; });
        zone.addEventListener('dragleave', function()  { zone.style.borderColor = ''; });
        zone.addEventListener('drop', function(e) {
            e.preventDefault();
            zone.style.borderColor = '';
            var file = e.dataTransfer.files[0];
            if (file) rmsDoImport(file);
        });
    }

    function rmsDoImport(file) {
        if (!file.name.match(/\.csv$/i)) {
            rmsImportStatus('Please select a .csv file.', 'error', false);
            return;
        }
        rmsImportStatus('Uploading\u2026', 'info', false);
        var form = new FormData();
        form.append('action', 'rankbix_seo_import_redirects');
        form.append('nonce', (typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.nonceImport : ''));
        form.append('csv', file);
        fetch((typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.ajaxUrl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '')) || ajaxurl, { method: 'POST', body: form })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                var n = data.data.imported;
                rmsImportStatus(n + ' redirect' + (n !== 1 ? 's' : '') + ' imported.', 'success', true);
            } else {
                rmsImportStatus('Import failed: ' + (typeof data.data === 'string' ? data.data : 'Unknown error'), 'error', false);
            }
        })
        .catch(function() { rmsImportStatus('Request failed.', 'error', false); });
    }

    function rmsImportStatus(msg, type, addRefreshLink) {
        var el = document.getElementById('rankbix-seo-import-status');
        if (!el) return;
        el.style.color = { success: '#2e7d32', error: '#c62828', info: '#555' }[type] || '#555';
        el.textContent = msg;
        if (addRefreshLink) {
            el.appendChild(document.createTextNode(' '));
            var a = document.createElement('a');
            a.href = window.location.href;
            a.textContent = 'Refresh to see changes.';
            el.appendChild(a);
        }
    }

    // Fallback data object in case localize_script didn't run
    if (typeof rankbixSeoRedirData === 'undefined') {
        window.rankbixSeoRedirData = { ajaxUrl: (typeof ajaxurl !== 'undefined' ? ajaxurl : ''), siteUrl: window.location.origin, nonceExport: '', nonceImport: '', nonceBulkDel: '' };
    }

    // Select-all checkbox with indeterminate state + show/hide bulk delete button
    function attachSelectAll() {
        var selectAll = document.getElementById('rms-select-all');
        var bulkBtn   = document.getElementById('rms-bulk-delete');
        if (!selectAll) return;

        function syncBulkBtn() {
            var checked = document.querySelectorAll('.rms-row-cb:checked').length;
            var total   = document.querySelectorAll('.rms-row-cb').length;
            selectAll.checked       = checked > 0 && checked === total;
            selectAll.indeterminate = checked > 0 && checked < total;
            if (bulkBtn) bulkBtn.style.display = checked > 0 ? '' : 'none';
        }

        selectAll.addEventListener('change', function() {
            document.querySelectorAll('.rms-row-cb').forEach(function(cb) {
                cb.checked = selectAll.checked;
            });
            syncBulkBtn();
        });

        document.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('rms-row-cb')) syncBulkBtn();
        });
    }

    // Bulk delete selected redirects
    window.rmsBulkDelete = function() {
        var ids = [];
        document.querySelectorAll('.rms-row-cb:checked').forEach(function(cb) { ids.push(cb.value); });
        if (!ids.length) return;
        if (!confirm('Delete ' + ids.length + ' redirect(s)?')) return;

        var ajaxUrl = (typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.ajaxUrl : (typeof ajaxurl !== 'undefined' ? ajaxurl : ''));
        var nonce   = (typeof rankbixSeoRedirData !== 'undefined' ? rankbixSeoRedirData.nonceBulkDel : '');

        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_bulk_delete_redirects&nonce=' + encodeURIComponent(nonce) + '&ids=' + encodeURIComponent(JSON.stringify(ids))
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                ids.forEach(function(id) {
                    var row = document.querySelector('tr[data-id="' + id + '"]');
                    if (row) row.remove();
                });
                var bulkBtn = document.getElementById('rms-bulk-delete');
                if (bulkBtn) bulkBtn.style.display = 'none';
            } else {
                alert('Bulk delete failed.');
            }
        })
        .catch(function() { alert('Request failed.'); });
    };

    // Toggle "To URL" visibility when redirect type is 410 (no destination needed).
    function attachGoneToggle() {
        var typeSelect = document.getElementById('rbs-redir-type');
        var toWrap     = document.getElementById('rbs-redir-to-wrap');
        if (!typeSelect || !toWrap) return;

        function toggle() {
            var is410 = typeSelect.value === '410';
            toWrap.style.opacity  = is410 ? '0.4' : '';
            toWrap.style.pointerEvents = is410 ? 'none' : '';
            var toInput = toWrap.querySelector('input[name="to_url"]');
            if (toInput) toInput.required = !is410;
        }

        typeSelect.addEventListener('change', toggle);
        toggle(); // run once on load in case editing a 410 entry
    }

    // Init on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { attachUrlStrip(); attachGoneToggle(); attachSelectAll(); });
    } else {
        attachUrlStrip();
        attachGoneToggle();
        attachSelectAll();
    }

})();
