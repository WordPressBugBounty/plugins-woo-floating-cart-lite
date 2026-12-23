/**
 * XT notification stack: opens in place, dismisses over Ajax, keeps the count (XTFW\Notices\Stack).
 */
(function () {

    var cfg = window.xtfwNoticeStack;
    var root = document.querySelector('.xtfw-stk');

    if (!cfg || !root) {
        return;
    }

    var deck = root.querySelector('.xtfw-stk-deck');
    var list = root.querySelector('.xtfw-stk-list');
    var title = root.querySelector('.xtfw-stk-title');
    var status = root.querySelector('.xtfw-stk-status');
    var EASE = 'cubic-bezier(0.16, 1, 0.3, 1)';
    var motion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : {matches: true};

    function cards() {
        return Array.prototype.slice.call(list.querySelectorAll('.xtfw-stk-card:not(.is-leaving)'));
    }

    function moves() {
        return !motion.matches && !!root.animate;
    }

    function speak(text) {
        status.textContent = '';
        if (window.wp && wp.a11y && wp.a11y.speak) {
            wp.a11y.speak(text);
        }
    }

    /* ---- Ajax ---- */

    function post(url, data) {
        var body = new FormData();
        Object.keys(data).forEach(function (key) {
            [].concat(data[key]).forEach(function (value) {
                body.append(Array.isArray(data[key]) ? key + '[]' : key, value);
            });
        });
        // keepalive: a dismissal survives following a link right after it.
        return fetch(url, {method: 'POST', credentials: 'same-origin', keepalive: true, body: body}).then(function (res) {
            return res.json().then(function (json) {
                if (!res.ok || !json || !json.success) {
                    throw json;
                }
                return json;
            });
        });
    }

    // Results of what was just done have nothing to remember.
    function send(keys, later) {
        keys = keys.filter(function (key) {
            return key.indexOf('once|') !== 0;
        });
        return keys.length ? post(cfg.url, {action: cfg.action, _nonce: cfg.nonce, keys: keys, later: later ? 1 : ''}) : Promise.resolve();
    }

    /* ---- What is shown ---- */

    // The pile shows the first card, up to three icons and the count.
    function refresh() {

        var all = cards();
        var n = all.length;

        root.querySelectorAll('.xtfw-stk-count').forEach(function (el) {
            el.textContent = cfg.counts[n] || String(n);
        });
        root.classList.toggle('is-pair', n === 2);

        if (n === 1 && !root.classList.contains('is-open')) {
            root.classList.add('is-single');
        }
        if (!n) {
            return;
        }

        var line = deck.querySelector('.xtfw-stk-line');
        var from = all[0].querySelector('.xtfw-stk-line').cloneNode(true);
        from.querySelectorAll('.screen-reader-text').forEach(function (el) {
            el.remove();
        });
        from.querySelectorAll('a').forEach(function (el) {
            el.replaceWith(el.textContent);
        });
        line.innerHTML = from.innerHTML;
        deck.querySelector('.xtfw-stk-face').setAttribute('data-tone', all[0].classList.contains('is-problem') ? 'problem' : all[0].getAttribute('data-tone'));

        var seen = [];
        all.forEach(function (card) {
            var src = card.querySelector('.xtfw-stk-icon img').getAttribute('src');
            if (seen.indexOf(src) < 0 && seen.length < 3) {
                seen.push(src);
            }
        });
        var icons = deck.querySelector('.xtfw-stk-icons');
        icons.textContent = '';
        seen.forEach(function (src) {
            var img = document.createElement('img');
            img.alt = '';
            img.src = src;
            icons.appendChild(img);
        });
    }

    // "More" is there when the line is cut, or when the card has more to say.
    function measure() {
        cards().forEach(function (card) {
            var more = card.querySelector('.xtfw-stk-more');
            var line = card.querySelector('.xtfw-stk-line');
            if (more.hasAttribute('data-more') || card.classList.contains('is-full')) {
                return;
            }
            more.hidden = line.scrollWidth <= line.clientWidth + 1 && line.scrollHeight <= line.clientHeight + 1;
        });
    }

    /* ---- Open and close ---- */

    function isOpen() {
        return root.classList.contains('is-open');
    }

    // The cards fan out from the pile, and go back into it.
    function fan(out) {

        var top = list.getBoundingClientRect().top;
        var limit = list.clientHeight;
        var runs = cards().filter(function (card) {
            return card.getBoundingClientRect().top - top < limit;
        }).map(function (card, i) {
            var pile = {
                transform: 'translateY(' + (Math.min(i, 2) * 7 - (card.getBoundingClientRect().top - top)) + 'px) scale(' + (1 - Math.min(i, 3) * 0.025) + ')',
                opacity: i < 3 ? 1 : 0
            };
            var place = {transform: 'none', opacity: 1};
            card.style.zIndex = String(50 - i);
            card.style.position = 'relative';
            return card.animate(out ? [pile, place] : [place, pile], {
                duration: out ? 260 + i * 18 : 170,
                easing: out ? EASE : 'cubic-bezier(0.65, 0, 0.35, 1)',
                fill: 'both'
            });
        });

        return Promise.all(runs.map(function (run) {
            return run.finished.catch(function () {});
        })).then(function () {
            runs.forEach(function (run) {
                run.cancel();
            });
            cards().forEach(function (card) {
                card.style.zIndex = '';
                card.style.position = '';
            });
        });
    }

    function grow(from, to, duration) {
        root.style.overflow = 'clip';
        root.style.overflowClipMargin = '24px';
        var run = root.animate([{height: from + 'px'}, {height: to + 'px'}], {duration: duration, easing: EASE});
        return run.finished.catch(function () {}).then(function () {
            root.style.overflow = '';
            root.style.overflowClipMargin = '';
        });
    }

    function open() {

        if (isOpen()) {
            return;
        }

        var before = root.offsetHeight;
        root.classList.add('is-open');
        deck.setAttribute('aria-expanded', 'true');
        list.scrollTop = 0;
        measure();
        title.focus({preventScroll: true});

        if (moves()) {
            root.classList.add('is-moving');
            Promise.all([fan(true), grow(before, root.offsetHeight, 260)]).then(function () {
                root.classList.remove('is-moving');
            });
        }
    }

    function close() {

        if (!isOpen() || root.classList.contains('is-moving')) {
            return;
        }

        var shut = function () {
            root.classList.remove('is-open', 'is-moving');
            deck.setAttribute('aria-expanded', 'false');
            refresh();
            if (!root.classList.contains('is-single')) {
                deck.focus({preventScroll: true});
            }
        };

        if (!moves()) {
            shut();
            return;
        }

        var before = root.offsetHeight;
        list.scrollTop = 0;
        root.classList.add('is-moving');
        fan(false).then(function () {
            shut();
            grow(before, root.offsetHeight, 160);
        });
    }

    /* ---- Dismiss ---- */

    function finish() {
        var next = root.nextElementSibling;
        root.remove();
        // Keyboard users land on the page, not on <body>.
        var heading = document.querySelector('.wrap h1, #wpbody-content h1') || next || document.getElementById('wpbody-content');
        if (heading) {
            heading.setAttribute('tabindex', '-1');
            heading.focus({preventScroll: true});
            heading.style.outline = 'none';
        }
    }

    function leave(card) {
        card.classList.add('is-leaving');
        if (!moves()) {
            card.hidden = true;
            return Promise.resolve();
        }
        var style = getComputedStyle(card);
        card.style.overflow = 'hidden';
        return card.animate([
            {height: card.offsetHeight + 'px', paddingTop: style.paddingTop, paddingBottom: style.paddingBottom, marginBottom: '0px', opacity: 1, transform: 'none'},
            {height: card.offsetHeight + 'px', paddingTop: style.paddingTop, paddingBottom: style.paddingBottom, marginBottom: '0px', opacity: 0, transform: 'translateX(' + (document.dir === 'rtl' ? -24 : 24) + 'px)', offset: 0.45},
            {height: '0px', paddingTop: '0px', paddingBottom: '0px', marginBottom: '-8px', opacity: 0, transform: 'translateX(' + (document.dir === 'rtl' ? -24 : 24) + 'px)'}
        ], {duration: 260, easing: EASE, fill: 'forwards'}).finished.catch(function () {});
    }

    function restore(gone, message) {
        gone.forEach(function (card) {
            card.classList.remove('is-leaving');
            card.hidden = false;
            card.style.overflow = '';
            if (card.getAnimations) {
                card.getAnimations().forEach(function (run) {
                    run.cancel();
                });
            }
        });
        if (!root.isConnected) {
            return;
        }
        refresh();
        fail(gone[0], message);
    }

    function fail(card, message) {
        var p = card.querySelector('.xtfw-stk-fail') || card.appendChild(document.createElement('p'));
        p.className = 'xtfw-stk-fail';
        p.setAttribute('role', 'alert');
        p.textContent = message || cfg.error;
    }

    /**
     * Take cards away now, tell the server, and put them back if it says no.
     *
     * @param {Element[]} gone    Cards.
     * @param {Promise}   request What the server is told.
     * @param {string}    said    Read out and, when nothing is left, shown for a moment.
     */
    function dismiss(gone, request, said) {

        var all = cards();
        var after = all.slice(all.indexOf(gone[gone.length - 1]) + 1)[0] || all.filter(function (card) {
            return gone.indexOf(card) < 0;
        }).pop();
        var held = gone.some(function (card) {
            return card.contains(document.activeElement);
        }) || document.activeElement === document.body || gone.length > 1;

        var motionDone = Promise.all(gone.map(leave));

        refresh();

        if (after && held) {
            (after.querySelector('.xtfw-stk-x') || after).focus({preventScroll: false});
        }
        speak(after ? title.textContent : cfg.cleared + (said ? ' ' + said : ''));

        Promise.all([request.then(function () {
            return true;
        }, function (error) {
            restore(gone, error && error.data && error.data.message);
            return false;
        }), motionDone]).then(function (done) {
            if (!done[0]) {
                return;
            }
            gone.forEach(function (card) {
                card.remove();
            });
            if (cards().length) {
                return;
            }
            // Nothing left: say so only when something will be back.
            root.classList.remove('is-open', 'is-single');
            deck.hidden = true;
            if (said) {
                status.textContent = cfg.cleared + ' ' + said;
                setTimeout(finish, 5000);
            } else {
                finish();
            }
        });
    }

    function hasProblem(gone) {
        return gone.some(function (card) {
            return card.classList.contains('is-problem');
        }) ? cfg.later : '';
    }

    function dismissKeys(gone, later) {
        dismiss(gone, send(gone.map(function (card) {
            return card.getAttribute('data-key');
        }), later), hasProblem(gone));
    }

    // "Deactivate" on a notice that says a plugin is included in another one: done here, then the card says so.
    function deactivate(link, card) {

        var label = link.textContent;
        link.setAttribute('aria-disabled', 'true');
        link.textContent = link.getAttribute('data-busy') || label;

        post(cfg.url, {
            action: 'xtfw_deactivate_plugin',
            plugin: link.getAttribute('data-xtfw-deactivate'),
            name: link.getAttribute('data-name') || '',
            by: link.getAttribute('data-by') || '',
            _nonce: link.getAttribute('data-nonce')
        }).then(function (json) {
            card.querySelector('.xtfw-stk-line').innerHTML = json.data.message;
            card.querySelectorAll('.xtfw-stk-go, .xtfw-stk-more, .xtfw-stk-extra, .xtfw-stk-badge, .xtfw-stk-fail').forEach(function (el) {
                el.remove();
            });
            card.classList.remove('is-problem');
            card.classList.add('is-full');
            card.setAttribute('data-key', 'once|||0');
            card.focus();
            speak(card.querySelector('.xtfw-stk-line').textContent);
            document.querySelectorAll('tr[data-plugin]').forEach(function (row) {
                if (row.getAttribute('data-plugin') === link.getAttribute('data-xtfw-deactivate')) {
                    row.classList.remove('active');
                    row.classList.add('inactive');
                }
            });
        }).catch(function (error) {
            link.removeAttribute('aria-disabled');
            link.textContent = label;
            fail(card, error && error.data && error.data.message);
        });
    }

    root.addEventListener('click', function (evt) {

        var el = evt.target.closest('button, a');
        var card = evt.target.closest('.xtfw-stk-card');

        if (!el || !root.contains(el)) {
            return;
        }

        if (el === deck) {
            open();
        } else if (el.classList.contains('xtfw-stk-close')) {
            close();
        } else if (el.classList.contains('xtfw-stk-all')) {
            dismissKeys(cards());
        } else if (el.classList.contains('xtfw-stk-x')) {
            dismissKeys([card]);
        } else if (el.classList.contains('xtfw-stk-more')) {
            var full = card.classList.toggle('is-full');
            el.setAttribute('aria-expanded', full ? 'true' : 'false');
            card.querySelector('.xtfw-stk-extra').hidden = !full || !el.hasAttribute('data-more');
            if (full) {
                card.scrollIntoView({block: 'nearest'});
            }
        } else if (el.hasAttribute('data-xtfw-dismiss')) {
            evt.preventDefault();
            dismissKeys([card]);
        } else if (el.hasAttribute('data-xtfw-deactivate')) {
            evt.preventDefault();
            deactivate(el, card);
        } else if (el.hasAttribute('data-rate-action')) {
            if (el.target !== '_blank') {
                evt.preventDefault();
            }
            dismiss([card], post(cfg.url, {
                action: card.getAttribute('data-action'),
                rate_action: el.getAttribute('data-rate-action'),
                _nonce: card.getAttribute('data-nonce')
            }));
        } else if (el.hasAttribute('data-xtfw-do')) {
            var what = el.getAttribute('data-xtfw-do');
            if (what === 'follow' && el.target !== '_blank') {
                send([card.getAttribute('data-key')]); // The page is about to change.
                return;
            }
            if (what !== 'follow') {
                evt.preventDefault();
            }
            dismissKeys([card], what === 'snooze');
        }
    });

    root.addEventListener('keydown', function (evt) {
        if (evt.key === 'Escape' && isOpen()) {
            evt.stopPropagation();
            close();
        }
    });

    if (window.ResizeObserver) {
        new ResizeObserver(measure).observe(list);
    }
    refresh();
    measure();
})();
