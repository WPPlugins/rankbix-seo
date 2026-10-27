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

        var fd = new FormData();
        fd.append('action',    'rankbix_seo_import_run');
        fd.append('nonce',     nonce);
        fd.append('source',    source);
        fd.append('overwrite', overwrite ? '1' : '0');

        fetch(ajaxurl, { method: 'POST', body: fd })
            .then(function(r) {
                if (!r.ok) {
                    throw new Error('Server returned HTTP ' + r.status);
                }
                return r.json();
            })
            .then(function(data) {
                if (data.success) {
                    res.style.color = '#27ae60';
                    var d = data.data;
                    var parts = ['Imported ' + d.imported + ' of ' + d.total + ' posts.'];
                    if (d.terms > 0 || d.authors > 0) parts.push('Also ' + (d.terms || 0) + ' categories, tags or other terms and ' + (d.authors || 0) + ' author archives.');
                    if (d.skipped > 0) parts.push(d.skipped + ' skipped (already had data).');
                    if (d.errors  > 0) parts.push(d.errors  + ' error(s).');
                    res.textContent = parts.join(' ');
                } else {
                    res.style.color = '#c0392b';
                    res.textContent = 'Import failed: ' + (data.data || 'Unknown error');
                }
            })
            .catch(function(error) {
                res.style.color = '#c0392b';
                res.textContent = 'Request failed: ' + (error && error.message ? error.message : 'Check your connection.');
            });
    };

    function rmsImpEsc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

})();
