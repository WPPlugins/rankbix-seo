/* Rank Bix SEO - dashboard quick tour and "Show me" guides */
(function () {
    var cfg = window.rankbixSeoTour;
    if (!cfg || !cfg.i18n) return;

    var GAP = 14;
    var PAD = 6;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var steps = [];
    var idx = 0;
    var mode = 'tour';
    var els = null;
    var lastFocus = null;
    var saved = false;
    var raf = 0;

    function visible(node) {
        if (!node) return false;
        var r = node.getBoundingClientRect();
        return r.width > 0 && r.height > 0;
    }

    function find(s) {
        var list = s.targets || [s.target];
        for (var i = 0; i < list.length; i++) {
            var node = null;
            try { node = document.querySelector(list[i]); } catch (e) { node = null; }
            if (node && s.closest) node = node.closest(s.closest) || node;
            if (visible(node)) return node;
        }
        return null;
    }

    function collect(defs) {
        var intro = [];
        var anchored = [];
        defs.forEach(function (s) {
            if (!s.target && !s.targets) { intro.push({ s: s, el: null }); return; }
            var node = find(s);
            if (node) anchored.push({ s: s, el: node });
        });
        if (mode === 'tour') {
            anchored.sort(function (a, b) {
                return a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
            });
        }
        return intro.concat(anchored);
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text) n.textContent = text;
        return n;
    }

    function build() {
        var overlay = el('div', 'rbs-tour-overlay');
        var spot = el('div', 'rbs-tour-spot');
        var pop = el('div', 'rbs-tour-pop');
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-modal', 'true');
        pop.setAttribute('aria-labelledby', 'rbs-tour-title');
        pop.setAttribute('aria-describedby', 'rbs-tour-text');

        var arrow = el('span', 'rbs-tour-arrow');
        var close = el('button', 'rbs-tour-close');
        close.type = 'button';
        close.setAttribute('aria-label', cfg.i18n.close);
        close.innerHTML = '<svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M3 3l8 8M11 3l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

        var eyebrow = el('span', 'rbs-tour-eyebrow');
        var title = el('h3', 'rbs-tour-title');
        title.id = 'rbs-tour-title';
        var text = el('p', 'rbs-tour-text');
        text.id = 'rbs-tour-text';

        var foot = el('div', 'rbs-tour-foot');
        var count = el('span', 'rbs-tour-count');
        var skip = el('button', 'rbs-tour-skip', cfg.i18n.skip);
        skip.type = 'button';
        var nav = el('div', 'rbs-tour-nav');
        var back = el('button', 'rankbix-seo-btn rbs-tour-back', cfg.i18n.back);
        back.type = 'button';
        var next = el('button', 'rankbix-seo-btn rankbix-seo-primary rbs-tour-next', cfg.i18n.next);
        next.type = 'button';
        nav.appendChild(back);
        nav.appendChild(next);
        foot.appendChild(count);
        foot.appendChild(skip);
        foot.appendChild(nav);

        pop.appendChild(arrow);
        pop.appendChild(close);
        pop.appendChild(eyebrow);
        pop.appendChild(title);
        pop.appendChild(text);
        pop.appendChild(foot);

        document.body.appendChild(overlay);
        document.body.appendChild(spot);
        document.body.appendChild(pop);

        close.addEventListener('click', end);
        skip.addEventListener('click', end);
        back.addEventListener('click', function () { go(idx - 1); });
        next.addEventListener('click', function () {
            if (idx >= steps.length - 1) end(); else go(idx + 1);
        });

        return { overlay: overlay, spot: spot, pop: pop, arrow: arrow, eyebrow: eyebrow, title: title, text: text, count: count, skip: skip, back: back, next: next };
    }

    function place() {
        raf = 0;
        if (!els) return;
        var step = steps[idx];
        var vw = document.documentElement.clientWidth;
        var vh = window.innerHeight;
        var pop = els.pop;
        var pw = pop.offsetWidth;
        var ph = pop.offsetHeight;

        if (!step.el) {
            els.spot.classList.add('is-hidden');
            els.overlay.classList.add('is-dim');
            pop.className = 'rbs-tour-pop is-center';
            pop.style.left = Math.max(16, (vw - pw) / 2) + 'px';
            pop.style.top = Math.max(16, (vh - ph) / 2) + 'px';
            return;
        }

        els.overlay.classList.remove('is-dim');
        els.spot.classList.remove('is-hidden');
        var r = step.el.getBoundingClientRect();
        var sx = r.left - PAD, sy = r.top - PAD, sw = r.width + PAD * 2, sh = r.height + PAD * 2;
        els.spot.style.transform = 'translate(' + sx + 'px,' + sy + 'px)';
        els.spot.style.width = sw + 'px';
        els.spot.style.height = sh + 'px';

        var fits = {
            right:  sx + sw + GAP + pw <= vw - 8,
            bottom: sy + sh + GAP + ph <= vh - 8,
            top:    sy - GAP - ph >= 8,
            left:   sx - GAP - pw >= 8
        };
        var side = ['right', 'bottom', 'top', 'left'].filter(function (k) { return fits[k]; })[0] || 'bottom';

        var left, top;
        if (side === 'right' || side === 'left') {
            left = side === 'right' ? sx + sw + GAP : sx - GAP - pw;
            top = sy + sh / 2 - ph / 2;
        } else {
            top = side === 'bottom' ? sy + sh + GAP : sy - GAP - ph;
            left = sx + sw / 2 - pw / 2;
        }
        left = Math.min(Math.max(8, left), vw - pw - 8);
        top = Math.min(Math.max(8, top), vh - ph - 8);

        pop.className = 'rbs-tour-pop is-' + side;
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';

        var a = side === 'right' || side === 'left'
            ? Math.min(Math.max(16, sy + sh / 2 - top), ph - 16)
            : Math.min(Math.max(16, sx + sw / 2 - left), pw - 16);
        els.arrow.style.setProperty('--rbs-tour-arrow', a + 'px');
    }

    function schedule() {
        if (!raf) raf = window.requestAnimationFrame(place);
    }

    function go(i) {
        if (i < 0 || i >= steps.length) return;
        idx = i;
        var step = steps[idx];
        var last = idx === steps.length - 1;
        els.eyebrow.textContent = mode === 'guide' ? cfg.guide.label : '';
        els.eyebrow.hidden = mode !== 'guide';
        els.title.textContent = step.s.title;
        els.text.textContent = step.s.text;
        els.count.textContent = steps.length > 1 ? cfg.i18n.of.replace('%1$d', idx + 1).replace('%2$d', steps.length) : '';
        els.back.hidden = idx === 0;
        els.skip.hidden = last || mode === 'guide';
        els.next.textContent = last ? (mode === 'guide' ? cfg.i18n.gotit : cfg.i18n.finish) : (idx === 0 && mode === 'tour' ? cfg.i18n.start : cfg.i18n.next);

        if (step.el) {
            var r = step.el.getBoundingClientRect();
            if (r.top < 60 || r.bottom > window.innerHeight - 40) {
                step.el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
            }
        }
        place();
        els.next.focus();
    }

    function trapKeys(e) {
        if (!els) return;
        if (e.key === 'Escape') { e.preventDefault(); end(); return; }
        // Guides let people type into the highlighted field, so only keys pressed inside the popover navigate.
        if (mode === 'guide' && !els.pop.contains(document.activeElement)) return;
        if (mode === 'guide' && e.key === 'Tab') return;
        if (e.key === 'ArrowRight' && idx < steps.length - 1) { e.preventDefault(); go(idx + 1); return; }
        if (e.key === 'ArrowLeft' && idx > 0) { e.preventDefault(); go(idx - 1); return; }
        if (e.key !== 'Tab') return;
        var f = Array.prototype.filter.call(els.pop.querySelectorAll('button'), function (b) { return !b.hidden; });
        if (!f.length) return;
        var first = f[0], lastBtn = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); lastBtn.focus(); }
        else if (!e.shiftKey && document.activeElement === lastBtn) { e.preventDefault(); first.focus(); }
        else if (!els.pop.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
    }

    function start(which) {
        if (els) return;
        mode = which;
        var defs = mode === 'guide' ? cfg.guide.steps : cfg.steps;
        if (!defs || !defs.length) return;
        if (mode === 'guide' && cfg.guide.tab && window.rmsTab) {
            var btn = document.querySelector('.rankbix-seo-tab[data-tab="' + cfg.guide.tab + '"]');
            if (btn) window.rmsTab(cfg.guide.tab, btn);
        }
        steps = collect(defs);
        if (mode === 'guide') clearGuideParam();
        if (!steps.length) return;
        lastFocus = document.activeElement;
        els = build();
        if (mode === 'guide') {
            els.overlay.classList.add('is-passthrough');
            els.pop.setAttribute('aria-modal', 'false');
        }
        document.documentElement.classList.add('rbs-tour-open');
        document.addEventListener('keydown', trapKeys, true);
        window.addEventListener('resize', schedule);
        window.addEventListener('scroll', schedule, true);
        go(0);
    }

    function end() {
        if (!els) return;
        var endedStep = steps[idx];
        document.removeEventListener('keydown', trapKeys, true);
        window.removeEventListener('resize', schedule);
        window.removeEventListener('scroll', schedule, true);
        if (raf) window.cancelAnimationFrame(raf);
        raf = 0;
        [els.overlay, els.spot, els.pop].forEach(function (n) { n.remove(); });
        els = null;
        document.documentElement.classList.remove('rbs-tour-open');

        if (mode === 'guide') {
            var focusEl = endedStep && endedStep.el && endedStep.el.querySelector('input:not([type=hidden]),textarea,button,a');
            if (focusEl) focusEl.focus({ preventScroll: true });
            else if (lastFocus && lastFocus.focus) lastFocus.focus();
            return;
        }
        if (lastFocus && lastFocus.focus) lastFocus.focus();
        markDone();
    }

    function clearGuideParam() {
        if (!window.history || !history.replaceState) return;
        var url = new URL(window.location.href);
        if (!url.searchParams.has('rbs_guide')) return;
        url.searchParams.delete('rbs_guide');
        history.replaceState(history.state, '', url.pathname + url.search + url.hash);
    }

    function markDone() {
        if (saved || cfg.done) return;
        saved = true;
        var fd = new FormData();
        fd.append('action', 'rankbix_seo_tour_done');
        fd.append('nonce', cfg.nonce);
        fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).catch(function () {});
    }

    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-rbs-tour-start]');
        if (!t) return;
        e.preventDefault();
        start('tour');
    });

    function boot() {
        if (cfg.guide) start('guide');
        else if (cfg.steps && !cfg.done) start('tour');
    }
    if (document.readyState === 'complete') setTimeout(boot, 400);
    else window.addEventListener('load', function () { setTimeout(boot, 400); });
})();
