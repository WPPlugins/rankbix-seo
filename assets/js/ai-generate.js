/* Rank Bix SEO - AI Content: generate, queue and history */
(function () {
    var cfg = window.rankbixAiGenerate;
    if (!cfg) return;
    var t = cfg.i18n;

    function post(action, data) {
        var body = new URLSearchParams();
        body.append('action', 'rankbix_seo_ai_job_' + action);
        body.append('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) throw new Error(res && typeof res.data === 'string' ? res.data : t.error);
                return res.data;
            });
    }

    function $(id) { return document.getElementById(id); }

    // A keyword with more words than this reads like a headline (same limit as the server, KW_MAX_WORDS).
    var KW_MAX = parseInt(cfg.kwMaxWords, 10) || 5;
    function tooLong(k) {
        k = (k || '').trim();
        return k !== '' && (k.split(/\s+/).length > KW_MAX || k.length > 60);
    }
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }
    function say(node, text, kind) {
        if (!node) return;
        node.className = 'rbs-ai-save-msg' + (kind ? ' is-' + kind : '');
        node.textContent = text || '';
    }

    function renderLog(list, entries) {
        list.innerHTML = '';
        if (!entries || !entries.length) { list.appendChild(el('li', 'rbs-log-empty', t.noLog)); return; }
        entries.forEach(function (e) {
            var li = el('li', 'rbs-log is-' + e.level);
            li.appendChild(el('span', 'rbs-log-time', e.time));
            li.appendChild(el('span', 'rbs-log-msg', e.msg));
            var meta = [];
            if (e.model) meta.push(e.model);
            if (e.ms !== null && e.ms !== undefined) meta.push((e.ms / 1000).toFixed(1) + 's');
            if (meta.length) li.appendChild(el('span', 'rbs-log-meta', meta.join(' · ')));
            list.appendChild(li);
        });
    }

    /* ---------- Generate now ---------- */
    var start = $('rbs-gen-start');
    if (start) {
        var kw = $('rbs-gen-keyword'), title = $('rbs-gen-title'), msg = $('rbs-gen-msg');
        var run = $('rbs-gen-run'), stepsList = $('rbs-gen-steps'), logList = $('rbs-gen-log');
        var bar = $('rbs-gen-bar'), barWrap = $('rbs-gen-bar-wrap'), result = $('rbs-gen-result');
        var runTitle = $('rbs-gen-run-title'), runNote = $('rbs-gen-run-note'), cancelBtn = $('rbs-gen-cancel');
        var currentId = 0, stopped = false;

        function options() {
            return {
                keyword: kw.value.trim(),
                title: title.value.trim(),
                category: $('rbs-gen-category') ? $('rbs-gen-category').value : 0,
                words: $('rbs-gen-words').value,
                images: $('rbs-gen-images') && $('rbs-gen-images').checked ? 1 : 0
            };
        }

        function render(state) {
            runTitle.textContent = state.topic || kw.value.trim();
            bar.style.width = state.progress + '%';
            barWrap.setAttribute('aria-valuenow', state.progress);
            stepsList.innerHTML = '';
            state.steps.forEach(function (s) {
                var li = el('li', 'rbs-gen-step is-' + s.status);
                li.appendChild(el('span', 'rbs-gen-step-icon'));
                li.appendChild(el('span', 'rbs-gen-step-label', s.label));
                var when = s.status === 'current' ? t.working : (s.ms !== null && s.ms !== undefined && s.status !== 'todo' ? (s.ms / 1000).toFixed(1) + 's' : '');
                if (when) li.appendChild(el('span', 'rbs-gen-step-time', when));
                if (s.status === 'current') li.setAttribute('aria-current', 'step');
                stepsList.appendChild(li);
            });
            renderLog(logList, state.log);
        }

        function finish(state) {
            cancelBtn.hidden = true;
            start.disabled = false;
            result.hidden = false;
            result.innerHTML = '';
            result.className = 'rbs-gen-result is-' + state.status;
            if (state.status === 'done') {
                var byStatus = (t.byStatus || {})[state.post_status];
                runNote.textContent = byStatus ? byStatus[1] : t.savedNote;
                result.appendChild(el('strong', '', byStatus ? byStatus[0] : t.done));
                if (state.score !== null) result.appendChild(el('span', 'rbs-gen-score', t.score + ': ' + state.score + '/100'));
                if (state.skipped && state.skipped.length) result.classList.add('has-skipped');
                var actions = el('span', 'rbs-gen-result-actions');
                if (state.edit_url) {
                    var a = el('a', 'rankbix-seo-btn rankbix-seo-primary', byStatus ? t.editPost : t.edit);
                    a.href = state.edit_url;
                    actions.appendChild(a);
                }
                var again = el('button', 'rankbix-seo-btn', t.another);
                again.type = 'button';
                again.addEventListener('click', function () {
                    run.hidden = true;
                    kw.value = ''; title.value = '';
                    kw.focus();
                });
                actions.appendChild(again);
                result.appendChild(actions);
                if (state.skipped && state.skipped.length) {
                    var warn = el('div', 'rbs-gen-skipped');
                    warn.appendChild(el('strong', '', t.savedWithout + ' '));
                    var ul = el('ul');
                    state.skipped.forEach(function (sk) {
                        var li = el('li');
                        li.appendChild(el('span', 'rbs-gen-skipped-what', sk.label));
                        li.appendChild(el('span', 'rbs-gen-skipped-why', sk.reason));
                        ul.appendChild(li);
                    });
                    warn.appendChild(ul);
                    result.appendChild(warn);
                }
            } else {
                result.appendChild(el('strong', '', state.status === 'cancelled' ? t.cancelled : t.failed));
                if (state.error) result.appendChild(el('span', 'rbs-gen-err', state.error));
                var retry = el('button', 'rankbix-seo-btn', t.retry);
                retry.type = 'button';
                retry.addEventListener('click', function () {
                    retry.disabled = true;
                    post('retry', { id: state.id }).then(function () { loop(state.id); }).catch(function (e) { say(msg, e.message, 'err'); retry.disabled = false; });
                });
                result.appendChild(retry);
            }
        }

        function loop(id) {
            currentId = id;
            stopped = false;
            var fails = 0;
            run.hidden = false;
            result.hidden = true;
            runNote.textContent = t.running;
            cancelBtn.hidden = false;
            start.disabled = true;
            (function next() {
                if (stopped) return;
                post('step', { id: id }).then(function (state) {
                    fails = 0;
                    render(state);
                    if (['done', 'failed', 'cancelled'].indexOf(state.status) !== -1) return finish(state);
                    if (state.deferred) {
                        cancelBtn.hidden = true;
                        start.disabled = false;
                        var last = state.log && state.log.length ? state.log[state.log.length - 1].msg : '';
                        say(msg, last, 'err');
                        return;
                    }
                    // Back off while another runner holds the job or after a failed attempt.
                    var wait = state.busy ? 3000 : (state.attempts ? Math.max(5000 * state.attempts, (state.wait || 0) * 1000) : 300);
                    setTimeout(next, wait);
                }).catch(function () {
                    fails++;
                    if (fails >= 5) {
                        say(msg, t.offline, 'err');
                        start.disabled = false;
                        return;
                    }
                    setTimeout(next, 4000 * fails);
                });
            })();
        }

        start.addEventListener('click', function () {
            var o = options();
            if (!o.keyword) { say(msg, t.needKw, 'err'); kw.focus(); return; }
            start.disabled = true;
            say(msg, t.starting);
            post('create', o).then(function (state) {
                say(msg, '');
                render(state);
                loop(state.id);
                run.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }).catch(function (e) {
                start.disabled = false;
                say(msg, e.message, 'err');
            });
        });

        cancelBtn.addEventListener('click', function () {
            if (!currentId) return;
            stopped = true;
            post('cancel', { id: currentId }).then(function () {
                return post('log', { id: currentId });
            }).then(function (state) { render(state); finish(state); }).catch(function (e) { say(msg, e.message, 'err'); });
        });

        var suggest = $('rbs-gen-suggest'), titles = $('rbs-gen-titles');
        suggest.addEventListener('click', function () {
            if (!kw.value.trim()) { say(msg, t.needKw, 'err'); kw.focus(); return; }
            suggest.disabled = true;
            say(msg, t.suggesting);
            post('titles', { keyword: kw.value.trim() }).then(function (list) {
                say(msg, '');
                titles.innerHTML = '';
                list.forEach(function (x) {
                    var b = el('button', 'rbs-title-chip', x);
                    b.type = 'button';
                    b.setAttribute('role', 'option');
                    b.setAttribute('aria-selected', 'false');
                    b.addEventListener('click', function () {
                        title.value = x;
                        titles.querySelectorAll('.rbs-title-chip').forEach(function (c) { c.classList.remove('is-picked'); c.setAttribute('aria-selected', 'false'); });
                        b.classList.add('is-picked');
                        b.setAttribute('aria-selected', 'true');
                    });
                    titles.appendChild(b);
                });
                titles.hidden = false;
            }).catch(function (e) { say(msg, e.message, 'err'); }).then(function () { suggest.disabled = false; });
        });

        /* "This post will" summary, kept in step with the option chips */
        var sumWords = $('rbs-sum-words'), sumImages = $('rbs-sum-images'), sumReq = $('rbs-sum-requests');
        var wordsIn = $('rbs-gen-words'), imagesIn = $('rbs-gen-images');
        function updateSummary() {
            var n = Math.max(300, Math.min(5000, parseInt(wordsIn.value, 10) || 0));
            if (sumWords) sumWords.querySelector('span').textContent = t.aboutWords.replace('%s', n.toLocaleString());
            // wp_localize_script passes numbers as strings, so convert before adding.
            var imgs = imagesIn && imagesIn.checked ? (parseInt(cfg.perPost, 10) || 0) : 0;
            if (sumImages) {
                sumImages.querySelector('span').textContent = imgs ? (imgs === 1 ? t.oneImage : t.manyImages.replace('%d', imgs)) : t.noImages;
                sumImages.classList.toggle('is-off', !imgs);
            }
            if (sumReq) sumReq.textContent = t.requests.replace('%d', (parseInt(sumReq.getAttribute('data-base'), 10) || 0) + imgs);
            var chip = imagesIn ? imagesIn.closest('.rbs-opt-toggle') : null;
            if (chip) chip.classList.toggle('is-on', !!(imagesIn && imagesIn.checked));
        }
        if (wordsIn) wordsIn.addEventListener('input', updateSummary);
        if (imagesIn) imagesIn.addEventListener('change', updateSummary);
        kw.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); start.click(); } });

        /* Long keyword hint: a headline typed as the keyword fails the title, heading and density checks. */
        var kwLong = $('rbs-gen-kw-long'), shorten = $('rbs-gen-shorten'), kwChips = $('rbs-gen-kw-chips');
        function checkLong() {
            if (!kwLong) return;
            var long = tooLong(kw.value);
            kwLong.hidden = !long;
            if (!long) { kwChips.hidden = true; kwChips.innerHTML = ''; }
        }
        if (kwLong) {
            kw.addEventListener('input', checkLong);
            shorten.addEventListener('click', function () {
                var phrase = kw.value.trim();
                if (!phrase) return;
                shorten.disabled = true;
                say(msg, t.shortening);
                post('keywords', { keyword: phrase }).then(function (list) {
                    say(msg, '');
                    kwChips.innerHTML = '';
                    list.forEach(function (x) {
                        var b = el('button', 'rbs-title-chip', x);
                        b.type = 'button';
                        b.setAttribute('role', 'option');
                        b.setAttribute('aria-selected', 'false');
                        b.addEventListener('click', function () {
                            // Keep what they wrote: the long text becomes the title, unless they already chose one.
                            var moved = !title.value.trim();
                            if (moved) title.value = phrase;
                            kw.value = x;
                            checkLong();
                            say(msg, moved ? t.kwMoved : '', moved ? 'ok' : '');
                            kw.focus();
                        });
                        kwChips.appendChild(b);
                    });
                    kwChips.hidden = false;
                }).catch(function (e) { say(msg, e.message, 'err'); }).then(function () { shorten.disabled = false; });
            });
            checkLong();
        }
        updateSummary();

        var qAdd = $('rbs-q-add');
        if (qAdd) {
            qAdd.addEventListener('click', function () {
                var o = options();
                var qMsg = $('rbs-q-msg');
                qAdd.disabled = true;
                post('queue', {
                    lines: $('rbs-q-lines').value,
                    start: $('rbs-q-start').value,
                    interval: $('rbs-q-interval').value,
                    category: o.category,
                    words: o.words,
                    images: o.images
                }).then(function (text) {
                    say(qMsg, text, 'ok');
                    $('rbs-q-lines').value = '';
                    var a = el('a', '', ' ' + t.viewQueue);
                    a.href = cfg.historyUrl;
                    qMsg.appendChild(a);
                }).catch(function (e) { say(qMsg, e.message, 'err'); }).then(function () { qAdd.disabled = false; });
            });
        }
    }

    /* ---------- Queue cost preview ---------- */
    var qLines = $('rbs-q-lines'), qCost = $('rbs-q-cost');
    if (qLines && qCost) {
        var updateCost = function () {
            var lines = qLines.value.split(/\r?\n/).filter(function (l) { return l.split('|')[0].trim(); });
            var n = lines.length;
            var qLong = $('rbs-q-long');
            if (qLong) {
                var bad = [];
                qLines.value.split(/\r?\n/).forEach(function (l, i) { if (tooLong(l.split('|')[0])) bad.push(i + 1); }); // real line numbers, blank lines included
                qLong.hidden = !bad.length;
                qLong.textContent = bad.length ? t.qLong.replace('%s', bad.slice(0, 10).join(', ') + (bad.length > 10 ? '…' : '')) : '';
            }
            n = Math.min(n, 50);
            if (!n) { qCost.textContent = ''; if ($('rbs-q-dates')) $('rbs-q-dates').textContent = ''; return; }
            var imgs = ($('rbs-gen-images') && $('rbs-gen-images').checked ? (parseInt(cfg.perPost, 10) || 0) : 0) * n;
            var text = imgs ? t.costImages.replace('%1$d', n).replace(/%2\$d/g, imgs) : t.costText.replace('%d', n);
            var limit = parseInt(cfg.dailyLimit, 10) || 0;
            if (limit && n > limit) text += ' ' + t.costLimit.replace('%d', limit);
            qCost.textContent = text;
            // Preview the first few dates so the schedule is clear before adding.
            var qDates = $('rbs-q-dates'), qStart = $('rbs-q-start'), qInt = $('rbs-q-interval');
            if (qDates) {
                var st = qStart && qStart.value ? new Date(qStart.value).getTime() : Date.now();
                var step = (parseInt(qInt.value, 10) || 1440) * 60000, out = [];
                for (var i = 0; i < Math.min(n, 3); i++) out.push(new Date(st + i * step).toLocaleString([], { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }));
                qDates.textContent = t.qDates.replace('%s', out.join(', ') + (n > 3 ? ', ' + t.andMore : ''));
            }
        };
        qLines.addEventListener('input', updateCost);
        if ($('rbs-gen-images')) $('rbs-gen-images').addEventListener('change', updateCost);
        if ($('rbs-q-start')) $('rbs-q-start').addEventListener('change', updateCost);
        if ($('rbs-q-interval')) $('rbs-q-interval').addEventListener('change', updateCost);
    }

    var runQueue = $('rbs-run-queue');
    if (runQueue) {
        runQueue.addEventListener('click', function () {
            runQueue.disabled = true;
            runQueue.textContent = t.queueRunning;
            post('runqueue', {}).then(function () { window.location.reload(); })
                .catch(function (e) { runQueue.disabled = false; window.alert(e.message); });
        });
    }

    /* ---------- History ---------- */
    var table = document.querySelector('.rbs-hist-table');
    if (table) {
        table.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-act]');
            if (!btn) return;
            var row = btn.closest('tr');
            var id = row.getAttribute('data-id');
            var act = btn.getAttribute('data-act');
            var logRow = row.nextElementSibling;

            if (act === 'log') {
                var open = logRow.hidden;
                logRow.hidden = !open;
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                btn.classList.toggle('is-active', open);
                row.classList.toggle('is-open', open);
                logRow.classList.toggle('is-open', open);
                if (open) {
                    post('log', { id: id }).then(function (state) { renderLog(logRow.querySelector('.rbs-gen-log'), state.log); })
                        .catch(function (err) { logRow.querySelector('.rbs-gen-log').textContent = err.message; });
                }
                return;
            }
            if (act === 'delete' && !window.confirm(t.confirmDel)) return;
            btn.disabled = true;
            post(act, { id: id }).then(function () {
                if (act === 'delete') { logRow.remove(); row.remove(); } else { window.location.reload(); }
            }).catch(function (err) { btn.disabled = false; window.alert(err.message); });
        });
    }
})();
