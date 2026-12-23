/* RE DECOR & MORE. Small enhancements only: every page works without this file. */
(function () {
    'use strict';
    var d = document, root = d.documentElement, body = d.body;
    var $ = function (s, c) { return (c || d).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); };
    var still = matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Dark is the site's own look. Light is a choice, and it is remembered. */
    function paintTheme() {
        var light = root.dataset.theme === 'light';
        $$('[data-theme-toggle]').forEach(function (b) {
            if (b.dataset.light) { b.textContent = light ? b.dataset.dark : b.dataset.light; } else { b.setAttribute('aria-pressed', String(light)); }
        });
        $('meta[name="theme-color"]').content = light ? '#F3F3F1' : '#1E2022';
    }
    $$('[data-theme-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var light = root.dataset.theme !== 'light';
            if (light) { root.dataset.theme = 'light'; } else { delete root.dataset.theme; }
            try { localStorage.setItem('look', light ? 'light' : 'dark'); } catch (e) { /* private window */ }
            paintTheme();
        });
    });
    paintTheme();

    /* The browser may prepare a page before it is opened. What belongs to the visit itself waits for that moment. */
    function opened(then) {
        if (d.prerendering) { d.addEventListener('prerenderingchange', then, { once: true }); } else { then(); }
    }
    // The look may have been changed after this page was prepared, or before coming back to it.
    function relook() {
        var look = null;
        try { look = localStorage.getItem('look'); } catch (e) { return; /* private window */ }
        if (look === 'light') { root.dataset.theme = 'light'; } else { delete root.dataset.theme; }
        paintTheme();
    }
    if (d.prerendering) { opened(relook); }
    addEventListener('pageshow', function (e) { if (e.persisted) { relook(); } });

    /* Header, and the logo that settles into it on the home page */
    var bar = $('#bar'), brand = bar && $('.brand', bar), hero = $('#hero'), over = body.classList.contains('over-hero') && hero;
    var last = scrollY, ticking = false;
    function grow() {
        if (!over) { return; }
        var w = brand.offsetWidth; // not affected by the transform
        var target = Math.min(innerWidth * (innerWidth < 900 ? .62 : .34), innerHeight * .62, 620);
        brand.style.setProperty('--grow', Math.max(1, target / w - 1).toFixed(3));
    }
    function onScroll() {
        ticking = false;
        var y = Math.max(0, scrollY);
        if (over) {
            var end = innerHeight * .42, t = Math.min(1, y / end);
            if (still) { t = t < 1 ? 0 : 1; }
            t = t * t * (3 - 2 * t);
            brand.style.setProperty('--dock', t.toFixed(4));
            bar.classList.toggle('is-top', y < hero.offsetHeight - bar.offsetHeight);
        } else {
            // On inner pages the header steps aside while reading down and returns on the way up.
            bar.classList.toggle('is-away', y > 420 && y > last + 2 && !bar.contains(d.activeElement));
            if (y < last - 2 || y < 420) { bar.classList.remove('is-away'); }
        }
        last = y;
    }
    if (bar) {
        if (over) { bar.classList.add('is-top'); }
        grow(); onScroll();
        addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
        var resizing = false;
        addEventListener('resize', function () {
            if (resizing) { return; }
            resizing = true;
            requestAnimationFrame(function () { resizing = false; grow(); onScroll(); });
        });
        bar.addEventListener('focusin', function () { bar.classList.remove('is-away'); });
    }

    /* Full-screen menu */
    var menu = $('#menu'), opener = $('#menu-open');
    if (menu && opener) {
        var rest = $$('body > :not(#menu):not(script)');
        var closing = false;
        var setMenu = function (open) {
            if (open) {
                closing = false;
                menu.classList.remove('is-closing');
                menu.hidden = false;
                opener.setAttribute('aria-expanded', 'true');
                root.classList.add('menu-open');
                rest.forEach(function (el) { el.inert = true; });
                $('#menu-close').focus({ preventScroll: true });
                return;
            }
            if (menu.hidden || closing) { return; }
            opener.setAttribute('aria-expanded', 'false');
            rest.forEach(function (el) { el.inert = false; });
            opener.focus({ preventScroll: true });
            var finish = function () {
                closing = false;
                menu.hidden = true;
                menu.classList.remove('is-closing');
                root.classList.remove('menu-open');
            };
            if (still) { finish(); return; }
            closing = true;
            menu.classList.add('is-closing');
            setTimeout(finish, 230);
        };
        opener.addEventListener('click', function () { setMenu(true); });
        $('#menu-close').addEventListener('click', function () { setMenu(false); });
        d.addEventListener('keydown', function (e) {
            if (menu.hidden || closing) { return; }
            if (e.key === 'Escape') { setMenu(false); }
            if (e.key === 'Tab') {
                var f = $$('a[href], button', menu), first = f[0], end = f[f.length - 1];
                if (e.shiftKey && d.activeElement === first) { e.preventDefault(); end.focus(); }
                else if (!e.shiftKey && d.activeElement === end) { e.preventDefault(); first.focus(); }
            }
        });
        // Coming back with the browser's Back button must not show an open menu.
        addEventListener('pageshow', function (e) { if (e.persisted && !menu.hidden) { setMenu(false); } });
    }

    /* The arch draws itself once */
    if ('IntersectionObserver' in window && !still) {
        var seen = new IntersectionObserver(function (list) {
            list.forEach(function (i) { if (i.isIntersecting) { i.target.classList.add('is-in'); seen.unobserve(i.target); } });
        }, { threshold: .25 });
        $$('.arch-frame').forEach(function (el) { el.classList.add('reveal'); seen.observe(el); });
    }

    /* WhatsApp button gives way to the form, the message box and the last rows of the footer */
    var wa = $('#wa');
    if (wa && 'IntersectionObserver' in window) {
        var covering = new Set();
        var watch = new IntersectionObserver(function (list) {
            list.forEach(function (i) { if (i.isIntersecting) { covering.add(i.target); } else { covering.delete(i.target); } });
            wa.classList.toggle('is-hidden', covering.size > 0);
        });
        $$('.plan-message, .wa-box, #enquiry, .foot-social, .foot-end').forEach(function (el) { watch.observe(el); });
    }

    /* Photo viewer */
    var box = $('#lightbox'), shots = $$('[data-shot]');
    if (box && box.showModal && shots.length) {
        var img = $('#lb-img'), cap = $('#lb-cap'), count = $('#lb-count'), at = 0, from = null;
        var show = function (i) {
            at = (i + shots.length) % shots.length;
            var s = shots[at], thumb = $('img', s);
            img.src = s.href; img.alt = thumb.alt;
            cap.textContent = s.dataset.caption || '';
            count.textContent = count.dataset.text.replace(':i', at + 1).replace(':n', shots.length);
            [1, -1].forEach(function (k) { new Image().src = shots[(at + k + shots.length) % shots.length].href; });
        };
        shots.forEach(function (s, i) {
            s.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
                e.preventDefault(); from = s; show(i); box.showModal();
            });
        });
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-lb]');
            if (b) { if (b.dataset.lb === 'close') { box.close(); } else { show(at + (b.dataset.lb === 'next' ? 1 : -1)); } }
            else if (e.target.tagName !== 'IMG') { box.close(); }
        });
        box.addEventListener('keydown', function (e) {
            var step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
            if (step) { e.preventDefault(); show(at + (d.dir === 'rtl' ? -step : step)); }
        });
        var x0 = null;
        box.addEventListener('touchstart', function (e) { x0 = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
        box.addEventListener('touchend', function (e) {
            if (x0 === null) { return; }
            var dx = e.changedTouches[0].clientX - x0; x0 = null;
            if (Math.abs(dx) > 48) { show(at + ((dx < 0) === (d.dir !== 'rtl') ? 1 : -1)); }
        });
        box.addEventListener('close', function () { img.removeAttribute('src'); if (from) { from.focus(); } });
    }

    /* Enquiry form: answers in place, and keeps what was typed when something is wrong */
    var form = $('#enquiry');
    if (form && window.fetch && window.DataTransfer) {
        var input = $('#f-files'), list = $('#file-list'), send = $('#send'), top = $('#e-form'), label = send.textContent, picked = [];
        var mb = function (n) { return n < 1048576 ? Math.max(1, Math.round(n / 1024)) + ' KB' : (n / 1048576).toFixed(1) + ' MB'; };
        var drawFiles = function () {
            var dt = new DataTransfer();
            picked.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
            list.textContent = '';
            picked.forEach(function (f, i) {
                var li = d.createElement('li'), name = d.createElement('span'), size = d.createElement('small'), rm = d.createElement('button');
                name.append(f.name + ' '); size.textContent = mb(f.size); size.dir = 'ltr'; name.append(size);
                rm.type = 'button'; rm.setAttribute('aria-label', list.dataset.remove.replace(':name', f.name));
                rm.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg>';
                rm.addEventListener('click', function () { picked.splice(i, 1); drawFiles(); input.focus(); });
                li.append(name, rm); list.append(li);
            });
        };
        input.addEventListener('change', function () {
            Array.prototype.forEach.call(input.files, function (f) {
                if (!picked.some(function (p) { return p.name === f.name && p.size === f.size; })) { picked.push(f); }
            });
            drawFiles(); setError('files', '');
        });
        var control = function (k) { return form.querySelector('[name="' + k + '"], [name="' + k + '[]"]'); };
        var setError = function (k, text) {
            var p = $('#e-' + k), el = control(k);
            if (p) { p.textContent = text; }
            if (el) { if (text) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); } }
        };
        var fail = function (text) { top.textContent = text; top.hidden = !text; };
        form.addEventListener('input', function (e) { if (e.target.name) { setError(e.target.name.replace('[]', ''), ''); } });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (send.getAttribute('aria-disabled') === 'true') { return; }
            var total = picked.reduce(function (n, f) { return n + f.size; }, 0);
            if (total > form.dataset.maxTotal * 1048576) { setError('files', form.dataset.tooBig); input.focus(); return; }
            $$('.err', form).forEach(function (p) { p.textContent = ''; });
            $$('[aria-invalid]', form).forEach(function (el) { el.removeAttribute('aria-invalid'); });
            fail(''); send.setAttribute('aria-disabled', 'true'); send.textContent = form.dataset.sending;
            var release = function () { send.removeAttribute('aria-disabled'); send.textContent = label; };
            fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, json: j }; }); })
                .then(function (r) {
                    release();
                    if (r.status === 201) {
                        hit('enquiry');
                        var ok = $('#sent');
                        $('[data-title]', ok).textContent = r.json.title; $('[data-text]', ok).textContent = r.json.text;
                        form.hidden = true; ok.hidden = false; ok.focus(); ok.scrollIntoView({ block: 'center' });
                        return;
                    }
                    var errors = r.json.errors || {}, first = null;
                    Object.keys(errors).forEach(function (k) {
                        var key = k.split('.')[0], el = control(key);
                        if (key !== 'form') { setError(key, errors[k][0]); if (el && !first) { first = el; } }
                    });
                    fail(errors.form ? errors.form[0] : r.status === 419 ? form.dataset.expired : r.status === 429 ? form.dataset.tooMany : r.status === 413 ? form.dataset.tooBig : first ? top.dataset.summary : form.dataset.network);
                    (first || top).focus({ preventScroll: true }); (first || top).scrollIntoView({ block: 'center' });
                })
                .catch(function () { release(); fail(form.dataset.network); top.scrollIntoView({ block: 'center' }); });
        });
        top.tabIndex = -1;
    }

    /* Visits are counted without cookies. */
    var hit = function (name) {
        var data = JSON.stringify({ name: name, path: location.pathname, lang: body.dataset.lang });
        try { navigator.sendBeacon('/api/hit', new Blob([data], { type: 'application/json' })); } catch (e) { /* blocked */ }
    };
    if (!$('.preview-bar')) {
        opened(function () { hit('pageview'); });
        d.addEventListener('click', function (e) { var a = e.target.closest('[data-hit]'); if (a) { hit(a.dataset.hit); } });
    }
})();
