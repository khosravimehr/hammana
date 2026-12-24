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
            await page.goto('http://127.0.0.1:8096/', { waitUntil: 'networkidle2' });
            const headline = await page.$eval('main h1', el => el.textContent.trim());
            assert.ok(headline);
            const slogan = await page.$eval('footer p', el => el.textContent.trim());
            if (slogan) assert.equal(headline, slogan);
            const content = await page.$eval('main', el => el.innerText);
            assert.match(content, /دیدگاه مشترک در انتخاب همسر/);
            assert.doesNotMatch(content, /یک پرسش برای شروع گفت‌وگو/);
            await page.click('details summary');
            assert.ok(await page.$('details[open]'));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            console.log('Home page passed at', width);
        }
    } finally {
        await browser.close();
    }
})();
