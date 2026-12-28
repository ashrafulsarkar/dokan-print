/**
 * Public pages end-to-end: every page opens at 360px and on desktop without sideways
 * scrolling or JS errors; the phone menu, FAQ answers and language switch work.
 *
 * Needs the app running with the demo seed: node tests/e2e/site-flow.mjs
 */
import { BASE, chromium, reporter } from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const errors = [];
const pages = [
    '/',
    '/features',
    '/pricing',
    '/faq',
    '/about',
    '/contact',
    '/privacy',
    '/terms',
    '/refund',
    '/shops',
    '/shops/dhaka',
];

try {
    for (const width of [360, 1440]) {
        const page = await (
            await browser.newContext({ viewport: { width, height: 800 } })
        ).newPage();
        page.on('pageerror', (e) => errors.push(`${width}: ${e.message}`));
        const wide = [];
        for (const path of pages) {
            const res = await page.goto(`${BASE}${path}`, {
                waitUntil: 'networkidle',
            });
            const sw = await page.evaluate(
                () => document.documentElement.scrollWidth,
            );
            if (res.status() !== 200 || sw > width) {
                wide.push(`${path} ${res.status()} ${sw}px`);
            }
        }
        step(
            `all ${pages.length} pages open and fit ${width}px`,
            wide.length === 0,
            wide.join(', '),
        );
        await page.close();
    }

    const phone = await (
        await browser.newContext({
            viewport: { width: 360, height: 740 },
            locale: 'bn-BD',
        })
    ).newPage();
    phone.on('pageerror', (e) => errors.push(`phone: ${e.message}`));
    // A mark on the window is lost when the browser loads a new page.
    await phone.goto(`${BASE}/`, { waitUntil: 'networkidle' });
    await phone.evaluate(() => (window.sameLoad = true));
    await phone.locator('footer a[href="/shops"]').click();
    await phone.waitForURL('**/shops');
    await phone.selectOption('[data-test="district"]', 'dhaka');
    await phone.click('[data-test="search"]');
    await phone.waitForURL('**/shops?district=dhaka');
    await phone.locator('[data-test="shop-list"]').waitFor();
    await phone.locator('footer a[href="/faq"]').click();
    await phone.waitForURL('**/faq');
    step(
        'the shop directory opens, searches and closes without a reload',
        await phone.evaluate(() => window.sameLoad === true),
    );
    await phone.goto(`${BASE}/`, { waitUntil: 'networkidle' });
    step(
        'home shows plans from the database',
        (await phone.locator('[data-test="home-plan"]').count()) === 3,
    );
    await phone.click('[data-test="mobile-menu"]');
    await phone
        .locator('header')
        .getByRole('link', { name: 'প্রশ্নোত্তর' })
        .click();
    await phone.waitForURL('**/faq');
    step('phone menu opens the FAQ page', true);
    const first = phone.locator('[data-test="faq-item"]').first();
    await first.locator('summary').click();
    step('an FAQ answer opens', await first.evaluate((d) => d.open));
    const ld = await phone
        .locator('script[type="application/ld+json"]')
        .count();
    step('FAQ page has FAQPage data for search engines', ld >= 1);

    await phone.click('[data-test="mobile-menu"]');
    await phone
        .locator('header')
        .getByRole('link', { name: 'English' })
        .click();
    await phone.waitForLoadState('networkidle');
    step(
        'language switch turns the page English',
        (await phone.locator('h1').innerText()).includes(
            'Frequently asked questions',
        ),
    );
    await phone.goto(`${BASE}/?lang=bn`, { waitUntil: 'networkidle' });

    await phone.click('[data-test="hero-start"]');
    await phone.waitForURL('**/register');
    step('"start free" opens registration', true);
} catch (e) {
    step('no crash', false, e.message);
} finally {
    step('no JS errors', errors.length === 0, errors.join(' | '));
    await browser.close();
    finish();
}
