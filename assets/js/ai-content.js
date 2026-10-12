/* Rank Bix SEO - AI Content defaults: save, prompt tokens, preview */
(function () {
    var cfg = window.rankbixAiContent;
    var form = document.getElementById('rbs-aic-form');
    if (!cfg || !form) return;

    var tpl = document.getElementById('rbs-aic-template');

    function collect() {
        var body = new URLSearchParams();
        body.append('nonce', cfg.nonce);
        form.querySelectorAll('[name^="aic["]').forEach(function (el) {
            if (el.type === 'radio') { if (el.checked) body.append(el.name, el.value); }
            else if (el.type === 'checkbox') body.append(el.name, el.checked ? '1' : '0');
            else if (!(el.readOnly && el === tpl)) body.append(el.name, el.value);
        });
        return body;
    }

    function send(action) {
        var body = collect();
        body.append('action', action);
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
    }

    /* Unsaved changes: show it in the save bar and warn before leaving the page. */
    var dirtyNote = document.getElementById('rbs-aic-dirty'), dirty = false;
    function setDirty(on) {
        dirty = on;
        if (dirtyNote) dirtyNote.hidden = !on;
        form.classList.toggle('is-dirty', on);
    }
    form.addEventListener('input', function () { setDirty(true); });
    form.addEventListener('change', function () { setDirty(true); });
    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    /* Section sub-menu, built from the cards so Pro sections appear automatically. */
    var nav = document.getElementById('rbs-aic-nav');
    var sections = Array.prototype.slice.call(form.querySelectorAll('.rankbix-seo-card[data-nav][id]'));
    if (nav && sections.length > 2) {
        var links = {};
        sections.forEach(function (sec) {
            var a = document.createElement('a');
            a.href = '#' + sec.id;
            a.textContent = sec.getAttribute('data-nav');
            a.addEventListener('click', function (e) {
                e.preventDefault();
                sec.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
                if (history.replaceState) history.replaceState(null, '', '#' + sec.id);
            });
            nav.appendChild(a);
            links[sec.id] = a;
        });
        nav.hidden = false;
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (!en.isIntersecting) return;
                    Object.keys(links).forEach(function (id) { links[id].classList.toggle('is-active', id === en.target.id); links[id].removeAttribute('aria-current'); });
                    links[en.target.id].setAttribute('aria-current', 'true');
                });
            }, { rootMargin: '-35% 0px -60% 0px' });
            sections.forEach(function (sec) { io.observe(sec); });
        }
    }

    var saveBtn = document.getElementById('rbs-aic-save');
    var msg = document.getElementById('rbs-aic-msg');
    saveBtn.addEventListener('click', function () {
        saveBtn.disabled = true;
        msg.className = 'rbs-ai-save-msg';
        msg.textContent = cfg.i18n.saving;
        send('rankbix_seo_ai_content_save').then(function (res) {
            if (!res || !res.success) throw new Error();
            msg.classList.add('is-ok');
            setDirty(false);
            msg.textContent = cfg.i18n.saved;
            setTimeout(function () { msg.textContent = ''; }, 2500);
        }).catch(function () {
            msg.classList.add('is-err');
            msg.textContent = cfg.i18n.failed;
        }).then(function () { saveBtn.disabled = false; });
    });

    form.addEventListener('click', function (e) {
        var chip = e.target.closest('.rbs-aic-token');
        if (!chip || !tpl || tpl.readOnly) return;
        var token = chip.getAttribute('data-token');
        var start = tpl.selectionStart, end = tpl.selectionEnd;
        tpl.value = tpl.value.slice(0, start) + token + tpl.value.slice(end);
        tpl.focus();
        tpl.selectionStart = tpl.selectionEnd = start + token.length;
    });

    var reset = document.getElementById('rbs-aic-reset');
    if (reset) {
        reset.addEventListener('click', function () {
            if (window.confirm(cfg.i18n.reset)) tpl.value = cfg.template;
        });
    }

    var previewBtn = document.getElementById('rbs-aic-preview');
    var out = document.getElementById('rbs-aic-preview-out');
    previewBtn.addEventListener('click', function () {
        previewBtn.disabled = true;
        send('rankbix_seo_ai_content_preview').then(function (res) {
            out.hidden = false;
            out.textContent = res && res.success ? res.data : cfg.i18n.failed;
        }).catch(function () {
            out.hidden = false;
            out.textContent = cfg.i18n.failed;
        }).then(function () { previewBtn.disabled = false; });
    });
})();
