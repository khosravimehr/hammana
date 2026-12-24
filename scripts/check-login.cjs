const assert = require('node:assert/strict');
const path = require('node:path');
const puppeteer = require(process.env.PUPPETEER_CORE || path.join(process.env.USERPROFILE, 'cms/node_modules/puppeteer-core'));

(async () => {
    const browser = await puppeteer.launch({
        executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe',
        headless: true,
    });
    try {
        const page = await browser.newPage();
        for (const width of [390, 1280]) {
            await page.setViewport({ width, height: 820 });
            await page.goto('http://127.0.0.1:8096/login', { waitUntil: 'networkidle2' });
            assert.equal(await page.$eval('#f-login', field => field.type), 'tel');
            const text = await page.evaluate(() => document.body.innerText);
            assert.match(await page.title(), /هم‌مانا/);
            assert.match(text, /هم‌مانا/);
            assert.doesNotMatch(text, /زریاب/);
            assert.match(text, /شماره موبایل/);
            assert.doesNotMatch(text, /نام کاربری/);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            console.log('Login page passed at', width);
        }
    } finally {
        await browser.close();
    }
})();
