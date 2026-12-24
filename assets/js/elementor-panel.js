/* global Marionette, elementor, rankbixElementorData, $e */
(function($){
    'use strict';

    var d = window.rankbixElementorData || {};
    var fields = {
        seo_title:     d.seo_title     || '',
        seo_desc:      d.seo_desc      || '',
        focus_keyword: d.focus_keyword || '',
        noindex:       d.noindex       || '',
        nofollow:      d.nofollow      || '',
        noarchive:     d.noarchive     || '',
        nosnippet:     d.nosnippet     || '',
        cornerstone:   d.cornerstone   || '',
        canonical:     d.canonical     || ''
    };
    var isDirty = false;

    /* ── URL breadcrumb formatter ──────────────────────────────── */
    function formatBreadcrumb(url) {
        try {
            var p   = new URL(url);
            var seg = p.pathname.split('/').filter(Boolean);
            return p.hostname + (seg.length ? ' › ' + seg.join(' › ') : '');
        } catch(e) { return url; }
    }

    /* ── Build panel HTML ──────────────────────────────────────── */
    function buildHTML() {
        var urlCrumb = formatBreadcrumb(d.post_url || '');

        return (
            '<div class="rbx-panel">' +

            /* Sub-tab bar */
            '<div class="rbx-tabs">' +
                '<button class="rbx-tab is-active" data-tab="seo">' +
                    /* pen/seo icon */
                    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>' +
                    '<span>SEO</span>' +
                '</button>' +
                '<button class="rbx-tab" data-tab="advanced">' +
                    /* sliders icon */
                    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>' +
                    '<span>Advanced</span>' +
                '</button>' +
            '</div>' +

            /* ── SEO tab ── */
            '<div class="rbx-tab-content is-active" data-content="seo">' +

                /* SERP preview */
                '<div class="rbx-serp">' +
                    '<div class="rbx-serp-body">' +
                        '<div class="rbx-serp-url">' + urlCrumb + '</div>' +
                        '<div class="rbx-serp-title" id="rbx-serp-title"></div>' +
                        '<div class="rbx-serp-desc" id="rbx-serp-desc"></div>' +
                    '</div>' +
                    ( d.featured_image ? '<img class="rbx-serp-thumb" src="' + d.featured_image + '" alt="">' : '<div class="rbx-serp-thumb rbx-serp-thumb--empty"></div>' ) +
                '</div>' +

                /* Fields */
                '<div class="rbx-fields">' +
                    '<div class="rbx-field-group">' +
                        '<div class="rbx-label-row">' +
                            '<label class="rbx-label" for="rbx-el-title">SEO Title</label>' +
                            ( d.has_ai ? '<button type="button" class="rbx-ai-btn" data-ai-type="title">&#10024; Generate</button>' : '' ) +
                        '</div>' +
                        '<input id="rbx-el-title" type="text" class="rbx-el-input" data-key="seo_title" data-min="30" data-max="60" placeholder="Defaults to post title">' +
                        '<div class="rbx-char-bar"><div class="rbx-char-fill" id="rbx-bar-title"></div></div>' +
                        '<div class="rbx-char-count" data-for="rbx-el-title"></div>' +
                    '</div>' +

                    '<div class="rbx-field-group">' +
                        '<div class="rbx-label-row">' +
                            '<label class="rbx-label" for="rbx-el-desc">Meta Description</label>' +
                            ( d.has_ai ? '<button type="button" class="rbx-ai-btn" data-ai-type="desc">&#10024; Generate</button>' : '' ) +
                        '</div>' +
                        '<textarea id="rbx-el-desc" class="rbx-el-input" data-key="seo_desc" data-min="120" data-max="160" rows="4" placeholder="Defaults to post excerpt"></textarea>' +
                        '<div class="rbx-char-bar"><div class="rbx-char-fill" id="rbx-bar-desc"></div></div>' +
                        '<div class="rbx-char-count" data-for="rbx-el-desc"></div>' +
                    '</div>' +

                    '<div class="rbx-field-group">' +
                        '<label class="rbx-label" for="rbx-el-kw">Focus Keyword</label>' +
                        '<input id="rbx-el-kw" type="text" class="rbx-el-input" data-key="focus_keyword" placeholder="Primary keyword">' +
                    '</div>' +
                '</div>' +

            '</div>' +

            /* ── Advanced tab ── */
            '<div class="rbx-tab-content" data-content="advanced">' +
                '<div class="rbx-fields">' +

                    '<div class="rbx-field-group">' +
                        '<label class="rbx-label" for="rbx-el-canonical">Canonical URL</label>' +
                        '<input id="rbx-el-canonical" type="url" class="rbx-el-input" data-key="canonical" placeholder="' + window.location.origin + '/page/">' +
                    '</div>' +

                    '<div class="rbx-section-hd">Robots</div>' +
                    '<div class="rbx-checks">' +
                        '<label class="rbx-check-row"><input type="checkbox" class="rbx-el-check" data-key="noindex"><span><strong>noindex</strong> - Hide from search engines</span></label>' +
                        '<label class="rbx-check-row"><input type="checkbox" class="rbx-el-check" data-key="nofollow"><span><strong>nofollow</strong> - Do not follow links</span></label>' +
                        '<label class="rbx-check-row"><input type="checkbox" class="rbx-el-check" data-key="noarchive"><span><strong>noarchive</strong> - No cached version</span></label>' +
                        '<label class="rbx-check-row"><input type="checkbox" class="rbx-el-check" data-key="nosnippet"><span><strong>nosnippet</strong> - No description snippet</span></label>' +
                    '</div>' +

                    '<div class="rbx-section-hd">Content</div>' +
                    '<div class="rbx-checks">' +
                        '<label class="rbx-check-row"><input type="checkbox" class="rbx-el-check" data-key="cornerstone"><span><strong>Cornerstone Content</strong> - Mark as pillar content</span></label>' +
                    '</div>' +

                '</div>' +
            '</div>' +

            '</div>'
        );
    }

    /* ── SERP preview updater ──────────────────────────────────── */
    function updateSerp() {
        var title = fields.seo_title || d.post_title || '';
        var desc  = fields.seo_desc  || d.post_excerpt || '';
        var $t = $('#rbx-serp-title');
        var $d = $('#rbx-serp-desc');
        if (!$t.length) return;
        $t.text(title.length > 65 ? title.substring(0, 62) + '...' : title);
        $d.text(desc.length > 165 ? desc.substring(0, 162) + '...' : desc);
    }

    /* ── Char counter + progress bar ──────────────────────────── */
    function updateCharCount($field) {
        var id  = $field.attr('id');
        var max = parseInt($field.data('max'), 10);
        if (!max) return;
        var min  = parseInt($field.data('min'), 10) || 0;
        var len  = ($field.val() || '').length;
        var pct  = Math.min(100, Math.round(len / max * 100));
        var $cnt = $('.rbx-char-count[data-for="' + id + '"]');
        var barId = id === 'rbx-el-title' ? 'rbx-bar-title' : 'rbx-bar-desc';
        var $bar = $('#' + barId);
        var state = len === 0 ? '' : len < min ? 'warn' : len <= max ? 'ok' : 'over';
        if ($cnt.length) {
            $cnt.text(len + ' / ' + max)
                .removeClass('rbx-char--ok rbx-char--warn rbx-char--over')
                .addClass(state ? 'rbx-char--' + state : '');
        }
        if ($bar.length) {
            $bar.css('width', pct + '%')
                .removeClass('bar--ok bar--warn bar--over')
                .addClass(state ? 'bar--' + state : '');
        }
    }

    /* ── AI generation ────────────────────────────────────────── */
    function generateAiMeta(type, $btn) {
        var origText = $btn.text();
        $btn.text('Generating…').prop('disabled', true);
        $.post(d.ajaxUrl, {
            action:       'rankbix_seo_ai_meta',
            nonce:        d.ai_nonce,
            provider:     d.ai_provider,
            model:        d.ai_model,
            type:         type,
            keyword:      fields.focus_keyword,
            post_title:   d.post_title,
            post_content: d.post_content,
            site_name:    d.site_name,
            tone:         'professional'
        }).done(function(resp) {
            if (resp && resp.success && resp.data) {
                var result = resp.data;
                if (type === 'title' && result.title) {
                    fields.seo_title = result.title;
                    $('#rbx-el-title').val(result.title).trigger('input');
                } else if (type === 'desc' && result.description) {
                    fields.seo_desc = result.description;
                    $('#rbx-el-desc').val(result.description).trigger('input');
                }
                isDirty = true;
                markModified();
                $btn.text('Done!');
                setTimeout(function() { $btn.text(origText).prop('disabled', false); }, 1800);
            } else {
                var errMsg = (resp && resp.data) ? String(resp.data).substring(0, 40) : 'Error';
                $btn.text(errMsg);
                setTimeout(function() { $btn.text(origText).prop('disabled', false); }, 3000);
            }
        }).fail(function() {
            $btn.text('Error - retry');
            setTimeout(function() { $btn.text(origText).prop('disabled', false); }, 2500);
        });
    }

    function markModified() {
        try { window.top.$e.internal('document/save/set-is-modified', {status: true}); } catch(e){}
    }

    function saveFields(onDone) {
        if (!isDirty) { if (onDone) onDone(); return; }
        $.post(d.ajaxUrl, {
            action:        'rankbix_elementor_save_seo',
            nonce:         d.nonce,
            post_id:       d.postId,
            seo_title:     fields.seo_title,
            seo_desc:      fields.seo_desc,
            focus_keyword: fields.focus_keyword,
            noindex:       fields.noindex,
            nofollow:      fields.nofollow,
            noarchive:     fields.noarchive,
            nosnippet:     fields.nosnippet,
            cornerstone:   fields.cornerstone,
            canonical:     fields.canonical
        }).always(function(resp) {
            if (resp && resp.success) isDirty = false;
            if (onDone) onDone();
        });
    }

    /* ── Marionette view ────────────────────────────────────────── */
    var RankbixSeoView = Marionette.ItemView.extend({
        template:  false,
        id:        'elementor-panel-rankbix-seo',
        className: 'rankbix-seo-el-panel',

        onShow: function() {
            $('#elementor-panel-elements-search-area').hide();
            this.$el.html(buildHTML());

            /* populate text inputs */
            this.$('.rbx-el-input').each(function() {
                var $f = $(this);
                $f.val(fields[$f.data('key')] || '');
                updateCharCount($f);
            });

            /* populate checkboxes */
            this.$('.rbx-el-check').each(function() {
                var $f = $(this);
                $f.prop('checked', fields[$f.data('key')] === '1');
            });

            updateSerp();

            /* sub-tab switching */
            this.$('.rbx-tab').on('click', function() {
                var tab = $(this).data('tab');
                $('.rbx-tab').removeClass('is-active');
                $(this).addClass('is-active');
                $('.rbx-tab-content').removeClass('is-active');
                $('.rbx-tab-content[data-content="' + tab + '"]').addClass('is-active');
            });

            this.delegateEvents();
        },

        onDestroy: function() {
            $('#elementor-panel-elements-search-area').show();
        },

        events: {
            'input  .rbx-el-input': 'onInput',
            'change .rbx-el-check': 'onCheck',
            'click  .rbx-ai-btn':   'onAiGenerate'
        },

        onInput: function(e) {
            var $f  = $(e.target);
            var key = $f.data('key');
            fields[key] = $f.val();
            isDirty = true;
            updateCharCount($f);
            updateSerp();
            markModified();
        },

        onCheck: function(e) {
            var $f = $(e.target);
            fields[$f.data('key')] = $f.is(':checked') ? '1' : '';
            isDirty = true;
            markModified();
        },

        onAiGenerate: function(e) {
            var $btn = $(e.currentTarget);
            generateAiMeta($btn.data('ai-type'), $btn);
        }
    });

    /* ── Panel wiring ───────────────────────────────────────────── */
    function addRegionView(regionViews) {
        regionViews['rankbix-seo'] = {
            region:  regionViews.global.region,
            view:    RankbixSeoView,
            options: {}
        };
        return regionViews;
    }

    var initFired = false;
    function onElementorInit() {
        if (initFired) return;
        initFired = true;

        elementor.hooks.addFilter('panel/elements/regionViews', addRegionView);

        elementor.once('preview:loaded', function() {
            try {
                $e.components.get('panel/elements').addTab('rankbix-seo', {title: 'SEO'});
            } catch(e) {}

            if (elementor.saver) {
                elementor.saver.on('before:save', function() {
                    saveFields();
                });
            }
        });
    }

    window.addEventListener('elementor:init', onElementorInit);
    $(window).on('elementor:init', onElementorInit);

})(jQuery);
