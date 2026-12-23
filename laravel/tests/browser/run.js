/*
 * Walks through the site and the admin panel in a real browser.
 *   node tests/browser/run.js [folder for screenshots]
 *   ONLY='panel|form' node tests/browser/run.js        only the parts whose name matches
 * Needs: npm i --no-save playwright && npx playwright install chromium, and the empty database "redecor_browser_test"
 * reachable with the DB_* values of .env. It starts its own server and never touches another database.
 */
'use strict';
const { chromium, devices } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const crypto = require('crypto'), fs = require('fs'), os = require('os'), path = require('path');

const root = path.resolve(__dirname, '../..'), shots = process.argv[2], port = +(process.env.PORT || 8155), base = `http://127.0.0.1:${port}`;
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'rd-browser-')), password = 'Tst-' + crypto.randomBytes(9).toString('hex');
const env = { ...process.env, DB_DATABASE: 'redecor_browser_test', APP_ENV: 'local', APP_DEBUG: 'true', APP_URL: base, PRIMARY_HOST: '127.0.0.1', ENFORCE_APPROVALS: 'true', SESSION_SECURE_COOKIE: 'false', MAIL_MAILER: 'log', ENQUIRY_NOTIFY_TO: '', LARAVEL_STORAGE_PATH: path.join(work, 'storage'), BROWSER_TEST_PASSWORD: password, PHP_CLI_SERVER_WORKERS: '6' };
const results = [], started = Date.now();
const check = (name, ok, detail = '') => { results.push({ name, ok: !!ok }); if (!ok) { console.log(`FAIL ${name}${detail ? ': ' + detail : ''}`); } };
const step = async (name, fn) => { try { await fn(); } catch (e) { check(name, false, e.message.split('\n').slice(0, 3).join(' ')); } };

/** A page that remembers everything that went wrong on it. */
async function open(browser, options) {
    const ctx = await browser.newContext({ locale: 'en-GB', ...options }), page = await ctx.newPage();
    page.setDefaultTimeout(+(process.env.WAIT || 15000));
    page.problems = [];
    // Every test visitor shares one address, so the counter would refuse them after 60 visits a minute.
    await page.route('**/api/hit', r => r.fulfill({ status: 204 }));
    page.on('pageerror', e => page.problems.push('script: ' + e.message));
    page.on('console', m => { if (m.type() === 'error' && !/status of 4\d\d/.test(m.text())) { page.problems.push('console: ' + m.text().slice(0, 200)); } });
    page.on('response', r => { if (r.status() >= 400 && !page.expecting) { page.problems.push(r.status() + ' ' + r.url().replace(base, '')); } });
    return page;
}
const wide = p => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

/** Text cut off by its own box, and controls lying on top of each other. */
const layoutFaults = p => p.evaluate(() => {
    const out = [], seen = e => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && s.opacity !== '0' && !e.closest('.sr-only,[hidden],[inert]'); };
    // A photo may be wider than its frame on purpose. Text may not.
    const textOutside = e => { const box = e.getBoundingClientRect(), walk = document.createTreeWalker(e, NodeFilter.SHOW_TEXT), line = document.createRange(); while (walk.nextNode()) { if (!walk.currentNode.data.trim()) { continue; } line.selectNodeContents(walk.currentNode); if ([...line.getClientRects()].some(t => t.right > box.right + 2 || t.left < box.left - 2)) { return true; } } return false; };
    document.querySelectorAll('h1,h2,h3,p,a,button,li,dt,dd,label,legend').forEach(e => {
        if (seen(e) && !e.matches('.sr-only,.skip,.trap *') && ['hidden', 'clip'].includes(getComputedStyle(e).overflowX) && e.scrollWidth > e.clientWidth + 2 && textOutside(e)) { out.push('cut: ' + e.textContent.trim().slice(0, 40)); }
    });
    const controls = [...document.querySelectorAll('main a.btn, main button, .foot a, .foot button, .bar a, .bar button')].filter(seen).map(e => [e, e.getBoundingClientRect()]);
    controls.forEach(([a, x], i) => controls.slice(i + 1).forEach(([b, y]) => {
        if (a.contains(b) || b.contains(a) || a.closest('.bar') || b.closest('.bar')) { return; }
        const w = Math.min(x.right, y.right) - Math.max(x.left, y.left), h = Math.min(x.bottom, y.bottom) - Math.max(x.top, y.top);
        if (w > 3 && h > 3) { out.push(`overlap: ${a.textContent.trim().slice(0, 20)} / ${b.textContent.trim().slice(0, 20)}`); }
    }));
    return out;
});

const PAGES = ['', '/projects', '/projects/category/hospitality', '/projects/sample-hospitality-1', '/services', '/services/fit-out', '/clients', '/about', '/contact', '/privacy'];
const SIZES = { desktop: { viewport: { width: 1440, height: 900 } }, laptop: { viewport: { width: 1100, height: 720 } }, tablet: { viewport: { width: 820, height: 1180 }, hasTouch: true }, phone: devices['iPhone 13'], small: { viewport: { width: 340, height: 640 }, hasTouch: true, isMobile: true } };

async function everyPage(browser, lang, size) {
    const { defaultBrowserType, ...options } = SIZES[size], page = await open(browser, options), pre = lang === 'ar' ? '/ar' : '';
    for (const p of PAGES) {
        const at = `${lang} ${size} ${p || '/'}`;
        await step(at, async () => {
            page.problems.length = 0;
            const r = await page.goto(base + (pre + p || '/'), { waitUntil: 'load' });
            check(`${at} answers`, r.status() === 200, String(r.status()));
            check(`${at} direction`, await page.evaluate(() => document.documentElement.dir) === (lang === 'ar' ? 'rtl' : 'ltr'));
            check(`${at} has no sideways scroll`, await wide(page) <= 0, String(await wide(page)));
            const faults = await layoutFaults(page);
            check(`${at} has no cut text or overlapping buttons`, !faults.length, faults.slice(0, 4).join(' | '));
            const a11y = await page.evaluate(() => ({
                h1: document.querySelectorAll('h1').length, alt: [...document.images].filter(i => !i.hasAttribute('alt') && !i.closest('dialog')).length, size: [...document.images].filter(i => !i.closest('dialog') && !(i.getAttribute('width') && i.getAttribute('height'))).length,
                // A photo link beside the same text link is hidden from screen readers, and must then be out of the Tab order too.
                nameless: [...document.querySelectorAll('a,button')].filter(e => !(e.matches('[aria-hidden="true"][tabindex="-1"]') || e.textContent.trim() || e.getAttribute('aria-label') || e.querySelector('img[alt]:not([alt=""]),svg[aria-label]'))).length,
                unlabelled: [...document.querySelectorAll('input:not([type=hidden]),select,textarea')].filter(e => !e.labels?.length && !e.getAttribute('aria-label') && !e.getAttribute('aria-labelledby')).length,
            }));
            check(`${at} headings, photo texts and labels`, a11y.h1 === 1 && !a11y.alt && !a11y.size && !a11y.nameless && !a11y.unlabelled, JSON.stringify(a11y));
            await page.evaluate(() => scrollTo({ top: document.body.scrollHeight, behavior: 'instant' }));
            const clear = await page.waitForFunction(() => {
                const b = document.querySelector('#wa'), q = b?.getBoundingClientRect();
                return !b || getComputedStyle(b).visibility === 'hidden' || ![...document.querySelectorAll('.foot a, .foot button')].some(e => {
                    const x = e.getBoundingClientRect(); return x.width && x.left < q.right && x.right > q.left && x.top < q.bottom && x.bottom > q.top;
                });
            }, null, { timeout: 3000 }).then(() => true, () => false);
            check(`${at} WhatsApp button leaves the footer links free`, clear);
            await page.evaluate(() => scrollTo({ top: 0, behavior: 'instant' }));
            check(`${at} has no errors`, !page.problems.length, page.problems.slice(0, 3).join(' | '));
            if (shots && ['desktop', 'phone'].includes(size)) { await page.screenshot({ path: `${shots}/${lang}-${size}-${p.replace(/\W+/g, '-').slice(1) || 'home'}.jpg`, type: 'jpeg', quality: 60 }); }
        });
    }
    await page.context().close();
}

async function links(browser) {
    const page = await open(browser, {}), found = new Set(['/', '/ar']), done = new Set(), bad = [];
    while (found.size > done.size) {
        const next = [...found].filter(u => !done.has(u)).slice(0, 8);
        await Promise.all(next.map(async u => {
            done.add(u);
            const r = await page.request.get(base + u);
            if (r.status() !== 200) { bad.push(`${r.status()} ${u}`); return; }
            if (!(r.headers()['content-type'] || '').includes('html') || u.startsWith('/admin')) { return; }
            for (const m of (await r.text()).matchAll(/(?:href|src)="([^"#]+)/g)) {
                const url = new URL(m[1].replaceAll('&amp;', '&'), base + u);
                if (url.origin === base) { found.add(url.pathname + url.search); }
            }
        }));
    }
    check(`all ${done.size} internal links and files answer`, !bad.length && done.size > 60, bad.slice(0, 5).join(' | '));
    for (const [from, to] of [['/service', '/services'], ['/services/supply', '/services/fit-out'], ['/services/contracting', '/services/construction']]) {
        const r = await page.request.get(base + from, { maxRedirects: 0 });
        check(`old address ${from} moved for good`, r.status() === 301 && r.headers().location.includes(to), `${r.status()} ${r.headers().location}`);
    }
    const missing = await page.request.get(base + '/no-such-page'), draft = await page.request.get(base + '/projects/hidden-draft');
    check('a wrong address and a draft answer 404', missing.status() === 404 && draft.status() === 404, `${missing.status()} ${draft.status()}`);
    await page.context().close();
}

async function menuAndTheme(browser, lang) {
    const page = await open(browser, SIZES.desktop), pre = lang === 'ar' ? '/ar' : '/';
    await page.goto(base + pre);
    await page.keyboard.press('Tab');
    check(`${lang} first Tab reaches "skip to content"`, await page.evaluate(() => document.activeElement.classList.contains('skip')));
    const logo = await page.locator('#bar .brand').boundingBox(), button = await page.locator('#menu-open').boundingBox();
    check(`${lang} the logo stands in the middle`, Math.abs(logo.x + logo.width / 2 - 720) < 4, JSON.stringify(logo));
    check(`${lang} the three bars stand at the side`, lang === 'ar' ? button.x > 1200 : button.x < 120, JSON.stringify(button));
    await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    check(`${lang} the menu opens with the keyboard`, await page.locator('#menu').isVisible() && await page.locator('#menu-open').getAttribute('aria-expanded') === 'true');
    const box = await page.locator('#menu').boundingBox();
    check(`${lang} the menu fills the screen`, box.width >= 1425 && box.height >= 900, JSON.stringify(box));
    for (let i = 0; i < 40; i++) { await page.keyboard.press('Tab'); }
    check(`${lang} Tab stays inside the menu`, await page.evaluate(() => !!document.activeElement.closest('#menu')));
    await page.keyboard.press('Escape');
    check(`${lang} Escape closes it and returns to the button`, await page.locator('#menu').isHidden() && await page.evaluate(() => document.activeElement.id === 'menu-open'));
    await page.click('#menu-open'); await page.click('.menu-clients'); await page.waitForURL('**/clients').catch(() => {});
    check(`${lang} the clients box leads to the clients page`, page.url().endsWith('/clients') && await page.locator('main img').count() >= 5);
    check(`${lang} a client without permission stays hidden`, !(await page.content()).includes(lang === 'ar' ? 'عميل 6' : 'Client 6'));

    const back = () => page.evaluate(() => [document.documentElement.dataset.theme || 'dark', getComputedStyle(document.body).backgroundColor]);
    const readable = async look => {
        for (const p of PAGES) {
            await page.goto(base + (lang === 'ar' ? '/ar' + p : p || '/'));
            const weak = await contrast(page);
            check(`${lang} ${look} ${p || '/'} is readable`, (await back())[0] === look && !weak.length, weak.slice(0, 3).join(' | '));
            if (p) { continue; }
            // At the top of the home page the header lies on the photo. Below it, it has its own colour and is measured.
            await page.evaluate(() => scrollTo({ top: innerHeight * 1.5, behavior: 'instant' }));
            await page.waitForFunction(() => !document.querySelector('.bar.is-top') && !document.querySelector('.bar').getAnimations().length);
            const bar = await contrast(page);
            check(`${lang} ${look} header is readable below the photo`, !bar.length, bar.slice(0, 3).join(' | '));
        }
    };
    const [first, dark] = await back();
    check(`${lang} a new visitor sees the dark look`, first === 'dark' && dark === 'rgb(30, 32, 34)', `${first} ${dark}`);
    await readable('dark');
    await page.click('.foot [data-theme-toggle]');
    const [theme, colour] = await back();
    await page.goto(base + pre + (lang === 'ar' ? '/projects' : 'projects'));
    check(`${lang} the light look is remembered`, theme === 'light' && colour !== dark && (await back())[1] === colour, String(await back()));
    await readable('light');
    const other = await page.locator('.lang').getAttribute('href');
    check(`${lang} the language link keeps the same page`, other.endsWith(lang === 'ar' ? '/privacy' : '/ar/privacy'), other);
    check(`${lang} menu and theme have no errors`, !page.problems.length, page.problems.slice(0, 3).join(' | '));
    await page.context().close();
}

/** Text that sits on a plain colour and is under 4.5:1 (3:1 when large). Text over photos is judged by eye. */
const contrast = p => p.evaluate(() => {
    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgb = c => { canvas.clearRect(0, 0, 1, 1); canvas.fillStyle = c; canvas.fillRect(0, 0, 1, 1); return [...canvas.getImageData(0, 0, 1, 1).data]; };
    const lum = c => { const f = c.slice(0, 3).map(v => (v /= 255) <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; };
    const out = new Set(), walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let n; (n = walk.nextNode());) {
        const e = n.parentElement, s = getComputedStyle(e), r = e.getBoundingClientRect();
        if (!n.textContent.trim() || !r.width || s.visibility === 'hidden' || e.closest('script,style,[hidden],.sr-only,.skip,.trap,dialog,option,.bar.is-top')) { continue; }
        let b = e, back = null;
        while (b && !back) { const t = getComputedStyle(b); if (t.backgroundImage !== 'none' || b.querySelector(':scope > img, :scope > picture') || ['absolute', 'fixed'].includes(t.position) && b.previousElementSibling?.querySelector?.('img')) { back = 'photo'; } else if (rgb(t.backgroundColor)[3] === 255) { back = rgb(t.backgroundColor); } b = b.parentElement; }
        if (back === 'photo' || !back) { continue; }
        const a = lum(rgb(s.color)), c = lum(back), ratio = (Math.max(a, c) + .05) / (Math.min(a, c) + .05), large = parseFloat(s.fontSize) >= 24 || parseFloat(s.fontSize) >= 18.6 && +s.fontWeight >= 700;
        if (ratio < (large ? 3 : 4.5)) { out.add(`${ratio.toFixed(2)} "${n.textContent.trim().slice(0, 30)}"`); }
    }
    return [...out];
});

async function gallery(browser, lang) {
    const page = await open(browser, SIZES.desktop);
    await page.goto(base + (lang === 'ar' ? '/ar' : '') + '/projects/sample-hospitality-1');
    check(`${lang} render and execution are apart`, await page.locator('#design .shot').count() === 2 && await page.locator('#execution .shot').count() === 2);
    const weak = await contrast(page);
    check(`${lang} dark project page is readable`, !weak.length, weak.slice(0, 3).join(' | '));
    await page.locator('.shot').first().click();
    const src = () => page.locator('#lb-img').getAttribute('src'), first = await src();
    check(`${lang} a photo opens large`, await page.locator('#lightbox').isVisible() && !!first);
    await page.keyboard.press(lang === 'ar' ? 'ArrowLeft' : 'ArrowRight');
    check(`${lang} arrow keys follow the reading direction`, await src() !== first && /2/.test(await page.locator('#lb-count').textContent()), await page.locator('#lb-count').textContent());
    await page.keyboard.press('Escape');
    check(`${lang} Escape closes the photo and returns to it`, await page.locator('#lightbox').isHidden() && await page.evaluate(() => document.activeElement.matches('.shot')));
    check(`${lang} the next project is offered`, await page.locator('.next-link').getAttribute('href') !== null);
    check(`${lang} gallery has no errors`, !page.problems.length, page.problems.slice(0, 3).join(' | '));
    await page.context().close();
}

const pdf = path.join(work, 'plan.pdf'), exe = path.join(work, 'drawing.pdf'), photo = path.join(work, 'site.jpg');

async function enquiry(browser, lang, size, script = true) {
    const { defaultBrowserType, ...options } = SIZES[size], page = await open(browser, { ...options, javaScriptEnabled: script }), at = `${lang} ${size}${script ? '' : ' without scripts'} form`;
    await page.goto(base + (lang === 'ar' ? '/ar' : '') + '/contact');
    page.expecting = true;
    if (script) {
        await page.click('#send');
        await page.waitForSelector('#e-name:not(:empty)');
        check(`${at} names what is missing and goes to it`, await page.evaluate(() => document.activeElement.name) === 'name' && (await page.textContent('#e-consent')) !== '');
    }
    await page.fill('#f-name', lang === 'ar' ? 'منى عادل' : 'Mona Adel'); await page.fill('#f-phone', '+20 100 000 0000'); await page.fill('#f-message', `${at} ${Date.now()}`);
    await page.selectOption('#f-service', 'fit-out'); await page.selectOption('#f-country', 'eg'); await page.check('input[name=consent]');
    if (script) {
        await page.setInputFiles('#f-files', exe); await page.waitForTimeout(2600); await page.click('#send');
        await page.waitForSelector('#e-files:not(:empty)');
        check(`${at} refuses a program named .pdf and keeps the text`, (await page.inputValue('#f-phone')) !== '');
        await page.click('#file-list button');
    } else { await page.waitForTimeout(2600); }
    await page.setInputFiles('#f-files', pdf); await page.click('#send');
    await page.waitForSelector('#sent:not([hidden])');
    check(`${at} is received with a reference`, /RD-\d{6}-/.test(await page.textContent('#sent')), await page.textContent('#sent'));
    page.expecting = false;
    await page.context().close();
}

async function signIn(browser, role) {
    const page = await open(browser, SIZES.desktop);
    await page.goto(base + '/admin/login'); await page.fill('input[type=email]', `${role}@example.test`); await page.fill('input[type=password]', password);
    await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/login')), page.click('button[type=submit]')]);
    return page;
}

/** What an editor does with a new project, from an empty form to the public page and back. */
async function panel(browser) {
    const page = await signIn(browser, 'admin');
    check('the panel is Arabic, right to left', await page.evaluate(() => document.documentElement.dir) === 'rtl');
    await page.goto(base + '/admin/projects/create');
    await page.fill('[id="form.title_ar"]', 'كافيه الاختبار'); await page.fill('[id="form.title_en"]', 'Browser cafe');
    await page.selectOption('[id="form.type"]', 'hospitality'); await page.selectOption('[id="form.country"]', 'eg');
    await page.locator('.fi-fo-field', { hasText: 'القسم على الموقع' }).locator('.fi-select-input-btn').click();
    await page.locator('.fi-select-input-option', { hasText: 'ضيافة' }).click(); await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'إضافة', exact: true }).last().click();
    await page.waitForURL(/projects\/\d+\/edit/);
    const id = page.url().match(/projects\/(\d+)/)[1];
    check('a new project is saved as a draft', (await page.request.get(base + '/projects/browser-cafe')).status() === 404);

    await page.getByRole('tab', { name: /الصور/ }).click();
    await page.getByRole('button', { name: 'إضافة صور' }).click();
    const modal = page.locator('.fi-modal-window:visible').last();
    await modal.locator('input[type=file]').setInputFiles(photo);
    await modal.locator('.filepond--item[data-filepond-item-state*="processing-complete"]').waitFor();
    const kind = modal.locator('select, input[type=radio][value=executed]').first();
    if (await kind.evaluate(e => e.tagName) === 'SELECT') { await kind.selectOption('executed'); } else { await kind.check({ force: true }); }
    await modal.locator('button[type=submit]').click();
    await page.getByText('اتضاف 1 صورة').waitFor();
    check('a photo uploads through the panel', await page.locator('.fi-ta-row').count() === 1);
    await page.locator('.fi-ta-row').first().getByRole('button', { name: 'تعديل' }).click();
    const edit = page.locator('.fi-modal-window:visible').last(), focal = edit.locator('.focal');
    await focal.waitFor(); await focal.locator('img').evaluate(i => i.complete || new Promise(r => { i.onload = r; }));
    const b = await focal.boundingBox();
    await page.mouse.click(b.x + b.width * .25, b.y + b.height * .75);
    await edit.locator('button[type=submit]').click(); await edit.waitFor({ state: 'hidden' });

    await page.getByRole('button', { name: 'نشر على الموقع' }).click();
    await page.locator('.fi-modal-window:visible button[type=submit]').click();
    await page.getByText(/موافقة|موافق/).first().waitFor();
    check('publishing without a recorded approval is refused', (await page.request.get(base + '/projects/browser-cafe')).status() === 404);
    await page.goto(`${base}/admin/projects/${id}/edit`);
    await page.getByRole('button', { name: 'تسجيل موافقة' }).click();
    const approve = page.locator('.fi-modal-window:visible').last();
    await approve.locator('input[id$="approved_by_name"]').fill('Owner'); await approve.locator('button[type=submit]').click();
    await page.getByText('اتسجلت.').waitFor();
    await page.getByRole('button', { name: 'نشر على الموقع' }).click();
    await page.locator('.fi-modal-window:visible button[type=submit]').click();
    await page.getByText('اتنشر على الموقع.').waitFor();
    const live = await page.request.get(base + '/projects/browser-cafe'), html = await live.text();
    check('after the approval it is on the site', live.status() === 200);
    check('the focal point moves the crop', /object-position:\s*2[45](\.\d+)?% 7[45]/.test(html), (html.match(/object-position:[^;"]+/) || [''])[0]);
    check('project work has no errors', !page.problems.length, page.problems.slice(0, 3).join(' | '));

    page.problems.length = 0;
    await page.goto(base + '/admin/enquiries');
    const rows = await page.locator('.fi-ta-row').count();
    check('the enquiries from the form are in the panel', rows >= 3, String(rows));
    const row = page.locator('.fi-ta-row', { hasText: 'منى عادل' }).first(); await row.locator('a').first().click();
    await page.waitForURL(/enquiries\/\d+/);
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByText('plan.pdf').first().click()]);
    check('its file downloads, not opens', download.suggestedFilename() === 'plan.pdf' && fs.readFileSync(await download.path()).equals(fs.readFileSync(pdf)));
    check('enquiry work has no errors', !page.problems.length, page.problems.slice(0, 3).join(' | '));
    await page.context().close();
}

async function roles(browser) {
    for (const [role, no] of [['viewer', ['/admin/enquiries', '/admin/users', '/admin/settings', '/admin/projects/create', '/admin/backups']], ['editor', ['/admin/enquiries', '/admin/users', '/admin/backups', '/admin/audit-logs']]]) {
        const page = await signIn(browser, role), codes = [];
        for (const p of no) { codes.push((await page.request.get(base + p)).status()); }
        check(`${role} is kept out of ${no.length} admin screens`, codes.every(c => c === 403), codes.join(','));
        check(`${role} can read the projects`, (await page.request.get(base + '/admin/projects')).status() === 200);
        await page.context().close();
    }
    const guest = await open(browser, {}), r = await guest.request.get(base + '/admin/projects', { maxRedirects: 0 });
    check('a guest is sent to the sign-in page', r.status() === 302 && r.headers().location.endsWith('/admin/login'), `${r.status()} ${r.headers().location}`);
    await guest.context().close();
}

/** A page the browser prepares before it is opened. This test browser never does so by itself, so its state is set by hand. */
async function prepared(browser) {
    const page = await open(browser, { viewport: { width: 1280, height: 800 } }), sent = [];
    page.on('request', r => { if (r.url().endsWith('/api/hit')) { sent.push(r.postData()); } });
    await page.addInitScript(() => { window.waiting = true; Object.defineProperty(document, 'prerendering', { get: () => window.waiting }); });
    await page.goto(base + '/services');
    await page.waitForTimeout(300);
    check('a page prepared in advance is not counted as a visit', !sent.length, sent.join(' '));
    await page.evaluate(() => { localStorage.setItem('look', 'light'); window.waiting = false; document.dispatchEvent(new Event('prerenderingchange')); });
    await page.waitForTimeout(300);
    check('opening it counts one visit', sent.length === 1 && sent[0].includes('pageview'), sent.join(' '));
    check('opening it follows the look chosen in the meantime', await page.evaluate(() => document.documentElement.dataset.theme) === 'light');
    check('every photo is simply there, without a fade', await page.goto(base + '/projects') && await page.evaluate(() => [...document.querySelectorAll('.tile-frame')].every(e => getComputedStyle(e).opacity === '1')));
    check('prepared pages have no errors', !page.problems.length, page.problems.join(' | '));
    await page.context().close();
}

(async () => {
    for (const d of ['app/public', 'app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) { fs.mkdirSync(path.join(work, 'storage', d), { recursive: true }); }
    if (shots) { fs.mkdirSync(shots, { recursive: true }); }
    fs.writeFileSync(pdf, '%PDF-1.7\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF'); fs.writeFileSync(exe, Buffer.concat([Buffer.from('MZ'), crypto.randomBytes(2000)]));
    execFileSync('php', ['-r', '$g = imagecreatetruecolor(2600, 1700); imagefill($g, 0, 0, imagecolorallocate($g, 90, 120, 100)); imagejpeg($g, $argv[1], 80);', photo]);
    const artisan = (...a) => execFileSync('php', ['artisan', ...a], { cwd: root, env, stdio: ['ignore', 'pipe', 'inherit'] });
    artisan('migrate:fresh', '--force'); artisan('db:seed', '--class=Tests\\browser\\Seeder', '--force');
    const server = spawn('php', ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${port}`, path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: path.join(root, 'public'), env, stdio: 'ignore', detached: true });
    let browser;
    try {
        for (let i = 0; ; i++) { try { if ((await fetch(base + '/up')).ok) { break; } } catch (e) { if (i > 40) { throw e; } } await new Promise(r => setTimeout(r, 250)); }
        browser = await chromium.launch();
        const jobs = [];
        for (const lang of ['en', 'ar']) {
            for (const size of Object.keys(SIZES)) { jobs.push([`${lang} ${size}`, () => everyPage(browser, lang, size)]); }
            jobs.push([`${lang} menu`, () => menuAndTheme(browser, lang)], [`${lang} gallery`, () => gallery(browser, lang)]);
        }
        jobs.push(['links', () => links(browser)], ['roles', () => roles(browser)], ['prepared', () => prepared(browser)]);
        // The panel comes last because it reads what the forms sent.
        const after = [['form en', () => enquiry(browser, 'en', 'desktop')], ['form ar', () => enquiry(browser, 'ar', 'phone')], ['form plain', () => enquiry(browser, 'en', 'tablet', false)]];
        const only = process.env.ONLY && new RegExp(process.env.ONLY), lane = async list => { for (let j; (j = list.shift());) { if (!only || only.test(j[0])) { await step(j[0], j[1]); } } };
        await Promise.all([1, 2, 3, 4].map(() => lane(jobs)));
        await Promise.all([1, 2, 3].map(() => lane(after)));
        await lane([['panel', () => panel(browser)]]);
    } finally {
        await browser?.close();
        try { process.kill(-server.pid); } catch (e) { /* already gone */ }
        const log = path.join(work, 'storage/logs'), errors = fs.readdirSync(log).flatMap(f => fs.readFileSync(path.join(log, f), 'utf8').split('\n').filter(l => /\.(ERROR|CRITICAL)/.test(l)));
        check('nothing in the error log', !errors.length, errors.slice(0, 2).join(' | ').slice(0, 400));
        fs.rmSync(work, { recursive: true, force: true });
    }
    const failed = results.filter(r => !r.ok).length;
    console.log(`${results.length - failed} of ${results.length} browser checks passed in ${Math.round((Date.now() - started) / 1000)} s`);
    process.exit(failed ? 1 : 0);
})();
