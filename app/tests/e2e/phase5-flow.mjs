/**
 * Phase 5 end-to-end (§17): the admin moves the demo shop to Business; the owner adds two
 * counters and a brand colour; a customer at 360px sees the counter picker and the brand,
 * builds a CV, previews it and sends it; the order reaches the board. The shop also makes
 * a CV at the counter. SMS has no gateway key here, so it stays hidden. Last, the owner's
 * app: manifest, service worker and the offline page.
 *
 * Needs the app running with the demo seed: node tests/e2e/phase5-flow.mjs
 */
import { BASE, chromium, devices, reporter, shopLogin } from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const errors = [];
const BRAND = '#7c3aed';

try {
    // --- admin: Business plan for the demo shop --------------------------------------
    const ap = await (
        await browser.newContext({ viewport: { width: 1400, height: 900 } })
    ).newPage();
    ap.on('pageerror', (e) => errors.push(`admin: ${e.message}`));
    await ap.goto(`${BASE}/login`);
    await ap.fill('input[type=email]', 'admin@dokanprint.test');
    await ap.fill('input[type=password]', 'password');
    await ap.click('button[type=submit]');
    await ap.waitForLoadState('networkidle');
    await ap.goto(`${BASE}/admin/shops?q=demo`);
    await ap.locator('a[href*="/admin/shops/"]').first().click();
    await ap.waitForLoadState('networkidle');
    const planForm = ap
        .locator('form', { has: ap.locator('input[type=date]') })
        .first();
    await planForm.locator('select').first().selectOption({ index: 2 });
    const until = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
    await planForm.locator('input[type=date]').fill(until);
    await planForm.locator('button[type=submit]').click();
    await ap.waitForLoadState('networkidle');
    await ap.reload();
    step(
        'admin puts the demo shop on Business',
        /Business|বিজনেস/.test(await ap.locator('main').innerText()),
    );

    // --- owner: two counters, a brand colour ------------------------------------------
    const shop = await shopLogin(browser);
    shop.on('pageerror', (e) => errors.push(`shop: ${e.message}`));
    shop.on('dialog', (d) => d.accept());

    await shop.goto(`${BASE}/dashboard/shop/counters`);
    const existing = await shop.locator('[data-test="counter-row"]').count();
    for (const name of ['কাউন্টার ১', 'কাউন্টার ২'].slice(existing)) {
        await shop.fill('[data-test="counter-name"]', name);
        await shop.locator('form button[type=submit]').first().click();
        await shop.waitForLoadState('networkidle');
    }
    await shop.reload();
    step(
        'owner adds two counters, each with a QR',
        (await shop.locator('[data-test="counter-row"] svg').count()) >= 2,
    );

    await shop.goto(`${BASE}/dashboard/shop/profile`);
    await shop.locator('[data-test="brand-color"]').fill(BRAND);
    await shop.click('button[type=submit]');
    await shop.waitForLoadState('networkidle');
    await shop.reload();
    step(
        'owner saves a brand colour',
        (await shop.inputValue('[data-test="brand-color"]')) === BRAND,
    );

    await shop.goto(`${BASE}/dashboard/shop/channels`);
    step(
        'SMS waits for the platform gateway key',
        (await shop.locator('[data-test="sms-toggle"]').count()) === 0 &&
            (await shop.locator('main').innerText()).includes('SMS'),
    );

    // --- customer at 360px: counters, brand, CV --------------------------------------
    const ctx = await browser.newContext({
        ...devices['Galaxy S9+'],
        viewport: { width: 360, height: 740 },
        locale: 'bn-BD',
    });
    const cust = await ctx.newPage();
    cust.on('pageerror', (e) => errors.push(`customer: ${e.message}`));
    await cust.goto(`${BASE}/s/demo`);
    await cust.locator('[data-test="pick-photo"]').waitFor();
    step(
        'upload page offers both counters',
        (await cust.locator('[data-test="counter-pick"] button').count()) >= 2,
    );
    step(
        'no SMS box without a gateway',
        (await cust.locator('[data-test="want-sms"]').count()) === 0,
    );
    const teal = await cust.evaluate(() => {
        const el = document.querySelector('[style*="--color-teal-700"]');

        return el
            ? getComputedStyle(el).getPropertyValue('--color-teal-700').trim()
            : '';
    });
    step('page wears the shop colour', teal.toLowerCase() === BRAND, teal);
    const width = await cust.evaluate(
        () => document.documentElement.scrollWidth,
    );
    step('upload page fits 360px', width <= 360, `${width}px`);

    await cust.click('[data-test="cv-link"] a, a[data-test="cv-link"]');
    await cust.locator('[data-test="cv-name"]').waitFor();
    await cust.fill('[data-test="cv-name"]', 'করিম উদ্দিন');
    await cust.locator('[data-test="cv-exam"]').first().fill('এসএসসি');
    await cust.click('[data-test="cv-template-classic"]');
    const cvWidth = await cust.evaluate(
        () => document.documentElement.scrollWidth,
    );
    step('CV builder fits 360px', cvWidth <= 360, `${cvWidth}px`);

    // Headless Chromium downloads a PDF tab instead of showing it, so check the response.
    const [previewRes] = await Promise.all([
        cust.waitForResponse((r) => r.url().includes('/cv/preview'), {
            timeout: 20_000,
        }),
        cust.click('[data-test="cv-preview"]'),
    ]);
    step(
        'preview returns the PDF',
        previewRes.status() === 200 &&
            (previewRes.headers()['content-type'] ?? '').includes(
                'application/pdf',
            ),
    );

    await cust.click('[data-test="cv-send"]');
    await cust.waitForURL('**/o/**', { timeout: 20_000 });
    step('sending the CV opens its status page', true);

    await shop.goto(`${BASE}/dashboard`);
    await shop
        .getByText('CV-', { exact: false })
        .first()
        .waitFor({ timeout: 15_000 })
        .then(
            () => step('CV order reaches the board', true),
            () => step('CV order reaches the board', false),
        );

    // --- shop makes a CV at the counter -----------------------------------------------
    await shop.goto(`${BASE}/dashboard/cv`);
    await shop.fill('[data-test="cv-name"]', 'Rahima Akter');
    await shop.click('[data-test="cv-template-modern"]');
    await shop.click('[data-test="cv-send"]');
    await shop.waitForURL('**/dashboard', { timeout: 20_000 });
    await shop.waitForLoadState('networkidle');
    step(
        'counter CV lands on the board',
        (await shop.getByText('CV-Rahima', { exact: false }).count()) > 0,
    );

    // --- owner app (PWA) ---------------------------------------------------------------
    const manifest = await (
        await shop.request.get(`${BASE}/manifest.webmanifest`)
    ).json();
    step(
        'manifest is installable',
        manifest.display === 'standalone' && manifest.icons.length >= 3,
    );
    const ready = await shop.evaluate(() =>
        Promise.race([
            navigator.serviceWorker.ready.then(() => true),
            new Promise((r) => setTimeout(() => r(false), 10_000)),
        ]),
    );
    step('service worker is active on the dashboard', ready);
    await shop.waitForTimeout(500);
    await shop.context().setOffline(true);
    await shop.goto(`${BASE}/dashboard/history`).catch(() => {});
    const offline = await shop
        .locator('body')
        .innerText()
        .catch(() => '');
    step(
        'offline: the app shows its offline page',
        offline.includes('ইন্টারনেট নেই') || offline.includes('No internet'),
        offline.slice(0, 80),
    );
    await shop.context().setOffline(false);
} catch (e) {
    step('no crash', false, e.message);
} finally {
    step('no JS errors', errors.length === 0, errors.join(' | '));
    await browser.close();
    finish();
}
