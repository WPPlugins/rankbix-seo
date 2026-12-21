/* RankBix SEO - Meta Box JS */
(function() {
    var d = (typeof rankbixSeoMeta !== 'undefined') ? rankbixSeoMeta : (typeof rmsMeta !== 'undefined' ? rmsMeta : {});

    var rbpSvgCheck     = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="2,8.5 6,12.5 14,4.5"></polyline></svg>';
    var rbpSvgCross     = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="12" y2="12"></line><line x1="12" y1="4" x2="4" y2="12"></line></svg>';
    var rbpSvgWarn      = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 1.5L14.5 13.5H1.5z"></path><line x1="8" y1="6" x2="8" y2="9.5"></line><circle cx="8" cy="11.5" r="0.6" fill="currentColor" stroke="none"></circle></svg>';
    var rbpSvgChevDown  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4,6 8,10 12,6"></polyline></svg>';

    // Tab switching - also defined inline early to handle onclick before this loads
    window.rmsMbTab = function(id, btn) {
        document.querySelectorAll('.rankbix-seo-mb-panel').forEach(function(p) { p.classList.remove('active'); });
        document.querySelectorAll('.rankbix-seo-mb-tab').forEach(function(b) { b.classList.remove('active'); });
        var panel = document.getElementById('rankbix-seopanel-' + id);
        if (panel) panel.classList.add('active');
        if (btn) btn.classList.add('active');
        if (id === 'readability') rmsRunReadability();
    };

    // A typed %variable% shows its value: the same values the page uses (RankBixSEO_Meta::editor_vars()),
    // with the live post title. Unknown variables are removed, like on the page.
    window.rmsResolve = function(text, ctx) {
        text = String(text || '');
        if (text.indexOf('%') === -1) return text;
        var title = (window.rmsAutoSeo && rmsAutoSeo.liveTitle) ? rmsAutoSeo.liveTitle() : (d.postTitle || '');
        var vars = Object.assign({}, (d.vars && d.vars[ctx === 'desc' ? 'desc' : 'title']) || {}, { '%post_title%': title, '%title%': title });
        Object.keys(vars).forEach(function(k) { text = text.split(k).join(vars[k] == null ? '' : String(vars[k])); });
        return text.replace(/%[a-z][a-z0-9_]*%/g, '').replace(/\s{2,}/g, ' ').trim();
    };
    // Length of a field as it will show in search results (variables count as their value).
    window.rmsLen = function(el) {
        return rmsResolve(el.value, el.id === 'rankbix_seo_desc' ? 'desc' : 'title').length;
    };

    // Character counter
    window.rmsCount = function(el, cid, warn, max) {
        var len = rmsLen(el);
        var counter = document.getElementById(cid);
        if (!counter) return;
        counter.textContent = len + '/' + max;
        counter.className = 'rankbix-seo-counter ' + (len > max ? 'bad' : (len >= warn ? 'good' : 'warn'));
        // Longer text is allowed; a short note says what may happen in search results.
        var note = document.getElementById(cid + '_warn');
        if (note) note.hidden = len <= max;
    };

    // Update social previews when focus keyword changes
    var focusInput = document.getElementById('rankbix_seo_focus');
    if (focusInput) {
        focusInput.addEventListener('input', function() {
            rmsUpdateSocialPreviews();
        });
        // Auto-run analysis on page load if a keyword is already set.
        // Wrapped in a function so rmsRunAnalysis is looked up after it's defined.
        if (focusInput.value.trim()) {
            setTimeout(function() { if (typeof rmsRunAnalysis === 'function') rmsRunAnalysis(); }, 400);
        }
    }

    window.rmsLiveAnalyze = function() {
        clearTimeout(rmsLiveAnalyze._t);
        rmsUpdateKDChip();
        rmsUpdateKwIndicators();
        rmsLiveAnalyze._t = setTimeout(function() { if (typeof rmsRunAnalysis === 'function') rmsRunAnalysis(); }, 800);
    };

    // Search Preview collapsible toggle
    window.rmsToggleSerp = function(btn) {
        var panel = document.getElementById('rbs_serp_panel');
        if (!panel) return;
        var open = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        panel.style.display = open ? 'none' : '';
    };

    // Desktop / Mobile SERP view switcher
    window.rbsSerpView = function(view, btn) {
        document.querySelectorAll('.rbs-serp-view').forEach(function(el) { el.style.display = 'none'; });
        var target = document.getElementById('rbs_serp_' + view);
        if (target) target.style.display = '';
        document.querySelectorAll('.rbs-serp-device-btn').forEach(function(b) { var on = b === btn; b.classList.toggle('active', on); b.classList.toggle('rankbix-seo-primary', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    };

    window.rmsToggleAnalysis = function(btn) {
        var panel = document.getElementById('rankbix_seo_analysis_panel');
        if (!panel) return;
        var open = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        panel.style.display = open ? 'none' : '';
    };

    // Gradient length bar update (called from oninput)
    window.rmsLenBar = function(fillId, len, warn, max) {
        var fill = document.getElementById(fillId);
        if (!fill) return;
        fill.style.width = Math.min(100, (len / max) * 100) + '%';
        fill.className = 'rbs-len-fill ' + (len > max ? 'bad' : (len >= warn ? 'good' : 'warn'));
    };

    // Keyword density chip - computed live from post content
    function rmsUpdateKDChip() {
        var kw   = document.getElementById('rankbix_seo_focus');
        var chip = document.getElementById('rbs_kd_chip');
        if (!kw || !chip) return;
        var kwVal = kw.value.trim().toLowerCase();
        if (!kwVal) { chip.style.display = 'none'; return; }
        var content = rmsGetContent();
        var words   = content.split(/\s+/).filter(function(w) { return w.length > 0; });
        if (!words.length) { chip.style.display = 'none'; return; }
        var density = ((rmsKeywordCount(content, kwVal) / words.length) * 100).toFixed(1);
        chip.textContent = 'KD: ' + density + '%';
        chip.style.display = '';
        var d2 = parseFloat(density);
        chip.className = 'rbs-kd-chip ' + (d2 >= 0.5 && d2 <= 2.5 ? 'good' : 'warn');
    }

    // Live keyword-in-field indicators on SEO Title and Meta Description labels
    window.rmsUpdateKwIndicators = function() {
        var kw = document.getElementById('rankbix_seo_focus');
        var kwLower = kw ? kw.value.trim().toLowerCase() : '';
        var fields = [
            { id: 'rbs_kw_in_title', src: document.getElementById('rankbix_seo_title') },
            { id: 'rbs_kw_in_desc',  src: document.getElementById('rankbix_seo_desc')  },
        ];
        fields.forEach(function(f) {
            var el = document.getElementById(f.id);
            if (!el) return;
            if (!kwLower || !f.src) { el.className = 'rbs-kw-indicator'; return; }
            // An empty field uses the automatic template value, so check that instead.
            var isTitle = f.id === 'rbs_kw_in_title';
            var val = f.src.value ? rmsResolve(f.src.value, isTitle ? 'title' : 'desc') : (window.rmsAutoSeo ? (isTitle ? rmsAutoSeo.title() : rmsAutoSeo.desc()) : '');
            var found = val.toLowerCase().indexOf(kwLower) !== -1;
            el.textContent = found ? '✓ Keyword found' : '✗ Keyword missing';
            el.className   = 'rbs-kw-indicator ' + (found ? 'found' : 'missing');
        });
    };

    // Mini score ring - updated after each analysis run
    function rmsUpdateScoreRing(checks, score) {
        var fill = document.getElementById('rbs_mb_ring_fill');
        var num  = document.getElementById('rbs_mb_score_num');
        var lbl  = document.getElementById('rbs_mb_score_label');
        if (checks === null) {
            // Reset to saved score (no keyword state)
            var saved = d.initialScore || 0;
            if (saved > 0) {
                var color = saved >= 70 ? '#16a34a' : (saved >= 40 ? '#d97706' : '#dc2626');
                var text  = saved >= 70 ? 'Good' : (saved >= 40 ? 'Okay' : 'Needs work'); // the same labels as the posts list and dashboard
                if (fill) { fill.style.strokeDashoffset = 138.2 * (1 - saved / 100); fill.style.stroke = color; }
                if (num)  { num.textContent = saved; num.style.color = color; }
                if (lbl)  { lbl.textContent = text;  lbl.style.color = color; }
            } else {
                if (fill) { fill.style.strokeDashoffset = 138.2; fill.style.stroke = '#ccc'; }
                if (num)  { num.textContent = '-'; num.style.color = '#999'; }
                if (lbl)  { lbl.textContent = '';  lbl.style.color = ''; }
            }
            return;
        }
        if (!checks || !checks.length) return;
        if (typeof score !== 'number') {
            var pass = checks.filter(function(c) { return c.pass; }).length;
            score = Math.round((pass / checks.length) * 100);
        }
        var color = score >= 70 ? '#16a34a' : (score >= 40 ? '#d97706' : '#dc2626');
        var text  = score >= 70 ? 'Good' : (score >= 40 ? 'Okay' : 'Needs work');
        if (fill) { fill.style.strokeDashoffset = 138.2 * (1 - score / 100); fill.style.stroke = color; }
        if (num)  { num.textContent = score; num.style.color = color; }
        if (lbl)  { lbl.textContent = text;  lbl.style.color = color; }
    }

    // Keyword analysis
    window.rmsRunAnalysis = function() {
        var kw    = document.getElementById('rankbix_seo_focus');
        var title = document.getElementById('rankbix_seo_title');
        var desc  = document.getElementById('rankbix_seo_desc');
        if (!kw || !kw.value.trim()) {
            var panel = document.getElementById('rankbix_seo_analysis_panel');
            if (panel) panel.innerHTML = '<div class="rankbix-seo-check fail" style="padding:8px 0">'
                + '<i class="icon">' + rbpSvgWarn + '</i>'
                + '<span><strong>No focus keyword set.</strong> Add a focus keyword above to see keyword analysis.</span></div>';
            rmsUpdateScoreRing(null);
            return;
        }

        var panel = document.getElementById('rankbix_seo_analysis_panel');
        if (panel) panel.innerHTML = '<div style="color:#aaa;font-size:12px;padding:10px 0">Checking&hellip;</div>';

        fetch(d.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: [
                'action=rankbix_seo_analyze_keyword',
                'nonce=' + d.nonceKw,
                'post_id=' + d.postId,
                'keyword=' + encodeURIComponent(kw.value),
                'title='   + encodeURIComponent(title ? title.value : ''),
                'description=' + encodeURIComponent(desc ? desc.value : ''),
                // What is in the editor now, so the checks follow unsaved changes (page builders keep their own content).
                'content=' + encodeURIComponent(rmsGetContentHtml()),
            ].join('&')
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                var payload = data.data;
                if (Array.isArray(payload)) {
                    rmsRenderAnalysis(payload, null);
                } else {
                    rmsRenderAnalysis(payload.checks, payload.score);
                }
            }
        })
        .catch(function() {});
    };

    function rmsRenderAnalysis(checks, score) {
        // The score ring first: with Keyword Analysis turned off there is no checks panel, but the ring still shows
        // the post's score (it showed "-" while the posts list and Content Manager showed the number).
        rmsUpdateScoreRing(checks, score);
        var panel = document.getElementById('rankbix_seo_analysis_panel');
        if (!panel) return;
        var issues  = checks.filter(function(c) { return !c.pass; });
        var passing = checks.filter(function(c) { return c.pass; });
        var html = '';
        if (issues.length) {
            html += '<div class="rbs-analysis-group">'
                + '<div class="rbs-analysis-group-header"><span>Issues to Fix</span>'
                + '<span class="rbs-analysis-badge rbs-badge--issues">' + issues.length + '</span></div>';
            issues.forEach(function(c) {
                html += '<div class="rankbix-seo-check fail"><i class="icon">' + rbpSvgCross + '</i><span>' + c.text + '</span></div>';
            });
            html += '</div>';
        }
        if (passing.length) {
            html += '<div class="rbs-analysis-group">'
                + '<div class="rbs-analysis-group-header rbs-analysis-group-header--good"><span>Good</span>'
                + '<span class="rbs-analysis-badge rbs-badge--good">' + passing.length + '</span></div>';
            passing.forEach(function(c) {
                html += '<div class="rankbix-seo-check pass"><i class="icon">' + rbpSvgCheck + '</i><span>' + c.text + '</span></div>';
            });
            html += '</div>';
        }
        panel.innerHTML = html || '<div class="rankbix-seo-muted-13">No checks available.</div>';
    }

    // AI meta generator
    window.rmsOnProviderChange = function() {
        var sel = document.getElementById('rankbix_seo_ai_provider_model');
        var warn = document.getElementById('rankbix_seo_no_key_warn');
        var btns = ['rankbix_seo_ai_btn_both', 'rankbix_seo_ai_btn_title', 'rankbix_seo_ai_btn_desc'];
        var active = sel && sel.value;

        btns.forEach(function(id) {
            var b = document.getElementById(id);
            if (!b) return;
            b.disabled = !active;
            b.style.opacity = active ? '1' : '0.45';
            b.style.cursor  = active ? 'pointer' : 'not-allowed';
        });

        if (warn) warn.style.display = active ? 'none' : 'block';
    };

    function rmsBuildModelSelect(avail) {
        var sel = document.getElementById('rankbix_seo_ai_provider_model');
        if (!sel) return;
        var cur = sel.value;
        sel.innerHTML = '';
        var emptyOpt = document.createElement('option'); emptyOpt.value = ''; emptyOpt.textContent = 'Select AI Provider'; sel.appendChild(emptyOpt);

        var prefs = d.preferredModels || {};
        Object.keys(avail).forEach(function(provider) {
            var models = avail[provider];
            if (!Array.isArray(models) || !models.length) return;
            var og = document.createElement('optgroup');
            og.label = provider.charAt(0).toUpperCase() + provider.slice(1);
            models.forEach(function(m) {
                var o = document.createElement('option');
                o.value = provider + '|' + m;
                o.textContent = m + ' (' + provider + ')';
                if (prefs[provider] && prefs[provider] === m) o.selected = true;
                og.appendChild(o);
            });
            sel.appendChild(og);
        });

        if (cur) { try { sel.value = cur; } catch (e) {} }

        // Enable/disable generate buttons based on whether a model is now selected.
        rmsOnProviderChange();

        sel.addEventListener('change', function() {
            var v = sel.value;
            if (!v) return rmsOnProviderChange();
            var parts = v.split('|');
            var provider = parts[0];
            var model = parts[1] || '';
            fetch(d.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: [
                    'action=rankbix_seo_save_ai_model',
                    'nonce=' + d.nonceAi,
                    'provider=' + encodeURIComponent(provider),
                    'model=' + encodeURIComponent(model)
                ].join('&')
            }).then(function(r){ return r.json(); }).catch(function(){});
            rmsOnProviderChange();
        });
    }

    // Populate the provider/model select - fetch from server only when the AI tab is opened.
    function rmsPopulateModels() {
        var sel = document.getElementById('rankbix_seo_ai_provider_model');
        if (!sel || typeof d === 'undefined') return;

        // If models were already pre-loaded (legacy path), use them directly.
        if (d.availableModels && Object.keys(d.availableModels).length) {
            rmsBuildModelSelect(d.availableModels);
            return;
        }

        sel.innerHTML = '<option value="">Loading models…</option>';
        fetch(d.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_get_provider_models&nonce=' + (d.nonceModels || '')
        })
        .then(function(r) { return r.json(); })
        .then(function(resp) {
            if (resp.success && resp.data) {
                d.availableModels = resp.data;
                rmsBuildModelSelect(resp.data);
            } else {
                sel.innerHTML = '<option value="">No providers configured</option>';
            }
        })
        .catch(function() {
            sel.innerHTML = '<option value="">Could not load models</option>';
        });
    }

    // Lazy-load models only when the AI tab is activated.
    var _modelsLoaded = false;
    var origRmsMbTab = window.rmsMbTab;
    window.rmsMbTab = function(id, btn) {
        if (origRmsMbTab) origRmsMbTab(id, btn);
        if (id === 'ai' && !_modelsLoaded) {
            _modelsLoaded = true;
            rmsPopulateModels();
        }
    };

    window.rmsAiGenerate = function(type) {
        var sel = document.getElementById('rankbix_seo_ai_provider_model');
        if (!sel || !sel.value) return;

        var parts   = sel.value.split('|');
        var provider = parts[0];
        var model    = parts[1] || '';
        var tone     = document.getElementById('rankbix_seo_ai_tone');
        var kw       = document.getElementById('rankbix_seo_focus');
        var errEl    = document.getElementById('rankbix_seo_ai_error');

        if (errEl) errEl.style.display = 'none';

        var btnId = type === 'both' ? 'rankbix_seo_ai_btn_both' : (type === 'title' ? 'rankbix_seo_ai_btn_title' : 'rankbix_seo_ai_btn_desc');
        var btn = document.getElementById(btnId);
        var origText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Generating\u2026'; }

        fetch(d.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: [
                'action=rankbix_seo_ai_meta',
                'nonce=' + d.nonceAi,
                'provider=' + encodeURIComponent(provider),
                'model='    + encodeURIComponent(model),
                'type='     + encodeURIComponent(type),
                'tone='     + encodeURIComponent(tone ? tone.value : 'professional'),
                'keyword='  + encodeURIComponent(kw ? kw.value : ''),
                'post_title='   + encodeURIComponent(d.postTitle),
                'post_content=' + encodeURIComponent(d.postContent),
                'site_name='    + encodeURIComponent(d.siteName),
            ].join('&')
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) { btn.disabled = false; btn.textContent = origText; }
            if (!data.success) {
                if (errEl) {
                    var msg = (typeof data.data === 'object' && data.data.message) ? data.data.message : (data.data || 'Error. Try again.');
                    errEl.textContent = msg;
                    // show available models if provided
                    if (typeof data.data === 'object' && Array.isArray(data.data.available_models) && data.data.available_models.length) {
                        var list = '\nAvailable models: ' + data.data.available_models.slice(0,6).join(', ');
                        errEl.textContent += list;
                    }
                    errEl.style.display = 'block';
                }
                return;
            }
            var res = data.data;
            if (res.title) {
                var tw = document.getElementById('rankbix_seo_ai_title_wrap');
                var tr = document.getElementById('rankbix_seo_ai_title_result');
                if (tr) tr.textContent = res.title;
                if (tw) tw.style.display = 'block';
            }
            if (res.description) {
                var dw = document.getElementById('rankbix_seo_ai_desc_wrap');
                var dr = document.getElementById('rankbix_seo_ai_desc_result');
                if (dr) dr.textContent = res.description;
                if (dw) dw.style.display = 'block';
            }
        })
        .catch(function(e) {
            if (btn) { btn.disabled = false; btn.textContent = origText; }
            if (errEl) { errEl.textContent = 'Request failed. Check console.'; errEl.style.display = 'block'; }
        });
    };

    window.rmsApplyAi = function(type) {
        if (type === 'title') {
            var res = document.getElementById('rankbix_seo_ai_title_result');
            var inp = document.getElementById('rankbix_seo_title');
            if (res && inp) {
                inp.value = res.textContent;
                document.getElementById('rankbix_seo_prev_title').textContent = res.textContent;
                rmsCount(inp, 'rankbix_seo_tc', 50, 60);
                rmsLenBar('rbs_title_fill', inp.value.length, 50, 60);
                rmsShowApplyNotice('SEO title applied successfully.');
            }
        } else {
            var res = document.getElementById('rankbix_seo_ai_desc_result');
            var inp = document.getElementById('rankbix_seo_desc');
            if (res && inp) {
                inp.value = res.textContent;
                document.getElementById('rankbix_seo_prev_desc').textContent = res.textContent;
                rmsCount(inp, 'rankbix_seo_dc', 120, 160);
                rmsShowApplyNotice('Meta description applied successfully.');
            }
        }
    };

    function rmsShowApplyNotice(msg) {
        var el = document.getElementById('rankbix_seo_ai_apply_notice');
        if (!el) {
            el = document.createElement('div');
            el.id = 'rankbix_seo_ai_apply_notice';
            el.style.cssText = 'margin-top:8px;padding:7px 12px;background:#edfaee;border:1px solid #27ae60;border-radius:5px;color:#1a6830;font-size:13px;';
            var errEl = document.getElementById('rankbix_seo_ai_error');
            if (errEl) errEl.parentNode.insertBefore(el, errEl);
        }
        el.textContent = '✓ ' + msg;
        el.style.display = 'block';
        clearTimeout(el._t);
        el._t = setTimeout(function() { el.style.display = 'none'; }, 3000);
    }

    // Automatic SEO title/description: the post type templates, applied to the title as it is typed.
    // Mirrors RankBixSEO_Meta::apply_template_vars() so the preview matches the page.
    window.rmsAutoSeo = (function () {
        var cfg = d.autoSeo || {};
        function liveTitle() {
            try {
                if (window.wp && wp.data && wp.data.select('core/editor')) {
                    var t = wp.data.select('core/editor').getEditedPostAttribute('title');
                    if (typeof t === 'string') return t;
                }
            } catch (e) {}
            var classic = document.getElementById('title');
            return classic ? classic.value : (d.postTitle || '');
        }
        function apply(tpl, vars) {
            if (!tpl) return '';
            var out = tpl, t = liveTitle();
            var all = Object.assign({}, vars || {}, { '%post_title%': t, '%title%': t });
            Object.keys(all).forEach(function (k) { out = out.split(k).join(all[k] == null ? '' : String(all[k])); });
            return out.replace(/%[a-z][a-z0-9_]*%/g, '').replace(/\s{2,}/g, ' ').trim();
        }
        return {
            liveTitle: liveTitle,
            title: function () { return apply(cfg.titleTpl, cfg.titleVars) || liveTitle(); },
            desc:  function () { return apply(cfg.descTpl, cfg.descVars); },
            refresh: function () {
                var ti = document.getElementById('rankbix_seo_title');
                var de = document.getElementById('rankbix_seo_desc');
                if (ti) ti.placeholder = this.title();
                if (de && this.desc()) de.placeholder = this.desc();
                if (window.rmsUpdateSocialPreviews) window.rmsUpdateSocialPreviews();
            }
        };
    })();

    // Keep the grey placeholders and previews in step with the post title.
    (function () {
        var last = null;
        function check() {
            var t = (function () { try { return wp.data.select('core/editor').getEditedPostAttribute('title'); } catch (e) { var c = document.getElementById('title'); return c ? c.value : null; } })();
            if (t !== last) { last = t; rmsAutoSeo.refresh(); if (window.rmsUpdateKwIndicators) rmsUpdateKwIndicators(); }
        }
        if (window.wp && wp.data && wp.data.subscribe) wp.data.subscribe(check);
        var classic = document.getElementById('title');
        if (classic) classic.addEventListener('input', check);
    })();

    // Social preview sync
    window.rmsUpdateSocialPreviews = function() {
        var title = document.getElementById('rankbix_seo_title');
        var desc  = document.getElementById('rankbix_seo_desc');
        // Empty fields show what the page will really use: the automatic template values.
        var tv = (title && title.value) ? rmsResolve(title.value, 'title') : rmsAutoSeo.title();
        var dv = (desc && desc.value) ? rmsResolve(desc.value, 'desc') : rmsAutoSeo.desc();

        // Social cards: the optional Social Title and Description win over the SEO fields.
        var ogt = document.getElementById('rankbix_seo_og_title');
        var ogd = document.getElementById('rankbix_seo_og_desc');
        var st  = (ogt && ogt.value.trim()) ? ogt.value : (tv || d.postTitle);
        var sd  = (ogd && ogd.value.trim()) ? ogd.value : dv;
        ['rankbix_seo_fb_title', 'rankbix_seo_tw_title', 'rankbix_seo_li_title'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = st;
        });
        ['rankbix_seo_fb_desc', 'rankbix_seo_tw_desc'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = sd;
        });

        // Desktop SERP preview
        var pt = document.getElementById('rankbix_seo_prev_title');
        var pd = document.getElementById('rankbix_seo_prev_desc');
        if (pt) pt.textContent = tv || d.postTitle;
        // No description at all (too little text on the page): say what search engines do instead.
        if (pd) { pd.textContent = dv || d.noAutoDesc || ''; pd.classList.toggle('rbs-serp-desc--none', !dv); }

        // Mobile SERP preview
        var mt = document.getElementById('rbs_serp_m_title');
        var md = document.getElementById('rbs_serp_m_desc');
        if (mt) mt.textContent = tv || d.postTitle;
        if (md) { md.textContent = dv || d.noAutoDesc || ''; md.classList.toggle('rbs-serp-desc--none', !dv); }
    };

    var titleInp = document.getElementById('rankbix_seo_title');
    var descInp  = document.getElementById('rankbix_seo_desc');
    if (titleInp) titleInp.addEventListener('input', rmsUpdateSocialPreviews);
    if (descInp)  descInp.addEventListener('input', rmsUpdateSocialPreviews);

    // OG image media uploader
    window.rmsOgUpload = function() {
        if (typeof wp === 'undefined' || !wp.media) return;
        var frame = wp.media({ title: 'Select OG Image', button: { text: 'Use this image' }, multiple: false });
        frame.on('select', function() {
            var att = frame.state().get('selection').first().toJSON();
            document.getElementById('rankbix_seo_og_image_id').value = att.id;
            var wrap = document.getElementById('rankbix_seo_og_preview_wrap');
            var img  = document.getElementById('rankbix_seo_og_preview_img');
            var btn  = document.getElementById('rankbix_seo_og_upload_btn');
            if (img)  img.src = att.url;
            if (wrap) wrap.style.display = 'block';
            if (btn)  btn.textContent = 'Change Image';
            rmsUpdateImages();
        });
        frame.open();
    };

    window.rmsOgRemove = function() {
        document.getElementById('rankbix_seo_og_image_id').value = '';
        var wrap = document.getElementById('rankbix_seo_og_preview_wrap');
        if (wrap) wrap.style.display = 'none';
        var img = document.getElementById('rankbix_seo_og_preview_img');
        if (img) img.removeAttribute('src');
        var btn = document.getElementById('rankbix_seo_og_upload_btn');
        if (btn) btn.textContent = 'Select Image';
        rmsUpdateImages();
    };

    // Update preview images used in social cards.
    window.rmsUpdateImages = function() {
        var ogIdInput = document.getElementById('rankbix_seo_og_image_id');
        var selectedImage = '';

        // 1) OG preview wrap - visible when PHP resolved any image (custom OG, featured, or default).
        //    Use getAttribute('src') to get the raw value; element.src resolves missing attr to page URL.
        var ogPreviewWrap = document.getElementById('rankbix_seo_og_preview_wrap');
        var ogPreviewImg  = document.getElementById('rankbix_seo_og_preview_img');
        var wrapVisible   = ogPreviewWrap &&
                            ogPreviewWrap.style.display !== 'none' &&
                            !ogPreviewWrap.classList.contains('rankbix-seo-hidden');
        if (wrapVisible && ogPreviewImg) {
            var ogSrc = ogPreviewImg.getAttribute('src');
            if (ogSrc) selectedImage = ogSrc;
        }

        // 2a) Classic editor: featured image in #postimagediv
        if (!selectedImage) {
            var postImgDiv = document.getElementById('postimagediv');
            if (postImgDiv) {
                var featuredImg = postImgDiv.querySelector('img');
                if (featuredImg && featuredImg.src) selectedImage = featuredImg.src;
            }
        }

        // 2b) Block editor: featured image via wp.data store (Gutenberg)
        if (!selectedImage && typeof wp !== 'undefined' && wp.data) {
            try {
                var editorStore = wp.data.select('core/editor');
                var mediaId = editorStore && editorStore.getEditedPostAttribute('featured_media');
                if (mediaId) {
                    var media = wp.data.select('core').getMedia(mediaId);
                    if (media && media.source_url) selectedImage = media.source_url;
                }
            } catch (e) {}
        }

        // 3) Fallback to default OG image from settings (localized)
        if (!selectedImage && typeof d !== 'undefined' && d.defaultOg) {
            selectedImage = d.defaultOg;
        }

        // Validate: reject admin-page URLs and non-image URLs.
        // NOTE: Do NOT fall back to the current card DOM - that creates a circular
        // self-reference that prevents the placeholder from ever appearing after Remove.
        function isLikelyImageUrl(u) {
            if (!u || typeof u !== 'string') return false;
            if (u.indexOf('/wp-admin/') !== -1) return false;
            if (u.indexOf('data:image/') === 0) return true;
            return !!u.match(/\.(jpe?g|png|gif|webp|svg)(?:[?#].*)?$/i);
        }

        if (selectedImage && !isLikelyImageUrl(selectedImage)) {
            selectedImage = '';
        }

        var placeholder = '<span class="placeholder">No image selected</span>';

        // Update all social card image containers
        document.querySelectorAll('.rankbix-seo-social-card .rankbix-seo-social-card-img').forEach(function(container) {
            if (selectedImage) {
                var img = document.createElement('img');
                img.src = selectedImage;
                img.onerror = function() { container.innerHTML = placeholder; };
                container.innerHTML = '';
                container.appendChild(img);
            } else {
                container.innerHTML = placeholder;
            }
        });

        // Update SERP preview thumbnails (desktop + mobile)
        ['rankbix_seo_prev_img', 'rbs_serp_m_img'].forEach(function(imgId) {
            var img = document.getElementById(imgId);
            if (!img) return;
            if (selectedImage) {
                img.src = selectedImage;
                img.classList.remove('rankbix-seo-hidden');
            } else {
                img.src = '';
                img.classList.add('rankbix-seo-hidden');
            }
        });
    };

    // Classic editor: listen for WP thumbnail set/remove jQuery events
    document.addEventListener('set-post-thumbnail',    function() { setTimeout(rmsUpdateImages, 60); });
    document.addEventListener('remove-post-thumbnail', function() { setTimeout(rmsUpdateImages, 60); });

    // Classic editor: MutationObserver fallback on #postimagediv
    (function() {
        var postImgDiv = document.getElementById('postimagediv');
        if (!postImgDiv || typeof MutationObserver === 'undefined') return;
        var obs = new MutationObserver(function() { rmsUpdateImages(); });
        var inside = postImgDiv.querySelector('.inside') || postImgDiv;
        obs.observe(inside, { childList: true, subtree: true, attributes: true });
    })();

    // Block editor: subscribe to Gutenberg featured image changes via wp.data
    (function() {
        if (typeof wp === 'undefined' || !wp.data || !wp.data.subscribe) return;
        var prevFeaturedId = null;
        wp.data.subscribe(function() {
            try {
                var editorStore = wp.data.select('core/editor');
                if (!editorStore) return;
                var currentId = editorStore.getEditedPostAttribute('featured_media');
                if (currentId === prevFeaturedId) return;
                prevFeaturedId = currentId;
                setTimeout(rmsUpdateImages, 150);
            } catch (e) {}
        });
    })();

    // Schema type switching - works with any panel registered via do_action('rankbix_seo_schema_panels')
    window.rmsSchemaType = function(val) {
        document.querySelectorAll('.rankbix-seo-schema-panel').forEach(function(el) {
            el.classList.remove('visible');
        });
        var active = document.getElementById('rankbix_seo_schema_' + val);
        if (active) active.classList.add('visible');
    };

    // HowTo steps
    var rmsHowtoCount = d.howtoCount || 0;

    window.rmsHowtoAdd = function() {
        var list = document.getElementById('rankbix_seo_howto_steps_list');
        var idx  = rmsHowtoCount++;
        var div  = document.createElement('div');
        div.className = 'rankbix-seo-howto-step';

        var num = document.createElement('div');
        num.className = 'rankbix-seo-howto-step-num';
        num.textContent = 'Step ' + (idx + 1);

        var nameInp = document.createElement('input');
        nameInp.type = 'text';
        nameInp.name = 'rankbix_seo_howto_steps[' + idx + '][name]';
        nameInp.placeholder = 'Step name';

        var textArea = document.createElement('textarea');
        textArea.name = 'rankbix_seo_howto_steps[' + idx + '][text]';
        textArea.placeholder = 'Describe this step...';

        var removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'rankbix-seo-howto-remove-btn';
        removeBtn.textContent = '\xd7';
        removeBtn.addEventListener('click', function() {
            div.parentNode.removeChild(div);
            rmsHowtoRenumber();
        });

        div.appendChild(num);
        div.appendChild(nameInp);
        div.appendChild(textArea);
        div.appendChild(removeBtn);
        list.appendChild(div);
        nameInp.focus();
        rmsHowtoRenumber();
    };

    function rmsHowtoRenumber() {
        document.querySelectorAll('.rankbix-seo-howto-step').forEach(function(step, i) {
            var label = step.querySelector('.rankbix-seo-howto-step-num');
            if (label) label.textContent = 'Step ' + (i + 1);
            step.querySelectorAll('input, textarea').forEach(function(el) {
                el.name = el.name.replace(/\[\d+\]/, '[' + i + ']');
            });
        });
    }

    var howtoList = document.getElementById('rankbix_seo_howto_steps_list');
    if (howtoList) {
        howtoList.addEventListener('click', function(e) {
            if (e.target.classList.contains('rankbix-seo-howto-remove-btn')) {
                var step = e.target.closest('.rankbix-seo-howto-step');
                if (step) { step.parentNode.removeChild(step); rmsHowtoRenumber(); }
            }
        });
    }

    // FAQ Schema
    var rmsFaqCount = d.faqCount || 0;

    window.rmsFaqAdd = function() {
        var list = document.getElementById('rankbix_seo_faq_list');
        var idx  = rmsFaqCount++;
        var item = document.createElement('div');
        item.className = 'rankbix-seo-faq-item';
        item.id = 'rankbix_seo_faq_' + idx;

        var num = document.createElement('div');
        num.className = 'rankbix-seo-faq-num';
        num.textContent = 'Question ' + (idx + 1);

        var qInp = document.createElement('input');
        qInp.type = 'text';
        qInp.name = 'rankbix_seo_faq[' + idx + '][q]';
        qInp.placeholder = 'e.g. What is RankBix SEO?';

        var aTA = document.createElement('textarea');
        aTA.name = 'rankbix_seo_faq[' + idx + '][a]';
        aTA.placeholder = 'Write a clear, helpful answer...';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'rankbix-seo-faq-remove';
        btn.title = 'Remove';
        btn.textContent = '\xd7';
        btn.addEventListener('click', function() { rmsFaqRemove(btn); });

        var inner = document.createElement('div');
        inner.style.marginBottom = '8px';
        inner.appendChild(qInp);
        inner.appendChild(aTA);

        item.appendChild(num);
        item.appendChild(inner);
        item.appendChild(btn);
        list.appendChild(item);
        qInp.focus();
        rmsFaqRenumber();
    };

    window.rmsFaqRemove = function(btn) {
        var item = btn.closest('.rankbix-seo-faq-item');
        if (item) item.parentNode.removeChild(item);
        rmsFaqRenumber();
    };

    function rmsFaqRenumber() {
        document.querySelectorAll('.rankbix-seo-faq-item').forEach(function(item, i) {
            var num = item.querySelector('.rankbix-seo-faq-num');
            if (num) num.textContent = 'Question ' + (i + 1);
            item.querySelectorAll('input, textarea').forEach(function(el) {
                el.name = el.name.replace(/\[\d+\]/, '[' + i + ']');
            });
        });
    }

    /**
     * Counts the keyword as a whole word in any language. \b only knows a-z, so it never matched keywords
     * in Hindi, Arabic and other scripts.
     */
    function rmsKeywordCount(text, kw) {
        if (!kw) return 0;
        var escaped = kw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        try {
            return (String(text).toLowerCase().match(new RegExp('(?:^|[^\\p{L}\\p{M}\\p{N}])' + escaped + '(?=$|[^\\p{L}\\p{M}\\p{N}])', 'gu')) || []).length;
        } catch (e) { // very old browsers without Unicode regex support
            return (String(text).toLowerCase().match(new RegExp('\\b' + escaped + '\\b', 'g')) || []).length;
        }
    }

    /** The post's HTML from the block or classic editor, or '' when only the saved plain text is available. */
    function rmsGetContentHtml() {
        if (typeof wp !== 'undefined' && wp.data && wp.data.select) {
            try {
                var html = wp.data.select('core/editor').getEditedPostContent();
                if (html && html.trim()) return html;
            } catch(e) {}
        }
        if (typeof tinymce !== 'undefined') {
            var ed = tinymce.get('content');
            if (ed && !ed.isHidden()) return ed.getContent();
        }
        return '';
    }

    /** Plain text of some HTML, with a space between blocks so the last word of one never joins the first of the next. */
    function rmsHtmlToText(html) {
        var tmp = document.createElement('div');
        tmp.innerHTML = String(html).replace(/<\/(p|li|h[1-6]|td|th|div|blockquote|figcaption|dd|dt|pre|tr|section|article)>|<br\s*\/?>/gi, ' $&');
        return (tmp.textContent || tmp.innerText || '').replace(/\s+/g, ' ').trim();
    }

    function rmsGetContent() {
        var html = rmsGetContentHtml();
        return html ? rmsHtmlToText(html) : (d.postContent || '');
    }

    /**
     * The prose that readability is measured on: paragraphs, list items, quotes and captions, each ending a
     * sentence. Headings, tables, code and shortcodes are left out, because they are not sentences.
     */
    function rmsReadableText() {
        var html = rmsGetContentHtml();
        if (!html) return (d.postContent || '').replace(/\[[^\]]*\]/g, ' ');
        var root = document.createElement('div');
        root.innerHTML = html;
        root.querySelectorAll('h1,h2,h3,h4,h5,h6,table,pre,code,script,style,noscript,svg,iframe,figure > img').forEach(function(el) { el.parentNode && el.parentNode.removeChild(el); });
        var blocks = [];
        root.querySelectorAll('p,li,blockquote,figcaption,dd,dt').forEach(function(el) {
            if (el.querySelector('p,li,blockquote')) return; // its inner blocks are read on their own
            var t = rmsHtmlToText(el.innerHTML).replace(/\[[^\]]*\]/g, ' ').replace(/\s+/g, ' ').trim();
            if (t) blocks.push(/[.!?…:;\u0964\u0965\u061F\u06D4\u3002\uFF01\uFF1F]["'”’)]*$/.test(t) ? t : t + '.'); // a block always ends its sentence
        });
        if (!blocks.length) return rmsHtmlToText(html).replace(/\[[^\]]*\]/g, ' ');
        return blocks.join('\n');
    }

    /**
     * Letters in a word, for LIX. Vowel signs count (in Hindi and other Indian scripts they are written
     * sounds), but the virama that joins two consonants and the nukta dot do not.
     */
    var rmsNotLetters = String.fromCharCode(0x094D, 0x09CD, 0x0A4D, 0x0ACD, 0x0B4D, 0x0BCD, 0x0C4D, 0x0CCD, 0x0D4D, 0x093C, 0x09BC, 0x0A3C, 0x0ABC, 0x0B3C, 0x0CBC);
    function rmsLetterCount(word) {
        try {
            return (String(word).match(new RegExp('[\\p{L}\\p{M}]', 'gu')) || []).filter(function(c) { return rmsNotLetters.indexOf(c) === -1; }).length;
        } catch (e) {
            return String(word).replace(/[^A-Za-z]/g, '').length;
        }
    }

    /** Words for readability: tokens with at least one letter or digit. Web and email addresses are not words. */
    function rmsWords(text) {
        return String(text).split(/\s+/).filter(function(w) { return !/^[(\["']*(?:https?:\/\/|www\.)|@[^\s]+\./i.test(w) && /[0-9A-Za-zÀ-￿]/.test(w); });
    }

    // Readability analysis
    window.rmsRunReadability = function() {
        var content = rmsGetContent();
        var prose   = rmsReadableText();
        if (!content || !content.trim()) {
            var errEl = document.getElementById('rankbix_seo_read_error');
            if (errEl) { errEl.textContent = 'No content to analyse.'; errEl.style.display = 'block'; }
            return;
        }

        var scoreEl = document.getElementById('rankbix_seo_read_score');
        var labelEl = document.getElementById('rankbix_seo_read_label');
        var resultsEl = document.getElementById('rankbix_seo_read_results');
        var checksEl  = document.getElementById('rankbix_seo_read_checks');

        // Sentences end at . ! ? and at the end of every paragraph or list item.
        var sentences = prose.replace(/([.!?\u2026\u0964\u0965\u061F\u06D4]+["'\u201d\u2019)]*)\s+/g, '$1\n').replace(/([\u3002\uFF01\uFF1F])/g, '$1\n').split('\n').map(function(s) { return s.trim(); }).filter(function(s) { return rmsWords(s).length > 1; });
        var words     = rmsWords(sentences.join(' '));
        var syllables = 0;
        words.forEach(function(w) { syllables += rmsCountSyllables(w); });
        // The Flesch formula is for English: text that is mostly in another script is not scored.
        var latin     = words.filter(function(w) { return /[A-Za-z]/.test(w); }).length;
        var english   = words.length > 0 && latin / words.length >= 0.6;

        var flesch = 0;
        if (english && sentences.length > 0) {
            flesch = 206.835 - 1.015 * (words.length / sentences.length) - 84.6 * (syllables / latin);
            flesch = Math.max(0, Math.min(100, Math.round(flesch)));
        }

        // Other languages: LIX, a readability index made for any language. It uses sentence length and the
        // share of long words (more than 6 letters), so it needs no English syllable rules. Lower is easier.
        var lix = 0, lixGrade = '';
        if (!english && words.length > 0 && sentences.length > 0) {
            var longWords = words.filter(function(w) { return rmsLetterCount(w) > 6; }).length;
            lix = Math.round(words.length / sentences.length + (longWords * 100) / words.length);
            lixGrade = lix < 30 ? 'Very Easy' : (lix < 40 ? 'Easy' : (lix < 50 ? 'Standard' : (lix < 60 ? 'Difficult' : 'Very Difficult')));
        }

        var grade = flesch >= 90 ? 'Very Easy' : (flesch >= 70 ? 'Easy' : (flesch >= 60 ? 'Standard' : (flesch >= 50 ? 'Fairly Difficult' : 'Difficult')));
        if (scoreEl) {
            scoreEl.textContent = english ? flesch : (lixGrade ? lix : '-');
            scoreEl.style.color = english ? (flesch >= 60 ? '#2e7d32' : (flesch >= 40 ? '#e65100' : '#c62828'))
                                          : (!lixGrade ? '' : (lix < 40 ? '#2e7d32' : (lix < 50 ? '#e65100' : '#c62828')));
        }
        if (labelEl) labelEl.textContent = english ? grade : (lixGrade || 'Not measured');
        var subEl = document.getElementById('rankbix_seo_read_sub');
        if (subEl) subEl.textContent = english ? 'Flesch Score' : 'LIX Score';
        var tipEl = document.getElementById('rankbix_seo_read_tip');
        if (tipEl) tipEl.innerHTML = english
            ? '<strong>Flesch Reading Ease:</strong> 90-100 = Very Easy, 70-80 = Easy, 60-70 = Standard, 50-60 = Fairly Difficult, 0-50 = Difficult. Higher is easier.'
            : '<strong>LIX readability index:</strong> under 30 = Very Easy, 30-40 = Easy, 40-50 = Standard, 50-60 = Difficult, over 60 = Very Difficult. Lower is easier. Used for languages other than English, where the Flesch score does not work.';

        var avgWords = words.length / Math.max(1, sentences.length);
        // Every long sentence, longest first, with its word count.
        var longSentExamples = sentences.map(function(s) { return { text: s, words: rmsWords(s).length }; })
            .filter(function(s) { return s.words > 20; })
            .sort(function(a, b) { return b.words - a.words; });
        var longSents = longSentExamples.length;
        var passiveExamples = sentences.filter(function(s) { return /\b(was|were|is|are|been|being)\s+\w+ed\b/i.test(s); });
        var passiveCount = (prose.match(/\b(was|were|is|are|been|being)\s+\w+ed\b/gi) || []).length;
        var transitWords = (prose.match(/\b(however|therefore|furthermore|additionally|moreover|consequently|nevertheless|meanwhile|subsequently|thus|hence|accordingly|besides|likewise|similarly|also|although|whereas|conversely|alternatively|notwithstanding|nonetheless)\b/gi) || []).length;

        var kw = document.getElementById('rankbix_seo_focus');
        var kwVal = kw ? kw.value.trim().toLowerCase() : '';
        var kwCount = rmsKeywordCount(content, kwVal);
        var kwDensity = words.length > 0 && kwVal ? ((kwCount / words.length) * 100).toFixed(1) : null;

        var checks = [
            english
                ? { pass: flesch >= 60, type: 'reading_ease', text: 'Reading ease score: ' + flesch + ' (' + grade + '), from ' + words.length + ' words in ' + sentences.length + ' sentences. Headings, tables and code are not counted', examples: [] }
                : ( lixGrade
                    ? { pass: lix < 50, type: 'reading_ease', text: 'Readability (LIX): ' + lix + ' (' + lixGrade + '), from ' + words.length + ' words in ' + sentences.length + ' sentences. Lower is easier; aim for under 50', examples: [] }
                    : { pass: true, type: 'reading_ease', text: 'Readability: not enough text to measure', examples: [] } ),
            { pass: avgWords <= 20,    type: 'avg_sentence_length', text: 'Average sentence length: ' + Math.round(avgWords) + ' words' + (avgWords > 20 ? ' (aim for under 20)' : ''), examples: [] },
            { pass: longSents === 0,   type: 'long_sentences',      text: 'Long sentences (>20 words): ' + longSents + (longSents > 0 ? ' found' : ' (good)'),                          examples: longSentExamples },
            english
                ? { pass: passiveCount <= 2, type: 'passive_voice', text: 'Passive voice: ' + passiveCount + ' instances' + (passiveCount > 2 ? ' (try to reduce)' : ''), examples: passiveExamples }
                : { pass: true, type: 'passive_voice', text: 'Passive voice: not measured for this language', examples: [] },
            english
                ? { pass: transitWords >= 3, type: 'transition_words', text: 'Transition words: ' + transitWords + (transitWords < 3 ? ' (add more for flow)' : ' (good)'), examples: [] }
                : { pass: true, type: 'transition_words', text: 'Transition words: not measured for this language', examples: [] },
        ];

        if (kwDensity !== null) {
            var density = parseFloat(kwDensity);
            checks.push({ pass: density >= 0.5 && density <= 2.5, type: 'keyword_density', text: 'Keyword density: ' + kwDensity + '%' + (density < 0.5 ? ' (too low)' : (density > 2.5 ? ' (too high, risk of keyword stuffing)' : ' (good)')), examples: [] });
        }

        if (checksEl) {
            checksEl.innerHTML = checks.map(function(c) {
                var hasDetail = !c.pass && c.examples && c.examples.length > 0;
                var detailId = 'rankbix-rdc-' + c.type;
                var row = '<div class="rankbix-seo-check ' + (c.pass ? 'pass' : 'fail') + (hasDetail ? ' rankbix-seo-check--clickable' : '') + '"'
                    + (hasDetail ? ' onclick="var e=document.getElementById(\'' + detailId + '\');if(e)e.style.display=e.style.display===\'block\'?\'none\':\'block\';"' : '')
                    + ' data-type="' + c.type + '">'
                    + '<i class="icon">' + (c.pass ? rbpSvgCheck : rbpSvgCross) + '</i>'
                    + '<span>' + c.text + '</span>'
                    + (hasDetail ? '<span class="rankbix-seo-check-expand">' + rbpSvgChevDown + '</span>' : '')
                    + '</div>';
                if (hasDetail) {
                    row += '<div id="' + detailId + '" class="rankbix-seo-check-detail" style="display:none">'
                        + '<div class="rankbix-seo-check-detail-inner">'
                        + c.examples.slice(0, 10).map(function(s) {
                            var text = typeof s === 'string' ? s : s.text;
                            var safe = text.trim().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                            return '<p>' + (typeof s === 'string' ? '' : '<strong>' + s.words + ' words:</strong> ') + safe + '</p>';
                        }).join('')
                        + (c.examples.length > 10 ? '<p><em>' + (c.examples.length - 10) + ' more</em></p>' : '')
                        + '</div></div>';
                }
                return row;
            }).join('');
        }

        if (resultsEl) resultsEl.style.display = 'block';
    };

    /**
     * English syllables by rule: silent "e" and "-es"/"-ed" endings are not counted, spoken ones ("pages",
     * "wanted", "simple") are, and vowel pairs said as two syllables ("media", "actual") count twice.
     */
    function rmsCountSyllables(word) {
        word = word.toLowerCase().replace(/[^a-z]/g, '');
        if (!word) return 0;
        if (word.length <= 3) return 1;
        word = word.replace(/que$/, 'k').replace(/([^aeiouy])les$/, '$1le');
        word = word.replace(/([^aeiouy])e(ly|ment|ful|ness|less)$/, '$1$2'); // conversely, management: silent "e" before a suffix
        if (/[^aeiouy]le$/.test(word)) { /* simple, little: the "le" is spoken */ }
        else if (/(?:[sxzgc]|ch|sh)es$/.test(word)) word = word.replace(/es$/, 'iz');
        else if (/[td]ed$/.test(word)) word = word.replace(/ed$/, 'id');
        else word = word.replace(/(?:es|ed|e)$/, '');
        word = word.replace(/^y/, '');
        var groups = word.match(/[aeiouy]{1,2}/g);
        var count  = (groups ? groups.length : 0) + (word.match(/[^tscx]ia|[^gq]ua(?!g)|ea$|ie(?=r$)|[^tscgx]io|eo(?!p)/g) || []).length; // not "-tial", "-cial", "-tion"
        return Math.max(1, count);
    }

    // Internal link suggestions
    window.rmsLinkSuggest = function() {
        var resultsEl = document.getElementById('rankbix_seo_link_suggest_results');
        if (resultsEl) resultsEl.textContent = 'Searching\u2026';

        var kw = document.getElementById('rankbix_seo_focus');
        fetch(d.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: [
                'action=rankbix_seo_link_suggest',
                'nonce=' + d.nonceSuggest,
                'post_id=' + d.postId,
                'kw=' + encodeURIComponent(kw ? kw.value : ''),
                // The editor's current text, so unsaved changes count and pages it already links to are skipped.
                'content=' + encodeURIComponent(rmsGetContentHtml()),
            ].join('&')
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.success || !data.data.suggestions.length) {
                if (resultsEl) resultsEl.textContent = 'No related posts found.';
                return;
            }
            var frag = document.createDocumentFragment();
            data.data.suggestions.forEach(function(s) {
                var item = document.createElement('div');
                item.className = 'rankbix-seo-link-suggest-item';

                var a = document.createElement('a');
                a.href = s.url;
                a.target = '_blank';
                a.textContent = s.title;
                item.appendChild(a);

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'rankbix-seo-btn copy-btn';
                btn.textContent = 'Copy link';
                btn.addEventListener('click', (function(url, title) {
                    return function() { rmsCopyLink(this, url, title); };
                })(s.url, s.title));
                item.appendChild(btn);

                frag.appendChild(item);
            });
            if (resultsEl) { resultsEl.textContent = ''; resultsEl.appendChild(frag); }
        })
        .catch(function() {
            if (resultsEl) resultsEl.textContent = 'Request failed.';
        });
    };

    window.rmsCopyLink = function(btn, url, title) {
        var esc = function(v) { return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };
        var text = '<a href="' + esc(url) + '">' + esc(title) + '</a>';
        var done = function() {
            btn.textContent = 'Copied!';
            setTimeout(function() { btn.textContent = 'Copy link'; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function() { fallback(); });
        } else {
            fallback();
        }
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;top:-9999px;left:-9999px';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try { document.execCommand('copy'); done(); } catch(e) {}
            document.body.removeChild(ta);
        }
    };

    function rmsEsc(str) {
        return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // Init: trigger analysis if keyword already set, otherwise show saved score
    if (d.hasFocus) {
        setTimeout(rmsRunAnalysis, 300);
    } else {
        rmsUpdateScoreRing(null);
    }

    // Init: update images on load
    setTimeout(function() {
        if (typeof rmsUpdateImages === 'function') rmsUpdateImages();
    }, 50);

    // Init: length bars, KD chip, and keyword indicators from saved values
    (function() {
        var t  = document.getElementById('rankbix_seo_title');
        var de = document.getElementById('rankbix_seo_desc');
        if (t)  { window.rmsLenBar('rbs_title_fill', rmsLen(t), 50, 60);  window.rmsCount(t, 'rankbix_seo_tc', 50, 60); }
        if (de) { window.rmsLenBar('rbs_desc_fill', rmsLen(de), 120, 160); window.rmsCount(de, 'rankbix_seo_dc', 120, 160); }
        rmsUpdateKDChip();
        rmsUpdateKwIndicators();
    })();

    // TOC column picker - keep .active class in sync with radio selection
    document.querySelectorAll('.rbs-toc-col-picker input[type="radio"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            var picker = this.closest('.rbs-toc-col-picker');
            if (!picker) return;
            picker.querySelectorAll('.rbs-toc-col-opt').forEach(function(opt) { opt.classList.remove('active'); });
            this.closest('.rbs-toc-col-opt').classList.add('active');
        });
    });

})();
