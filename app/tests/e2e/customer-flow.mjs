/**
 * Customer flow on a slow phone (§18-5): Pixel 5 emulation, 4× CPU throttling, photo +
 * PDF upload, token shown in < 15 s, status page live, order visible on the shop board.
 *
 * Needs the app with the demo seed:  php artisan migrate:fresh --seed && php artisan serve
 * Run:  node tests/e2e/customer-flow.mjs   (BASE_URL defaults to http://127.0.0.1:8000)
 */
import { chromium, customerOrder, reporter, shopLogin } from './helpers.mjs';

const LIMIT_MS = 15_000;
const { step, finish } = reporter();
const browser = await chromium.launch();

try {
    const c = await customerOrder(browser, { throttle: 4 });
    step('both files uploaded', true, `${c.uploadedMs} ms`);
    step('PDF page count read in the browser', c.itemsText.includes('৩'));
    step(
        `token shown in < ${LIMIT_MS / 1000} s with 4× CPU throttle`,
        c.totalMs < LIMIT_MS,
        `${c.totalMs} ms, token ${c.token}`,
    );

    await c.page.goto(c.statusUrl);
    await c.page.locator('[data-test="current-stage"]').waitFor();
    step(
        'status page shows the current stage',
        true,
        (
            await c.page.locator('[data-test="current-stage"]').innerText()
        ).trim(),
    );
    step(
        'no JavaScript errors on the customer side',
        c.errors.length === 0,
        c.errors.join('; '),
    );

    const shop = await shopLogin(browser);
    const card = await shop
        .locator(`[data-test="order-${c.token}"]`)
        .innerText();
    step(
        'order appears in the "নতুন" column',
        (await shop.locator('[data-test="column-new"]').innerText()).includes(
            card.split('\n')[0],
        ),
    );
    // The photo arrives untouched; the shop's browser processes it on the open board.
    const processed = await shop
        .locator(`[data-test="order-${c.token}"]`)
        .filter({ hasNotText: 'অটো ঠিক করা হচ্ছে' })
        .waitFor({ timeout: 120_000 })
        .then(
            () => true,
            () => false,
        );
    step("photo processed by the shop's browser", processed);
    if (process.env.SCREENSHOT_DIR) {
        await shop.screenshot({
            path: `${process.env.SCREENSHOT_DIR}/board.png`,
            fullPage: true,
        });
        await c.page.screenshot({
            path: `${process.env.SCREENSHOT_DIR}/status.png`,
        });
    }
} catch (e) {
    step('flow finished', false, e.message);
} finally {
    await browser.close();
    finish();
}
