/*
 * Browser smoke test for the running dev server (local only, needs SMS_DRIVER=fake).
 *   node scripts/browser-smoke.cjs [baseUrl=http://localhost:8096] [outDir=storage/smoke]
 * Env: PUPPETEER_CORE (path to puppeteer-core), CHROME_PATH.
 * Walks registration (code read from /_dev/sms), member pages, password reset and the admin
 * panel as the demo super admin; saves screenshots and fails on console errors or
 * horizontal overflow.
 */
const path = require('path');
const fs = require('fs');
const puppeteer = require(process.env.PUPPETEER_CORE || path.join(process.env.USERPROFILE || '', 'cms/node_modules/puppeteer-core'));

const base = process.argv[2] || 'http://localhost:8096';
const outDir = process.argv[3] || path.join(__dirname, '..', 'storage', 'smoke');
const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
fs.mkdirSync(outDir, { recursive: true });

const problems = [];
let step = 0;

(async () => {
    const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--lang=fa-IR'] });
    const page = await browser.newPage();
    // During the session-expiry step the browser logs the expected 419 response as an error.
    let expectingExpiry = false;
    page.on('console', (m) => { if (m.type() === 'error' && !(expectingExpiry && m.text().includes('419'))) problems.push(`console: ${m.text()}`); });
    page.on('pageerror', (e) => problems.push(`pageerror: ${e}`));
    page.on('response', (r) => { if (r.status() >= 500) problems.push(`HTTP ${r.status()} ${r.url()}`); });

    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
    const go = async (url) => { const res = await page.goto(base + url, { waitUntil: 'networkidle0' }); return res.status(); };
    const shot = async (name) => {
        step++;
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (overflow > 1) problems.push(`${name}: horizontal overflow ${overflow}px`);
        // Chrome's fullPage capture skews RTL pages; grow the viewport to the page height instead.
        const vp = page.viewport();
        const height = await page.evaluate(() => document.documentElement.scrollHeight);
        await page.setViewport({ ...vp, height: Math.max(vp.height, height) });
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-${name}.png`) });
        await page.setViewport(vp);
        console.log(`✓ ${step} ${name}`);
    };
    const expectText = async (text, name) => {
        const body = await page.evaluate(() => document.body.innerText);
        if (!body.includes(text)) problems.push(`${name}: expected text "${text}"`);
    };
    // Where an open x-ui.modal sits in the current viewport. Scrolls its body to the end.
    const modalGeometry = (label) => page.evaluate((label) => {
        const root = document.querySelector(`[data-modal][aria-label="${label}"]`);
        const body = root.querySelector('[data-modal-body]');
        const panel = body.parentElement;
        const inViewport = (r) => r.top >= -0.5 && r.left >= -0.5 && r.bottom <= innerHeight + 0.5 && r.right <= innerWidth + 0.5;
        const p = panel.getBoundingClientRect();
        const out = {
            fits: inViewport(p),
            height: Math.round(p.height),
            scrolls: body.scrollHeight > body.clientHeight + 1,
            sideways: body.scrollWidth > body.clientWidth + 1,
            headerVisible: inViewport(panel.firstElementChild.getBoundingClientRect()),
        };
        const footer = panel.lastElementChild === body ? null : panel.lastElementChild;
        out.footerVisible = !footer || [...footer.querySelectorAll('button, a')].every((b) => inViewport(b.getBoundingClientRect()));
        body.scrollTop = body.scrollHeight;
        const b = body.getBoundingClientRect();
        const controls = [...body.querySelectorAll('input:not([type=hidden]), select, textarea, button')].filter((e) => e.offsetParent);
        const last = controls.length ? controls[controls.length - 1].getBoundingClientRect() : null;
        out.lastReachable = !last || (last.top >= b.top - 1 && last.bottom <= b.bottom + 1);
        return out;
    }, label);
    const openModals = () => page.evaluate(() => [...document.querySelectorAll('[data-modal]')].filter((m) => m.style.display !== 'none').length);
    const livewire = async (selector) => {
        await Promise.all([
            page.waitForResponse((r) => r.url().includes('/livewire/update'), { timeout: 15000 }),
            page.click(selector),
        ]);
        await sleep(300);
    };
    const lastCode = async (mobile) => {
        const p2 = await browser.newPage();
        await p2.goto(base + '/_dev/sms', { waitUntil: 'networkidle0' });
        const code = await p2.evaluate((m) => {
            const card = [...document.querySelectorAll('.card')].find((c) => c.innerText.includes(m));
            // A standalone 6-digit code (the 11-digit mobile number must not match).
            const match = card && card.innerText.match(/(?<!\d)(\d{6})(?!\d)/);
            return match ? match[1] : null;
        }, mobile);
        await p2.close();
        if (!code) throw new Error('No OTP found for ' + mobile);
        return code;
    };

    // Mobile screenshots use their own tab (same cookies): switching emulation in one tab
    // leaves a viewport offset that skews later desktop screenshots.
    const mobileShot = async (url, name) => {
        const m = await browser.newPage();
        m.on('pageerror', (e) => problems.push(`pageerror (${name}): ${e}`));
        await m.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
        await m.goto(base + url, { waitUntil: 'networkidle0' });
        step++;
        const overflow = await m.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (overflow > 1) problems.push(`${name}: horizontal overflow ${overflow}px`);
        await m.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-${name}.png`), fullPage: true });
        await m.close();
        console.log(`✓ ${step} ${name}`);
    };

    // Public pages, desktop and mobile
    await page.setViewport({ width: 1280, height: 900, isMobile: false });
    await go('/');
    await expectText('هم‌مانا چگونه به شناخت بهتر کمک می‌کند؟', 'home');
    await shot('home-desktop');
    await mobileShot('/', 'home-mobile');
    await mobileShot('/terms', 'terms-mobile');

    // Registration wizard
    const mobile = '0912' + String(Date.now()).slice(-7);
    await go('/register');
    await shot('register-step1');
    await page.type('#f-mobile', mobile);
    await page.click('input[wire\\:model="acceptTerms"]');
    await livewire('form button[type=submit]');
    await page.waitForSelector('#f-code');
    await shot('register-step2');
    await page.type('#f-code', await lastCode(mobile));
    await livewire('form button[type=submit]');
    await page.waitForSelector('#f-first_name');
    await page.type('#f-first_name', 'نرگس');
    await page.type('#f-last_name', 'صادقی');
    await page.type('#f-password', 'secret123');
    await page.type('#f-password_confirmation', 'secret123');
    await shot('register-step3');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type=submit]')]);
    if (!page.url().endsWith('/dashboard')) problems.push('registration did not land on /dashboard: ' + page.url());
    await expectText('سلام نرگس', 'dashboard');
    await shot('member-dashboard');
    await mobileShot('/dashboard', 'member-dashboard-mobile');
    await go('/account/security');
    await shot('account-security');

    // ── Phase 2: profile wizard, photo upload, identity verification ──
    const submit = (action) => livewire(`form[wire\\:submit="${action}"] button[type=submit]`);
    await go('/profile');
    await shot('profile-step1');
    await page.click('label:has(input[value=female])');
    await page.select('select[wire\\:model="birth_day"]', '21');
    await page.select('select[wire\\:model="birth_month"]', '4');
    await page.select('select[wire\\:model="birth_year"]', await page.$eval('select[wire\\:model="birth_year"] option:nth-child(10)', (o) => o.value));
    await page.select('#f-marital_status', 'single');
    await page.type('#f-height_cm', '۱۶۴');
    await submit('saveBasics');
    await page.waitForSelector('#f-province_id');
    const provinceId = await page.$eval('#f-province_id', (s) => [...s.options].find((o) => o.text === 'فارس').value);
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.select('#f-province_id', provinceId)]);
    await page.waitForFunction(() => document.querySelector('#f-city_id') && document.querySelector('#f-city_id').options.length > 1);
    const cityId = await page.$eval('#f-city_id', (s) => s.options[1].value);
    await page.select('#f-city_id', cityId);
    await page.select('#f-education', 'master');
    await page.type('#f-occupation', 'طراح گرافیک');
    await shot('profile-step2');
    await submit('saveLocation');
    await page.waitForSelector('#f-bio');
    await page.type('#f-bio', 'به نقاشی و سفر علاقه دارم و دنبال همراهی صادق و مهربان هستم.');
    await page.select('#f-extra-smoking', 'no');
    await shot('profile-step3');
    await submit('saveAbout');
    await page.waitForSelector('#photo-input');
    await expectText('پروفایل کامل است', 'profile-complete');

    // A real JPEG for the upload: a screenshot of the home page.
    const samplePhoto = path.join(outDir, 'sample-upload.jpg');
    { const p3 = await browser.newPage(); await p3.setViewport({ width: 900, height: 1100 }); await p3.goto(base + '/', { waitUntil: 'networkidle0' }); await p3.screenshot({ path: samplePhoto, type: 'jpeg', quality: 80 }); await p3.close(); }
    const input = await page.$('#photo-input');
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/upload-file'), { timeout: 20000 }), input.uploadFile(samplePhoto)]);
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(500);
    await submit('uploadPhoto');
    await expectText('پس از بررسی کارشناسان', 'photo-uploaded');
    await shot('profile-step4-photo');
    await mobileShot('/profile?step=1', 'profile-mobile');

    // Random checksum-valid national ID (fresh per run; avoids the fake provider's scenario IDs).
    const nationalId = (() => {
        const d = '9' + String(Date.now()).slice(-8);
        let s = 0; for (let i = 0; i < 9; i++) s += Number(d[i]) * (10 - i);
        const r = s % 11; return d + String(r < 2 ? r : 11 - r);
    })();
    await go('/identity');
    await shot('identity-start');
    await page.type('#f-nationalId', nationalId);
    await submit('saveNationalId');
    await expectText('کد ملی ذخیره شد', 'identity-saved');
    const startA = await page.$$eval('button', (bs) => bs.findIndex((b) => b.innerText.includes('شروع استعلام')));
    if (startA < 0) problems.push('start verification button not found');
    else {
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), (await page.$$('button'))[startA].click()]);
        await sleep(600);
    }
    const verifiedCount = await page.evaluate(() => (document.body.innerText.match(/تأییدشده در/g) || []).length);
    if (verifiedCount !== 2) problems.push(`identity: expected both services verified, saw ${verifiedCount}`);
    const html = await page.content();
    if (html.includes(nationalId)) problems.push('identity page leaks the full national ID');
    await shot('identity-verified');
    await go('/dashboard');
    await shot('member-dashboard-checklist');

    // ── Phase 3: questionnaire, discovery, member profile, favorites, report ──
    // «پرسشنامه‌های من» is a main menu item.
    await go('/dashboard');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
        page.$$eval('nav[aria-label="منوی اصلی"] a', (as) => as.find((a) => a.innerText.includes('پرسشنامه‌های من')).click()),
    ]).catch(() => problems.push('menu: «پرسشنامه‌های من» is not in the main menu'));
    await expectText('وضعیت تحلیل هم‌خوانی', 'questionnaires-hub');
    await expectText('شروع نشده', 'questionnaires-hub-status');
    await shot('questionnaires');
    await mobileShot('/questionnaire', 'questionnaires-mobile');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.$$eval('a', (as) => as.find((a) => a.href.match(/\/questionnaire\/\d+$/)).click())]);
    // The form autosaves each answer; answer every unanswered value facet on the page, page by page.
    const answerPage = async () => {
        for (let round = 0; round < 4; round++) {
            const changed = await page.evaluate(() => {
                const facet = /^answers\.[\w]+\.(self|preference|expectation)(\.(min|max))?$/;
                const model = (el) => el.getAttribute('wire:model.live') || el.getAttribute('wire:model.blur') || '';
                const groups = {};
                document.querySelectorAll('section[wire\\:key^="q-"] fieldset:not([disabled]) input, section[wire\\:key^="q-"] fieldset:not([disabled]) select').forEach((el) => {
                    const m = model(el);
                    if (facet.test(m)) (groups[m] ||= []).push(el);
                });
                let n = 0;
                for (const [m, els] of Object.entries(groups)) {
                    const el = els[0];
                    if (el.type === 'radio' || el.type === 'checkbox') {
                        if (!els.some((e) => e.checked)) { (el.closest('label') || el).click(); n++; }
                    } else if (el.tagName === 'SELECT') {
                        if (!el.value) { el.value = [...el.options].find((o) => o.value)?.value ?? ''; el.dispatchEvent(new Event('change', { bubbles: true })); n++; }
                    } else if (el.value === '') {
                        const lo = Number(el.min || 0), hi = Number(el.max || lo + 10);
                        el.value = String(m.endsWith('.max') ? hi : m.endsWith('.min') ? lo : Math.round((lo + hi) / 2));
                        ['input', 'change', 'blur'].forEach((t) => el.dispatchEvent(new Event(t, { bubbles: true })));
                        n++;
                    }
                }
                return n;
            });
            if (changed === 0) return;
            await page.waitForNetworkIdle({ idleTime: 400, timeout: 20000 });
        }
    };
    const answerQuestionnaire = async (name) => {
        for (let p = 0; p < 30; p++) {
            await answerPage();
            if (p === 0) await shot(name);
            const next = await page.$$eval('button', (bs) => bs.findIndex((b) => b.innerText.trim() === 'بعدی'));
            if (next < 0) break;
            if (p === 0) await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), (await page.$$('button'))[next].click()]);
            await sleep(p === 0 ? 1200 : 300);
            // The next page opens at its top, not where the member was on the previous page.
            if (p === 0 && (await page.evaluate(() => window.scrollY)) > 5) problems.push(`${name}: next page did not scroll to the top`);
        }
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 15000 }).catch(() => problems.push(`${name}: finish did not return to the hub`)),
            page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('پایان این بخش')).click()),
        ]);
    };
    await answerQuestionnaire('questionnaire-basic-form');
    await expectText('پاسخ‌های شما ذخیره شد', 'questionnaire-saved');
    await expectText('تکمیل‌شده', 'questionnaire-basic-completed');
    await shot('questionnaire-hub-after-basic');
    // Review the member's own answers: about me and expectations are kept apart.
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.$$eval('a', (as) => as.find((a) => /\/questionnaire\/\d+\/review$/.test(a.href)).click())]);
    await expectText('اطلاعات مربوط به خودم', 'questionnaire-review');
    await expectText('انتظارات من از همسر آینده', 'questionnaire-review');
    await shot('questionnaire-review');
    await go('/questionnaire');

    // A sensitive domain asks for consent before showing any question.
    // Card buttons only (alerts and the analysis section link to the same pages).
    const cardLinks = async (sensitive) => page.$$eval('[data-questionnaire-card]', (cards, sensitive) => cards
        .filter((c) => c.innerText.includes('موضوع حساس') === sensitive)
        .map((c) => [...c.querySelectorAll('a')].find((a) => /\/questionnaire\/\d+$/.test(a.href))?.href).filter(Boolean), sensitive);
    const sensitiveHref = await cardLinks(true);
    const plainCards = await cardLinks(false);
    let consentSeen = false;
    for (const href of sensitiveHref) {
        await page.goto(href, { waitUntil: 'networkidle0' });
        if ((await page.evaluate(() => document.body.innerText)).includes('پیش از شروع این بخش')) { consentSeen = true; break; }
    }
    if (!consentSeen) problems.push('questionnaire: no sensitive domain asked for consent');
    else {
        await shot('questionnaire-consent');
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('موافقم و ادامه می‌دهم')).click())]);
        await sleep(400);
        const questions = await page.$$eval('section[wire\\:key^="q-"]', (s) => s.length);
        if (questions === 0) problems.push('questionnaire: consent did not reveal the questions');
        await shot('questionnaire-sensitive-form');
    }

    // A non-sensitive domain: answer a page, mark one answer as a deal breaker, check the autosave survived a reload.
    await go('/questionnaire');
    const plainHref = plainCards[plainCards.length - 1];
    await page.goto(plainHref, { waitUntil: 'networkidle0' });
    await answerPage();
    const dealBreaker = await page.$('section[wire\\:key^="q-"] input[type=radio][value="4"][wire\\:model\\.live$=".importance"]');
    if (dealBreaker) {
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.evaluate((el) => el.closest('label').click(), dealBreaker)]);
        await sleep(300);
    }
    // Coming back later opens the first unanswered page; page 1 keeps its saved answers.
    await page.goto(plainHref, { waitUntil: 'networkidle0' });
    const resumedStep = await page.$eval('[data-step]', (el) => el.innerText).catch(() => '');
    if (resumedStep.startsWith('گام ۱ ')) problems.push('questionnaire: did not resume at the first unanswered page');
    await page.goto(plainHref + '?page=1', { waitUntil: 'networkidle0' });
    const kept = await page.$$eval('section[wire\\:key^="q-"] input:checked', (els) => els.length);
    if (kept === 0) problems.push('questionnaire: autosaved answers were not kept after reload');
    await shot('questionnaire-domain-form');
    await mobileShot(plainHref.replace(base, ''), 'questionnaire-mobile');

    await go('/discover');
    await expectText('پروفایل', 'discover');
    const cards = await page.$$eval('a[href*="/members/"]', (as) => as.length);
    if (cards === 0) problems.push('discover: no candidates listed');
    await shot('discover');
    await mobileShot('/discover', 'discover-mobile');
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.click('button[aria-pressed="false"]')]);
    await sleep(300);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('a[href*="/members/"]')]);
    await expectText('هم‌خوانی پایه', 'member-profile');
    await expectText('هم‌خوانی تفصیلی', 'member-profile-assessment');
    await shot('member-profile');

    // Phase 4: send an introduction request (narges has the trial credits from registration)
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('ارسال درخواست آشنایی')).click());
    await sleep(500);
    await shot('introduction-send-modal');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'ارسال درخواست').click());
    await page.waitForFunction(() => document.body.innerText.includes('درخواست آشنایی ارسال شد') || document.body.innerText.includes('آشنایی شما آغاز شد'), { timeout: 15000 }).catch(() => problems.push('introduction: send confirmation missing'));
    await sleep(300);
    await shot('introduction-sent');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'گزارش').click());
    await sleep(500);
    await page.click('input[wire\\:model="category"][value="fake_profile"]');
    await page.click('button[form="report-form"]');
    await page.waitForFunction(() => document.body.innerText.includes('گزارش شما ثبت شد'), { timeout: 15000 }).catch(() => {});
    await sleep(300);
    await expectText('گزارش شما ثبت شد', 'report-filed');
    await shot('member-profile-reported');
    await go('/favorites');
    await shot('favorites');

    // Phase 5: buy the package (wallet empty → fake bank), top up the wallet, invite a friend
    await go('/membership');
    await expectText('دوره آزمایشی', 'membership-trial');
    await shot('membership');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('خرید بسته')).click());
    await sleep(500);
    await shot('membership-buy-modal');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('رفتن به درگاه پرداخت')).click())]);
    if (!page.url().includes('/_dev/bank/')) problems.push('purchase did not reach the bank: ' + page.url());
    await shot('dev-bank');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[value=pay]')]);
    await expectText('بسته عضویت فعال شد', 'purchase-complete');
    await shot('membership-purchased');

    await go('/wallet');
    await page.type('#f-amount', '250000');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form[wire\\:submit="deposit"] button[type=submit]')]);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[value=pay]')]);
    await expectText('کیف پول شارژ شد', 'wallet-deposit');
    await shot('wallet');

    await go('/referrals');
    await page.type('#f-mobile', '0936' + String(Date.now()).slice(-7));
    await livewire('form[wire\\:submit="invite"] button[type=submit]');
    await expectText('پیامک دعوت ارسال شد', 'referral-invite');
    await shot('referrals');

    // Logout (desktop user menu)
    await page.click('#user-menu-button');
    await sleep(300);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('[role=menu] form[action$="/logout"] button')]);

    // Password reset screen (unknown number: generic response)
    await go('/forgot-password');
    await page.type('#f-mobile', '0919' + String(Date.now()).slice(-7));
    await livewire('form button[type=submit]');
    await page.waitForSelector('#f-code');
    await expectText('اگر شماره', 'forgot-password');
    await shot('forgot-password-step2');

    // Phase 4: maryam answers her incoming demo request
    await go('/login');
    await page.type('#f-login', '09121111111');
    await page.type('#f-password', 'zaryab1404');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type=submit]')]);
    await go('/requests');
    await shot('requests-incoming');
    const acceptIdx = await page.$$eval('button', (bs) => bs.findIndex((b) => b.innerText.includes('پذیرش (')));
    if (acceptIdx >= 0) {
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), (await page.$$('button'))[acceptIdx].click()]);
        await sleep(400);
        await expectText('آشنایی شما آغاز شد', 'introduction-accept');
    }
    await go('/requests?tab=accepted');
    await shot('requests-accepted');
    await go('/credits');
    await shot('credits');

    // Phase 6: the accepted introduction opened a conversation
    await go('/messages');
    await shot('messages-inbox');
    const convLink = await page.$('a[href*="/messages/"]');
    if (!convLink) problems.push('messages: no conversation after acceptance');
    else {
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), convLink.click()]);
        await page.type('#msg-body', 'سلام، از آشنایی با شما خوشحالم.');
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.click('form[wire\\:submit="send"] button[type=submit]')]);
        await sleep(500);
        await expectText('از آشنایی با شما خوشحالم', 'message-sent');
        await shot('conversation');

        // The session ends while she is typing (cookie gone = what the server sees after the
        // inactivity timeout). The page's next round trip (the 5-second refresh) finds out:
        // the text is kept, she signs in again, and lands back in the chat with it restored.
        const conversationUrl = page.url();
        const draft = 'متنی که پیش از پایان نشست نوشته شد';
        await page.type('#msg-body', draft);
        expectingExpiry = true;
        await page.deleteCookie(...(await page.cookies()).filter((c) => c.name.endsWith('-session')));
        await page.waitForFunction(() => location.pathname === '/login', { timeout: 30000 }).catch(() => problems.push('session expiry: page did not go to the login page'));
        await page.waitForSelector('#f-login').catch(() => {});
        await expectText('نشست شما به دلیل مدتی عدم فعالیت به پایان رسید', 'session-expired-login');
        await page.type('#f-login', '09121111111');
        await page.type('#f-password', 'zaryab1404');
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type=submit]')]);
        if (page.url() !== conversationUrl) problems.push(`session expiry: returned to ${page.url()} instead of the conversation`);
        await page.waitForSelector('[data-draft-restored]', { timeout: 5000 }).catch(() => problems.push('session expiry: no restored-draft notice'));
        if ((await page.$eval('#msg-body', (el) => el.value)) !== draft) problems.push('session expiry: typed message was not restored');
        await shot('session-expired-draft-restored');
        expectingExpiry = false;
    }

    // Counseling request with consent
    await go('/counseling');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('درخواست مشاوره')).click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(500);
    await shot('counseling-request');
    await page.click('button[form="counsel-form"]');
    await page.waitForFunction(() => document.body.innerText.includes('درخواست مشاوره ثبت شد'), { timeout: 15000 }).catch(() => problems.push('counseling: request confirmation missing'));
    await sleep(300);
    await shot('counseling');

    // Family participation invitation
    await go('/family-access');
    await page.type('#f-name', 'زهرا');
    await page.type('#f-mobile', '0937' + String(Date.now()).slice(-7));
    await livewire('form[wire\\:submit="invite"] button[type=submit]');
    await expectText('پیامک دعوت ارسال شد', 'family-invite');
    await shot('family-access');

    await go('/notifications');
    await shot('notifications');
    await page.click('#user-menu-button');
    await sleep(300);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('[role=menu] form[action$="/logout"] button')]);

    // Login: wrong password, then the demo super admin
    // Phase 6: the center manager reviews maryam's counseling request
    await go('/login');
    await page.type('#f-login', '09120000005');
    await page.type('#f-password', 'zaryab1404');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type=submit]')]);
    if (!page.url().endsWith('/counselor')) problems.push('manager did not land on /counselor: ' + page.url());
    await shot('counselor-workspace');
    const caseLink = await page.$('a[href*="/counselor/cases/"]');
    if (!caseLink) problems.push('counselor: no case visible');
    else {
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), caseLink.click()]);
        const counselorOption = await page.$eval('#f-assignTo', (s) => [...s.options].find((o) => o.text.includes('حامد'))?.value);
        if (counselorOption) {
            await page.select('#f-assignTo', counselorOption);
            await page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('پذیرش پرونده')).click());
            await page.waitForResponse((r) => r.url().includes('/livewire/update'));
            await sleep(500);
            await expectText('پرونده پذیرفته', 'counseling-accept');
        }
        await shot('counselor-case');
    }
    await page.click('#user-menu-button');
    await sleep(300);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('[role=menu] form[action$="/logout"] button')]);
    await go('/login');
    await page.type('#f-login', '09120000001');
    await page.type('#f-password', 'wrong-pass1');
    await livewire('form button[type=submit]');
    await expectText('نادرست است', 'login-error');
    await shot('login-error');
    await page.$eval('#f-password', (el) => { el.value = ''; });
    await page.type('#f-password', 'zaryab1404');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type=submit]')]);
    if (!page.url().endsWith('/admin')) problems.push('super admin did not land on /admin: ' + page.url());
    await shot('admin-dashboard');

    await go('/admin/users');
    await shot('admin-users');
    await page.type('#user-search', '09121111111');
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(400);
    await shot('admin-users-search');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('tbody a')]);
    await shot('admin-user-show');
    const suspendButton = await page.$$eval('button', (bs) => bs.findIndex((b) => b.innerText.includes('تعلیق حساب')));
    if (suspendButton >= 0) {
        await (await page.$$('button'))[suspendButton].click();
        await sleep(500);
        await shot('admin-suspend-modal');
    } else {
        problems.push('suspend button not found');
    }

    // Phase 2 admin: photo moderation, identity overview, profile attributes
    await go('/admin/photos');
    await shot('admin-photos');
    const approveIdx = await page.$$eval('button', (bs) => bs.findIndex((b) => b.innerText.trim() === 'تأیید'));
    if (approveIdx < 0) problems.push('no pending photo to approve');
    else {
        await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), (await page.$$('button'))[approveIdx].click()]);
        await sleep(400);
        await expectText('عکس تأیید شد', 'photo-approve');
        await shot('admin-photos-approved');
    }
    await go('/admin/identity');
    await shot('admin-identity');
    await go('/admin/profile-attributes');
    await shot('admin-profile-attributes');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('فیلد تازه')).click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(500);
    await shot('admin-profile-attribute-form');

    // Phase 3 admin: questionnaires, matching rules, reports
    await go('/admin/questionnaires');
    await shot('admin-questionnaires');
    // A short modal keeps its natural height: no scrolling body, no stretching.
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'پرسشنامهٔ تازه').click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(400);
    {
        const g = await modalGeometry('پرسشنامهٔ تازه');
        if (!g.fits || g.scrolls || g.height > 0.8 * 900) problems.push(`short modal: ${JSON.stringify(g)}`);
    }
    await page.keyboard.press('Escape');
    await sleep(300);
    if (await openModals()) problems.push('short modal: Escape did not close it');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.$$eval('a', (as) => as.find((a) => a.href.match(/\/admin\/questionnaires\/\d+$/)).click())]);
    await shot('admin-questionnaire-editor');
    await expectText('دسترسی اعضا', 'admin-questionnaire-availability');
    const editorUrl = page.url().replace(base, '');
    // Published versions are frozen: editing starts from a new draft, which is discarded afterwards.
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.$$eval('button', (bs) => bs.find((b) => b.innerText.includes('ساخت پیش‌نویس تازه')).click())]);
    await sleep(500);
    await expectText('پیش‌نویس', 'admin-questionnaire-draft');
    await shot('admin-questionnaire-draft');
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'ویرایش' && b.getAttribute('wire:click')?.startsWith('editQuestion')).click())]);
    await sleep(500);
    await shot('admin-question-form');

    // Long modal on real screen sizes: the panel stays inside the viewport, only its body
    // scrolls, the last field and the footer buttons are reachable, nothing scrolls sideways.
    for (const [width, height] of [[1280, 900], [1366, 600], [768, 1024], [390, 844], [844, 390], [667, 375]]) {
        await page.setViewport({ width, height });
        await sleep(250);
        const g = await modalGeometry('ویرایش پرسش');
        const bad = Object.entries({ fits: g.fits, scrolls: g.scrolls, lastReachable: g.lastReachable, footerVisible: g.footerVisible, headerVisible: g.headerVisible, noSideways: !g.sideways }).filter(([, ok]) => !ok).map(([k]) => k);
        if (bad.length) problems.push(`long modal at ${width}x${height}: ${bad.join(', ')}`);
        if ((width === 1366 || width === 844) && !bad.length) {
            step++;
            await page.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-modal-long-${width}x${height}.png`) });
            console.log(`✓ ${step} modal-long-${width}x${height}`);
        }
        await page.evaluate(() => document.querySelectorAll('[data-modal-body]').forEach((b) => { b.scrollTop = 0; }));
    }
    // The page behind does not move: not with the wheel over the backdrop, nor when the
    // modal body is already at its end.
    await page.setViewport({ width: 1366, height: 600 });
    await sleep(250);
    {
        const behind = () => page.evaluate(() => ({ win: window.scrollY, admin: document.getElementById('admin-scroll')?.scrollTop ?? 0 }));
        await page.evaluate(() => { const a = document.getElementById('admin-scroll'); if (a) a.scrollTop = 120; });
        const before = await behind();
        await page.mouse.move(20, 300);
        await page.mouse.wheel({ deltaY: 600 });
        await sleep(300);
        await page.evaluate(() => { const b = [...document.querySelectorAll('[data-modal-body]')].find((x) => x.offsetParent); b.scrollTop = b.scrollHeight; });
        await page.mouse.move(683, 300);
        await page.mouse.wheel({ deltaY: 600 });
        await sleep(300);
        const after = await behind();
        if (before.win !== after.win || before.admin !== after.admin) problems.push(`page behind the modal scrolled: ${JSON.stringify({ before, after })}`);
    }
    // A failed save from the always-visible footer brings the invalid field into view.
    await page.evaluate(() => { const t = document.getElementById('f-q-title'); t.value = ''; t.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.evaluate(() => { const b = [...document.querySelectorAll('[data-modal-body]')].find((x) => x.offsetParent); b.scrollTop = b.scrollHeight; });
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.click('button[form="question-form"]')]);
    await sleep(600);
    {
        const seen = await page.evaluate(() => {
            const t = document.getElementById('f-q-title');
            const body = t.closest('[data-modal-body]').getBoundingClientRect();
            const r = t.getBoundingClientRect();
            return { invalid: t.getAttribute('aria-invalid'), inView: r.top >= body.top - 1 && r.bottom <= body.bottom + 1, focused: document.activeElement === t };
        });
        if (seen.invalid !== 'true' || !seen.inView || !seen.focused) problems.push(`modal validation error not brought into view: ${JSON.stringify(seen)}`);
    }
    // Stacked modals: the later one is on top, Escape closes only the top one, and the page
    // stays locked until the last one closes.
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[data-modal][aria-label="شرط نمایش پرسش"]')).open = true; });
    await sleep(500);
    {
        const top = await page.evaluate(() => {
            const panel = document.querySelector('[data-modal][aria-label="شرط نمایش پرسش"] [data-modal-body]').parentElement.getBoundingClientRect();
            return document.elementFromPoint(panel.left + panel.width / 2, panel.top + 20)?.closest('[data-modal]')?.getAttribute('aria-label');
        });
        if (top !== 'شرط نمایش پرسش') problems.push(`stacked modal not on top (${top})`);
        await page.keyboard.press('Escape');
        await sleep(400);
        const state = await page.evaluate(() => ({ open: [...document.querySelectorAll('[data-modal]')].filter((m) => m.style.display !== 'none').map((m) => m.getAttribute('aria-label')), locked: getComputedStyle(document.documentElement).overflow === 'hidden' }));
        if (state.open.length !== 1 || state.open[0] !== 'ویرایش پرسش' || !state.locked) problems.push(`stacked modal Escape: ${JSON.stringify(state)}`);
        await page.keyboard.press('Escape');
        await sleep(400);
        if (await openModals()) problems.push('stacked modal: second Escape did not close the last modal');
        if (await page.evaluate(() => getComputedStyle(document.documentElement).overflow === 'hidden')) problems.push('page still locked after closing all modals');
    }
    await page.setViewport({ width: 1280, height: 900 });
    await go(editorUrl);
    page.once('dialog', (d) => d.accept());
    await Promise.all([page.waitForResponse((r) => r.url().includes('/livewire/update')), page.$$eval('button', (bs) => bs.find((b) => b.getAttribute('wire:click') === 'discardDraft').click())]);
    await sleep(500);
    if (await page.$$eval('button', (bs) => bs.some((b) => b.getAttribute('wire:click') === 'discardDraft'))) problems.push('admin questionnaire: draft was not discarded');
    await go(editorUrl + '/preview');
    await expectText('پیش‌نمایش', 'admin-questionnaire-preview');
    await shot('admin-questionnaire-preview');
    await go('/admin/questionnaire-domains');
    await shot('admin-questionnaire-domains');
    await go('/admin/compatibility-reports');
    await shot('admin-compatibility-reports');
    await go('/admin/matching-rules');
    await shot('admin-matching-rules');
    await go('/admin/reports');
    await expectText('پروفایل جعلی', 'admin-reports');
    await shot('admin-reports');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'بررسی').click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(400);
    await page.type('#report-note', 'بررسی شد؛ مورد مشکوکی دیده نشد.');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'رد گزارش').click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(400);
    await expectText('گزارش رد شد', 'report-dismissed');
    await shot('admin-report-closed');

    await go('/admin/introductions');
    await shot('admin-introductions');
    await page.$$eval('button', (bs) => bs.find((b) => b.innerText.trim() === 'جزئیات').click());
    await page.waitForResponse((r) => r.url().includes('/livewire/update'));
    await sleep(400);
    await shot('admin-introduction-detail');

    await go('/admin/membership');
    await shot('admin-membership');
    await go('/admin/payments');
    await shot('admin-payments');
    await go('/admin/payments?tab=purchases');
    await shot('admin-purchases');
    await go('/admin/referrals');
    await shot('admin-referrals');
    await go('/admin/counseling');
    await shot('admin-counseling');
    await go('/admin/notification-templates');
    await shot('admin-notification-templates');

    await go('/admin/settings');
    await shot('admin-settings');
    await go('/admin/roles');
    await shot('admin-roles');
    await go('/admin/audit');
    await shot('admin-audit');
    await mobileShot('/admin', 'admin-dashboard-mobile');

    // ── Phase 7: dashboards, moderation, legal versions, providers, account closing ──
    page.on('dialog', (d) => d.accept());
    const clickText = async (selector, text) => {
        const ok = await page.evaluate((s, t) => {
            const el = [...document.querySelectorAll(s)].find((e) => e.innerText.trim().includes(t));
            if (el) el.setAttribute('data-smoke', 'target');
            return !!el;
        }, selector, text);
        if (!ok) throw new Error(`No ${selector} with text "${text}"`);
        await livewire('[data-smoke="target"]');
        await page.evaluate(() => document.querySelectorAll('[data-smoke]').forEach((e) => e.removeAttribute('data-smoke')));
    };

    await go('/admin?days=90');
    await expectText('نرخ پذیرش', 'admin-dashboard-90d');
    await shot('admin-dashboard-90d');

    await go('/admin/users?q=demo05');
    const demoUrl = await page.evaluate(() => [...document.querySelectorAll('a[href*="/admin/users/"]')].map((a) => a.href)[0]);
    await page.goto(demoUrl, { waitUntil: 'networkidle0' });
    await clickText('button', 'ثبت اخطار');
    await page.type('#f-warnMessage', 'لطفاً در گفت‌وگوها ادب و احترام را رعایت کنید؛ تکرار به محدودیت حساب می‌رسد.');
    await livewire('button[form="warn-form"]');
    await expectText('اخطار ثبت شد', 'admin-warned');
    await clickText('button', 'اعمال محدودیت');
    await page.click('input[value="messaging"]');
    await page.type('#f-restrictReason', 'بررسی آزمایشی');
    await livewire('button[form="restrict-form"]');
    await expectText('محدودیت اعمال شد', 'admin-restricted');
    await shot('admin-user-moderation');
    await clickText('button', 'برداشتن');
    await expectText('محدودیت برداشته شد', 'admin-restriction-lifted');

    await go('/admin/legal');
    await clickText('button', 'نسخه تازه');
    await expectText('پیش‌نویس نسخه تازه', 'admin-legal-draft');
    await shot('admin-legal-draft');
    await clickText('button', 'حذف پیش‌نویس');
    await expectText('پیش‌نویس حذف شد', 'admin-legal-discarded');

    await go('/admin/providers');
    await expectText('تأیید دوباره رمز عبور', 'admin-providers-confirm');
    await shot('admin-password-confirm');
    await page.type('#confirm-password', 'zaryab1404');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type="submit"]')]);
    await expectText('سرویس پیامک', 'admin-providers');
    await shot('admin-providers');

    // The warned member sees the warning, acknowledges it, and finds the account-closing options.
    const ctx = await browser.createBrowserContext();
    const memberPage = await ctx.newPage();
    memberPage.on('pageerror', (e) => problems.push(`pageerror (member): ${e}`));
    memberPage.on('console', (m) => { if (m.type() === 'error') problems.push(`console (member): ${m.text()}`); });
    await memberPage.setViewport({ width: 1280, height: 900 });
    await memberPage.goto(base + '/login', { waitUntil: 'networkidle0' });
    await memberPage.type('#f-login', 'demo05');
    await memberPage.type('#f-password', 'zaryab1404');
    await Promise.all([memberPage.waitForNavigation({ waitUntil: 'networkidle0' }), memberPage.click('button[type="submit"]')]);
    const memberText = await memberPage.evaluate(() => document.body.innerText);
    if (!memberText.includes('ادب و احترام')) problems.push('member-dashboard: warning not shown');
    if (!memberText.includes('اعتبار معرفی قابل استفاده')) problems.push('member-dashboard: summary not shown');
    step++;
    await memberPage.setViewport({ width: 1280, height: await memberPage.evaluate(() => document.documentElement.scrollHeight) });
    await memberPage.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-member-dashboard-warning.png`) });
    console.log(`✓ ${step} member-dashboard-warning`);
    await Promise.all([memberPage.waitForNavigation({ waitUntil: 'networkidle0' }), memberPage.click('form[action*="/acknowledge"] button')]);
    if ((await memberPage.evaluate(() => document.body.innerText)).includes('ادب و احترام')) problems.push('member-dashboard: warning still shown after acknowledging');
    await memberPage.setViewport({ width: 1280, height: 900 });
    await memberPage.goto(base + '/account/security', { waitUntil: 'networkidle0' });
    if (!(await memberPage.evaluate(() => document.body.innerText)).includes('غیرفعال‌سازی یا حذف حساب')) problems.push('account-security: closing section missing');
    step++;
    await memberPage.setViewport({ width: 1280, height: await memberPage.evaluate(() => document.documentElement.scrollHeight) });
    await memberPage.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-member-account-closing.png`) });
    console.log(`✓ ${step} member-account-closing`);
    // Mobile menu on a landscape phone: limited to the screen under the bar, «خروج» reachable.
    await memberPage.setViewport({ width: 844, height: 390, isMobile: true, hasTouch: true });
    await memberPage.goto(base + '/dashboard', { waitUntil: 'networkidle0' });
    await memberPage.click('button[aria-label="منو"]');
    await sleep(400);
    {
        const menu = await memberPage.evaluate(() => {
            const nav = document.querySelector('nav[aria-label="منوی موبایل"]');
            const fits = nav.getBoundingClientRect().bottom <= innerHeight + 0.5;
            nav.scrollTop = nav.scrollHeight;
            const out = nav.querySelector('form[action*="logout"] button').getBoundingClientRect();
            return { fits, scrolls: nav.scrollHeight > nav.clientHeight, logoutVisible: out.top >= 0 && out.bottom <= innerHeight + 0.5 };
        });
        if (!menu.fits || !menu.logoutVisible) problems.push(`mobile menu (landscape): ${JSON.stringify(menu)}`);
        step++;
        await memberPage.screenshot({ path: path.join(outDir, `${String(step).padStart(2, '0')}-member-menu-landscape.png`) });
        console.log(`✓ ${step} member-menu-landscape`);
    }
    await ctx.close();

    await browser.close();

    if (problems.length) {
        console.error('\nProblems:\n- ' + problems.join('\n- '));
        process.exit(1);
    }
    console.log(`\nAll ${step} steps passed. Screenshots in ${outDir}`);
})().catch((e) => { console.error(e); process.exit(1); });
