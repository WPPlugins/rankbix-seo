/* jshint esversion: 6 */
(function() {
    'use strict';

    var nonce = window.rankbixSeoImportData ? window.rankbixSeoImportData.nonce : '';

    window.rmsImportPreview = function(source) {
        var box = document.getElementById('rankbix_seo_import_preview_' + source);
        box.style.display = 'block';
        box.textContent   = 'Loading preview...';

        var fd = new FormData();
        fd.append('action', 'rankbix_seo_import_preview');
        fd.append('nonce',  nonce);
        fd.append('source', source);

        fetch(ajaxurl, { method: 'POST', body: fd })
            .then(function(r) {
                if (!r.ok) {
                    throw new Error('Server returned HTTP ' + r.status);
                }
                return r.json();
            })
            .then(function(data) {
                if (!data.success || !data.data.sample.length) {
                    box.textContent = 'No data found.';
                    return;
                }
                var html = '<table style="width:100%;border-collapse:collapse">'
                    + '<tr style="font-weight:700;border-bottom:1px solid #ddd">'
                    + '<td style="padding:3px 6px">Post</td>'
                    + '<td style="padding:3px 6px">SEO Title</td>'
                    + '<td style="padding:3px 6px">Focus KW</td></tr>';
                data.data.sample.forEach(function(r) {
                    html += '<tr style="border-bottom:1px solid #f0f0f0">'
                        + '<td style="padding:3px 6px">' + rmsImpEsc(r.post_title) + '</td>'
                        + '<td style="padding:3px 6px">' + rmsImpEsc(r.title || '\u2013') + '</td>'
                        + '<td style="padding:3px 6px">' + rmsImpEsc(r.focuskw || '\u2013') + '</td></tr>';
                });
                html += '</table>';
                box.innerHTML = html;
            })
            .catch(function() {
                box.textContent = 'Request failed. Try again.';
            });
    };

    window.rmsImportRun = function(source, label) {
        var msg = 'Import all SEO data from ' + label + '?\n\nMake sure you have a database backup before continuing.';
        if (!confirm(msg)) return;

        var overwrite = document.getElementById('rankbix_seo_overwrite_' + source).checked;
        var res       = document.getElementById('rankbix_seo_import_result_' + source);
        res.style.display = 'block';
        res.style.color   = '#666';
        res.textContent   = 'Importing, please wait...';

        // Imported in batches, so a large site never hits the server's time limit in one request.
        var sum = { imported: 0, errors: 0, skipped: 0, terms: 0, authors: 0, total: 0 };
        function finish() {
            res.style.color = '#27ae60';
            var parts = ['Imported ' + sum.imported + ' of ' + sum.total + ' posts.'];
            if (sum.terms > 0 || sum.authors > 0) parts.push('Also ' + sum.terms + ' categories, tags or other terms and ' + sum.authors + ' author archives.');
            if (sum.skipped > 0) parts.push(sum.skipped + ' skipped (already had data).');
            if (sum.errors  > 0) parts.push(sum.errors  + ' error(s).');
            res.textContent = parts.join(' ');
        }
        function fail(msg) {
            res.style.color = '#c0392b';
            res.textContent = msg + (sum.imported ? ' (' + sum.imported + ' posts were imported before this.)' : '');
        }
        function runBatch(batch) {
            var fd = new FormData();
            fd.append('action',    'rankbix_seo_import_run');
            fd.append('nonce',     nonce);
            fd.append('source',    source);
            fd.append('overwrite', overwrite ? '1' : '0');
            fd.append('batch',     String(batch));
            fetch(ajaxurl, { method: 'POST', body: fd })
                .then(function(r) {
                    if (!r.ok) throw new Error('Server returned HTTP ' + r.status);
                    return r.json();
                })
                .then(function(data) {
                    if (!data.success) { fail('Import failed: ' + (data.data || 'Unknown error')); return; }
                    var d = data.data;
                    ['imported', 'errors', 'skipped', 'terms', 'authors'].forEach(function(k) { sum[k] += parseInt(d[k] || 0, 10); });
                    sum.total = parseInt(d.total || 0, 10);
                    if (d.done === false) {
                        res.textContent = 'Importing, please wait... ' + sum.imported + ' of ' + sum.total + ' posts so far.';
                        runBatch(batch + 1);
                    } else {
                        finish();
                    }
                })
                .catch(function(error) {
                    fail('Request failed: ' + (error && error.message ? error.message : 'Check your connection.'));
                });
        }
        runBatch(0);
    };

    function rmsImpEsc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

})();
