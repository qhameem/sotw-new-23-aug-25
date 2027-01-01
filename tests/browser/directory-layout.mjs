import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import puppeteer from 'puppeteer';

const origin = process.env.DIRECTORY_TEST_URL ?? 'https://software-on-the-web-lara-new.test';
const chrome = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const browser = await puppeteer.launch({
    executablePath: existsSync(chrome) ? chrome : undefined,
    acceptInsecureCerts: new URL(origin).hostname === '127.0.0.1',
});

try {
    const page = await browser.newPage();
    const paths = ['/', '/categories', '/products', '/stats', '/newsletter', '/newsletter/archive',
        '/alternatives', '/blog', '/pricing', '/about', '/add-product', ...process.argv.slice(2)];
    for (const path of paths) {
        const response = await page.goto(new URL(path, origin).href, { waitUntil: 'load' });
        assert.ok(response.ok(), path + ' returned ' + response.status());
        await page.waitForSelector('main h1', { visible: true });
        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewport({ width, height: 900 });
            const result = await page.evaluate(() => {
                const bounds = selector => document.querySelector(selector)?.getBoundingClientRect();
                const header = bounds('.weekly-header .weekly-wrap');
                const main = bounds('.weekly-layout > main');
                const side = bounds('.weekly-layout > aside');
                const headings = [...document.querySelectorAll('main h1')].filter(el => el.offsetWidth);
                return {
                    overflow: document.documentElement.scrollWidth - innerWidth,
                    left: main.left - header.left,
                    right: (side ?? main).right - header.right,
                    formWidth: bounds('#field-link')?.width,
                    mainWidth: main.width,
                    gap: side && innerWidth >= 1024 ? side.left - main.right : null,
                    sidebar: side && innerWidth >= 1024 ? side.width : null,
                    headings: headings.length,
                    title: headings[0].getBoundingClientRect().left - header.left,
                    size: getComputedStyle(headings[0]).fontSize,
                };
            });
            const context = JSON.stringify({ path, width, result });
            assert.ok(result.overflow <= 0 && result.left === 0 && result.right === 0, context);
            if (result.sidebar !== null) assert.ok(result.gap === 40 && result.sidebar === 320, context);
            assert.equal(result.headings, 1, context);
            if (path === '/add-product') assert.equal(result.formWidth, result.mainWidth, context);
            if (!path.startsWith('/product/')) assert.equal(result.title, 0, context);
            assert.equal(result.size, width <= 480 ? '19px' : width <= 900 ? '20px' : '24px', context);
        }
        console.log('Passed', path);
    }
} finally {
    await browser.close();
}
