/* RankBix SEO - Bulk SEO Editor JS */
(function() {
    var originals   = {};
    var scoreTimers = {};
    var d = (typeof rankbixSeoBulkData !== 'undefined') ? rankbixSeoBulkData : {};

    function updateRowScore(row, score, hasFocusKw) {
        var scoreEl = row.querySelector('.rankbix-seo-score-large');
        if (!scoreEl) return;
        scoreEl.textContent = score;
        var cls = score >= 70 ? 'good' : (score >= 40 ? 'warn' : (hasFocusKw ? 'poor' : 'neutral'));
        scoreEl.className = 'rankbix-seo-score-large ' + cls;
    }

    function scheduleRowScore(row) {
        if (!d.nonceScore) return;
        var id = row.getAttribute('data-id');
        if (!id) return;
        clearTimeout(scoreTimers[id]);
        scoreTimers[id] = setTimeout(function() {
            var titleEl = row.querySelector('.rankbix-seo-title-input');
            var descEl  = row.querySelector('.rankbix-seo-desc-input');
            var kwEl    = row.querySelector('.rankbix-seo-kw-input');
            var title   = titleEl ? titleEl.value : '';
            var desc    = descEl  ? descEl.value  : '';
            var kw      = kwEl    ? kwEl.value    : '';
            fetch(d.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: [
                    'action=rankbix_pro_seo_score',
                    'nonce='   + encodeURIComponent(d.nonceScore),
                    'post_id=' + encodeURIComponent(id),
                    'title='   + encodeURIComponent(title),
                    'desc='    + encodeURIComponent(desc),
                    'keyword=' + encodeURIComponent(kw),
                ].join('&')
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.success) updateRowScore(row, data.data.score, kw !== '');
            })
            .catch(function() {});
        }, 800);
    }

    // Snapshot original values on load so we can detect changes / undo
    document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
        var id = row.getAttribute('data-id');
        originals[id] = {
            title:   row.querySelector('.rankbix-seo-title-input')   ? row.querySelector('.rankbix-seo-title-input').value   : '',
            desc:    row.querySelector('.rankbix-seo-desc-input')    ? row.querySelector('.rankbix-seo-desc-input').value    : '',
            kw:      row.querySelector('.rankbix-seo-kw-input')      ? row.querySelector('.rankbix-seo-kw-input').value      : '',
            noindex: row.querySelector('.rankbix-seo-noindex-input') ? (row.querySelector('.rankbix-seo-noindex-input').checked ? '1' : '0') : '0',
        };
        // Attach live score listener to SEO fields
        ['.rankbix-seo-title-input', '.rankbix-seo-desc-input', '.rankbix-seo-kw-input'].forEach(function(sel) {
            var el = row.querySelector(sel);
            if (el) el.addEventListener('input', function() { scheduleRowScore(row); });
        });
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
        var auto = parseInt(el.getAttribute('data-auto-len') || '0', 10); // the template's length, used while the field is empty
        var countEl = el.parentNode.querySelector('.rankbix-seo-cc');
        var countWrap = el.parentNode.querySelector('.rankbix-seo-char-count');
        if (countEl) countEl.textContent = len || auto;
        if (countWrap) {
            countWrap.className = 'rankbix-seo-char-count ' + (len ? (len > max ? 'bad' : (len >= warn ? 'good' : 'warn')) : (auto ? 'is-auto' : ''));
        }
        el.className = el.className.replace(/\b(good|warn)\b/g, '').trim();
        if (len >= warn && len <= max) el.classList.add('good');
        else if (len > 0) el.classList.add('warn');
    };

    // Show/hide generate button based on checkbox selection
    function updateGenerateBtn() {
        var btn = document.getElementById('rankbix_seo_bulk_generate_btn');
        if (!btn) return;
        var count = document.querySelectorAll('.rankbix-seo-row-check:checked').length;
        btn.style.display = count > 0 ? '' : 'none';
        if (count > 0) btn.textContent = '✨ Generate SEO for ' + count + ' selected';
    }

    document.querySelectorAll('.rankbix-seo-row-check').forEach(function(el) {
        el.addEventListener('change', updateGenerateBtn);
    });

    // Check all checkbox
    window.rmsCheckAll = function(cb) {
        document.querySelectorAll('.rankbix-seo-row-check').forEach(function(el) { el.checked = cb.checked; });
        updateGenerateBtn();
    };

    // Generate SEO meta for selected rows (pro only)
    window.rmsBulkGenerate = function() {
        if (!d.isPro) return;
        var rows = Array.from(document.querySelectorAll('.rankbix-seo-row-check:checked')).map(function(cb) {
            return cb.closest('tr');
        }).filter(Boolean);
        if (!rows.length) return;

        var useAi   = d.hasAi;
        var method  = useAi ? 'AI (' + d.aiProvider + ')' : 'page content (no AI key configured)';
        var confirm = window.confirm('Generate SEO title, description and keyword for ' + rows.length + ' post' + (rows.length !== 1 ? 's' : '') + ' using ' + method + '?\n\nOnly empty fields will be filled. Existing values are kept.');
        if (!confirm) return;

        var btn = document.getElementById('rankbix_seo_bulk_generate_btn');
        if (btn) btn.disabled = true;

        var total     = rows.length;
        var processed = 0;
        var filled    = 0;

        function processNext() {
            if (!rows.length) {
                if (btn) btn.disabled = false;
                updateGenerateBtn();
                setStatus('Generated for ' + filled + ' of ' + total + ' posts - review and Save All Changes');
                return;
            }
            var row = rows.shift();
            var id  = row.getAttribute('data-id');
            processed++;
            setStatus('Processing ' + processed + ' of ' + total + '…');

            var titleEl = row.querySelector('.rankbix-seo-title-input');
            var descEl  = row.querySelector('.rankbix-seo-desc-input');
            var kwEl    = row.querySelector('.rankbix-seo-kw-input');

            // Skip rows where all three fields already have data
            var needsTitle = titleEl && titleEl.value.trim() === '';
            var needsDesc  = descEl  && descEl.value.trim()  === '';
            var needsKw    = kwEl    && kwEl.value.trim()    === '';
            if (!needsTitle && !needsDesc && !needsKw) {
                processNext();
                return;
            }

            row.classList.add('rbs-generating');
            row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

            var body = [
                'action=rankbix_bulk_ai_generate',
                'nonce='    + encodeURIComponent(d.nonceAiBulk),
                'post_id='  + encodeURIComponent(id),
                'use_ai='   + (useAi ? '1' : ''),
                'provider=' + encodeURIComponent(d.aiProvider || ''),
                'model='    + encodeURIComponent(d.aiModel    || ''),
            ].join('&');

            fetch(d.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body
            })
            .then(function(r) { return r.json(); })
            .then(function(resp) {
                row.classList.remove('rbs-generating');
                if (resp && resp.success && resp.data) {
                    var data    = resp.data;
                    var isAi    = data.source === 'ai';
                    var changed = false;
                    if (needsTitle && data.title) {
                        titleEl.value = data.title;
                        window.rmsBulkCount(titleEl, 'title', 50, 60);
                        changed = true;
                    }
                    if (needsDesc && data.description) {
                        descEl.value = data.description;
                        window.rmsBulkCount(descEl, 'desc', 120, 160);
                        changed = true;
                    }
                    if (needsKw && data.keyword) {
                        kwEl.value = data.keyword;
                        changed = true;
                    }
                    if (changed) {
                        row.classList.add('changed', isAi ? 'rbs-ai-filled' : 'rbs-fallback-filled');
                        scheduleRowScore(row);
                        filled++;
                    }
                }
                processNext();
            })
            .catch(function() {
                row.classList.remove('rbs-generating');
                processNext();
            });
        }

        processNext();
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

        var urlParams  = new URLSearchParams(window.location.search);
        var bulkType   = urlParams.get('type') || 'post';
        var bulkStatus = urlParams.get('post_status') || 'any';

        fetch(d.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_bulk_save&nonce=' + encodeURIComponent(d.nonce) + '&rows=' + encodeURIComponent(JSON.stringify(rows)) + '&type=' + encodeURIComponent(bulkType) + '&post_status=' + encodeURIComponent(bulkStatus)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) { btn.disabled = false; btn.textContent = 'Save All Changes'; }
            if (data.success) {
                document.querySelectorAll('tr.changed').forEach(function(r) { r.classList.remove('changed'); });
                setStatus('Saved ' + data.data.saved + ' post' + (data.data.saved !== 1 ? 's' : ''));
                // Update originals snapshot and score display
                document.querySelectorAll('#rankbix_seo_bulk_table tbody tr').forEach(function(row) {
                    var id  = row.getAttribute('data-id');
                    var kwEl = row.querySelector('.rankbix-seo-kw-input');
                    originals[id] = {
                        title:   row.querySelector('.rankbix-seo-title-input')   ? row.querySelector('.rankbix-seo-title-input').value   : '',
                        desc:    row.querySelector('.rankbix-seo-desc-input')    ? row.querySelector('.rankbix-seo-desc-input').value    : '',
                        kw:      kwEl      ? kwEl.value      : '',
                        noindex: row.querySelector('.rankbix-seo-noindex-input') ? (row.querySelector('.rankbix-seo-noindex-input').checked ? '1' : '0') : '0',
                    };
                    if (data.data.scores && data.data.scores[id] !== undefined) {
                        updateRowScore(row, data.data.scores[id], kwEl ? kwEl.value !== '' : false);
                    }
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
