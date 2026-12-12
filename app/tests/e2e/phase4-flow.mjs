/**
 * Phase 4 end-to-end (§17): the owner lists the shop in the directory and sets a bKash
 * number; the directory, area page, shop page and sitemap show it; a customer orders,
 * pays by bKash with a TrxID, the shop confirms it, and the status page turns "paid".
 * Telegram/WhatsApp have no credentials here, so their page shows the "not yet" notes.
 *
 * Needs the app running with the demo seed: node tests/e2e/phase4-flow.mjs
 */
import {
    BASE,
    asciiDigits,
    chromium,
    customerOrder,
    devices,
    reporter,
    shopLogin,
} from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const errors = [];

try {
    // --- owner: list the shop, set the bKash number -------------------------------
    const shop = await shopLogin(browser);
    shop.on('pageerror', (e) => errors.push(`shop: ${e.message}`));
    shop.on('dialog', (d) => d.accept());

    await shop.goto(`${BASE}/dashboard/shop/profile`);
    await shop.locator('[data-test="is-listed"]').check();
    await shop.click('button[type=submit]');
    await shop.waitForLoadState('networkidle');

    await shop.goto(`${BASE}/dashboard/shop/payments`);
    await shop.fill('#bkash-number', '01711000000');
    await shop.click('button[type=submit]');
    await shop.waitForLoadState('networkidle');
    await shop.reload();
    step(
        'owner saves a bKash number',
        (await shop.inputValue('#bkash-number')) === '01711000000',
    );

    await shop.goto(`${BASE}/dashboard/shop/channels`);
    const channels = await shop.locator('main').innerText();
    step(
        'channels page: Telegram and WhatsApp wait for configuration',
        channels.includes('Telegram') && channels.includes('Meta'),
    );

    // --- public directory at 360px -------------------------------------------------
    const pub = await (
        await browser.newContext({
            ...devices['Galaxy S9+'],
            viewport: { width: 360, height: 740 },
            locale: 'bn-BD',
        })
    ).newPage();
    pub.on('pageerror', (e) => errors.push(`directory: ${e.message}`));

    await pub.goto(`${BASE}/shops`);
    step(
        'directory shows the area once a shop there is listed',
        (await pub.content()).includes('/shops/brahmanbaria'),
    );
    await pub.goto(`${BASE}/shops/brahmanbaria`);
    step(
        'district page lists it',
        (await pub.content()).includes('/shop/demo'),
    );
    const res = await pub.goto(`${BASE}/shop/demo`);
    const html = await pub.content();
    step(
        'shop page has LocalBusiness data',
        res.status() === 200 && html.includes('"LocalBusiness"'),
    );
    const width = await pub.evaluate(
        () => document.documentElement.scrollWidth,
    );
    step('shop page fits 360px', width <= 360, `${width}px`);
    const sitemap = await (await pub.request.get(`${BASE}/sitemap.xml`)).text();
    step(
        'sitemap has the shop and its district',
        sitemap.includes('/shop/demo') &&
            sitemap.includes('/shops/brahmanbaria'),
    );

    // --- customer orders and pays with a TrxID -------------------------------------
    const order = await customerOrder(browser);
    errors.push(...order.errors);
    const cust = order.page;
    await cust.goto(order.statusUrl);
    const bkash = cust.locator('[data-test="bkash"]');
    await bkash.waitFor({ timeout: 10_000 }).catch(() => {});
    const offered = await bkash.isVisible();
    step('status page offers bKash', offered);

    if (offered) {
        step(
            'shows the shop number',
            asciiDigits(await bkash.innerText()).includes('01711000000'),
        );
        await cust.fill('[data-test="trx-id"]', 'BKX9E2E01A');
        await cust.fill('[data-test="trx-sender"]', '01812345678');
        await cust.click('[data-test="bkash"] button[type=submit]');
        await cust
            .locator('[data-test="bkash-pending"]')
            .waitFor({ timeout: 10_000 });
        step('TrxID waits for the shop', true);

        // --- shop confirms on the order card --------------------------------------
        await shop.goto(`${BASE}/dashboard`);
        const claim = shop.locator('[data-test="bkash-claim"]', {
            hasText: 'BKX9E2E01A',
        });
        await claim.waitFor({ timeout: 10_000 });
        step('order card shows the TrxID', true);
        await claim.locator('[data-test="bkash-confirm"]').click();
        await claim.waitFor({ state: 'detached', timeout: 10_000 });

        await cust
            .locator('[data-test="bkash-paid"]')
            .waitFor({ timeout: 15_000 })
            .then(
                () => step('customer sees "paid" live', true),
                () => step('customer sees "paid" live', false),
            );
    }
} catch (e) {
    step('no crash', false, e.message);
} finally {
    step('no JS errors', errors.length === 0, errors.join(' | '));
    await browser.close();
    finish();
}
