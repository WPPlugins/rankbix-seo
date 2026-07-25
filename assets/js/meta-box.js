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
        if (id === 'keywords') rmsRunAnalysis();
        if (id === 'readability') rmsRunReadability();
    };

    // Character counter
    window.rmsCount = function(el, cid, warn, max) {
        var len = el.value.length;
        var counter = document.getElementById(cid);
        if (!counter) return;
        counter.textContent = len + '/' + max;
        counter.className = 'rankbix-seo-counter ' + (len > max ? 'bad' : (len >= warn ? 'good' : 'warn'));
    };

    // Keep the keywords tab input in sync with the SEO tab focus field
    var focusInput = document.getElementById('rankbix_seo_focus');
    if (focusInput) {
        focusInput.addEventListener('input', function() {
            var kd = document.getElementById('rankbix_seo_kw_display');
            if (kd) kd.value = this.value;
            rmsUpdateSocialPreviews();
        });
    }

    window.rmsLiveAnalyze = function() {
        clearTimeout(rmsLiveAnalyze._t);
        rmsLiveAnalyze._t = setTimeout(rmsRunAnalysis, 800);
    };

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
            ].join('&')
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) rmsRenderAnalysis(data.data);
        })
        .catch(function() {});
    };

    function rmsRenderAnalysis(checks) {
        var panel = document.getElementById('rankbix_seo_analysis_panel');
        if (!panel) return;
        var html = '';
        checks.forEach(function(c) {
            html += '<div class="rankbix-seo-check ' + (c.pass ? 'pass' : 'fail') + '">'
                + '<i class="icon">' + (c.pass ? rbpSvgCheck : rbpSvgCross) + '</i>'
                + '<span>' + c.text + '</span></div>';
        });
        panel.innerHTML = html;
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

    // Populate the provider/model select — fetch from server only when the AI tab is opened.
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
                rmsCount(inp, 'rankbix_seo_tc', 60, 70);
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

    // Social preview sync
    window.rmsUpdateSocialPreviews = function() {
        var title = document.getElementById('rankbix_seo_title');
        var desc  = document.getElementById('rankbix_seo_desc');
        var tv = title ? title.value : d.postTitle;
        var dv = desc ? desc.value : '';

        ['rankbix_seo_fb_title', 'rankbix_seo_tw_title'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = tv || d.postTitle;
        });
        ['rankbix_seo_fb_desc', 'rankbix_seo_tw_desc'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = dv;
        });

        // Also update SERP preview
        var pt = document.getElementById('rankbix_seo_prev_title');
        var pd = document.getElementById('rankbix_seo_prev_desc');
        if (pt) pt.textContent = tv || d.postTitle;
        if (pd) pd.textContent = dv;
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
        var btn = document.getElementById('rankbix_seo_og_upload_btn');
        if (btn) btn.textContent = 'Select Image';
        rmsUpdateImages();
    };

    // Update preview images used in social cards.
    window.rmsUpdateImages = function() {
        var ogIdInput = document.getElementById('rankbix_seo_og_image_id');
        var selectedImage = '';

        // 1) Explicit OG image selected via our meta box
        if (ogIdInput && ogIdInput.value) {
            var ogPreviewImg = document.getElementById('rankbix_seo_og_preview_img');
            if (ogPreviewImg && ogPreviewImg.src) selectedImage = ogPreviewImg.src;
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
        // NOTE: Do NOT fall back to the current card DOM — that creates a circular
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

        // Update the small SERP preview image under the meta description
        var prevImg = document.getElementById('rankbix_seo_prev_img');
        if (prevImg) {
            if (selectedImage) {
                prevImg.src = selectedImage;
                prevImg.style.display = '';
            } else {
                prevImg.src = '';
                prevImg.style.display = 'none';
            }
        }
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

    // Schema type switching — works with any panel registered via do_action('rankbix_seo_schema_panels')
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

    function rmsGetContent() {
        if (typeof wp !== 'undefined' && wp.data && wp.data.select) {
            try {
                var html = wp.data.select('core/editor').getEditedPostContent();
                if (html && html.trim()) {
                    var tmp = document.createElement('div');
                    tmp.innerHTML = html;
                    return tmp.textContent || tmp.innerText || '';
                }
            } catch(e) {}
        }
        if (typeof tinymce !== 'undefined') {
            var ed = tinymce.get('content');
            if (ed && !ed.isHidden()) {
                var tmp2 = document.createElement('div');
                tmp2.innerHTML = ed.getContent();
                return tmp2.textContent || tmp2.innerText || '';
            }
        }
        return d.postContent || '';
    }

    // Readability analysis
    window.rmsRunReadability = function() {
        var content = rmsGetContent();
        if (!content || !content.trim()) {
            var errEl = document.getElementById('rankbix_seo_read_error');
            if (errEl) { errEl.textContent = 'No content to analyse.'; errEl.style.display = 'block'; }
            return;
        }

        var scoreEl = document.getElementById('rankbix_seo_read_score');
        var labelEl = document.getElementById('rankbix_seo_read_label');
        var resultsEl = document.getElementById('rankbix_seo_read_results');
        var checksEl  = document.getElementById('rankbix_seo_read_checks');

        var sentences = content.replace(/([.!?])\s+/g, '$1\n').split('\n').filter(function(s) { return s.trim().length > 5; });
        var words     = content.split(/\s+/).filter(function(w) { return w.length > 0; });
        var syllables = 0;
        words.forEach(function(w) { syllables += rmsCountSyllables(w); });

        var flesch = 0;
        if (sentences.length > 0 && words.length > 0) {
            flesch = 206.835 - 1.015 * (words.length / sentences.length) - 84.6 * (syllables / words.length);
            flesch = Math.max(0, Math.min(100, Math.round(flesch)));
        }

        if (scoreEl) { scoreEl.textContent = flesch; scoreEl.style.color = flesch >= 60 ? '#2e7d32' : (flesch >= 40 ? '#e65100' : '#c62828'); }

        var grade = flesch >= 90 ? 'Very Easy' : (flesch >= 70 ? 'Easy' : (flesch >= 60 ? 'Standard' : (flesch >= 50 ? 'Fairly Difficult' : 'Difficult')));
        if (labelEl) labelEl.textContent = grade;

        var avgWords = words.length / Math.max(1, sentences.length);
        var longSentExamples = sentences.filter(function(s) { return s.split(' ').length > 20; });
        var longSents = longSentExamples.length;
        var passiveExamples = sentences.filter(function(s) { return /\b(was|were|is|are|been|being)\s+\w+ed\b/gi.test(s); });
        var passiveCount = (content.match(/\b(was|were|is|are|been|being)\s+\w+ed\b/gi) || []).length;
        var transitWords = (content.match(/\b(however|therefore|furthermore|additionally|moreover|consequently|nevertheless|meanwhile|subsequently|thus|hence|accordingly|besides|likewise|similarly|also|although|whereas|conversely|alternatively|notwithstanding|nonetheless)\b/gi) || []).length;

        var kw = document.getElementById('rankbix_seo_focus');
        var kwVal = kw ? kw.value.trim().toLowerCase() : '';
        var kwCount = kwVal ? (content.toLowerCase().match(new RegExp('\\b' + kwVal.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b', 'g')) || []).length : 0;
        var kwDensity = words.length > 0 && kwVal ? ((kwCount / words.length) * 100).toFixed(1) : null;

        var checks = [
            { pass: flesch >= 60,      type: 'reading_ease',       text: 'Reading ease score: ' + flesch + ' (' + grade + ')',                                                         examples: [] },
            { pass: avgWords <= 20,    type: 'avg_sentence_length', text: 'Average sentence length: ' + Math.round(avgWords) + ' words' + (avgWords > 20 ? ' (aim for under 20)' : ''), examples: [] },
            { pass: longSents === 0,   type: 'long_sentences',      text: 'Long sentences (>20 words): ' + longSents + (longSents > 0 ? ' found' : ' — good'),                          examples: longSentExamples },
            { pass: passiveCount <= 2, type: 'passive_voice',       text: 'Passive voice: ' + passiveCount + ' instances' + (passiveCount > 2 ? ' (try to reduce)' : ''),               examples: passiveExamples },
            { pass: transitWords >= 3, type: 'transition_words',    text: 'Transition words: ' + transitWords + (transitWords < 3 ? ' (add more for flow)' : ' — good'),               examples: [] },
        ];

        if (kwDensity !== null) {
            var density = parseFloat(kwDensity);
            checks.push({ pass: density >= 0.5 && density <= 2.5, type: 'keyword_density', text: 'Keyword density: ' + kwDensity + '%' + (density < 0.5 ? ' (too low)' : (density > 2.5 ? ' (too high — keyword stuffing risk)' : ' — good')), examples: [] });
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
                        + c.examples.slice(0, 3).map(function(s) {
                            return '<p>' + s.trim().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</p>';
                        }).join('')
                        + '</div></div>';
                }
                return row;
            }).join('');
        }

        if (resultsEl) resultsEl.style.display = 'block';
    };

    function rmsCountSyllables(word) {
        word = word.toLowerCase().replace(/[^a-z]/g, '');
        if (!word) return 0;
        var count = word.match(/[aeiouy]+/g);
        return count ? count.length : 1;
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
        var text = '<a href="' + url + '">' + title + '</a>';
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

    // Init: trigger analysis if keyword already set
    if (d.hasFocus) {
        setTimeout(rmsRunAnalysis, 300);
    }

    // Init: update images on load
    setTimeout(function() {
        if (typeof rmsUpdateImages === 'function') rmsUpdateImages();
    }, 50);

})();
