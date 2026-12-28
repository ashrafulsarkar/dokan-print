/**
 * Support tickets end to end: the shop reports a problem with a picture from the button at the
 * bottom right (on a phone), the super admin answers in the same ticket, the shop sees the
 * number on the button, reads the answer and marks it solved.
 *
 * Needs the app running with the demo seed: node tests/e2e/support-flow.mjs
 */
import {
    BASE,
    asciiDigits,
    chromium,
    reporter,
    shopLogin,
} from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const errors = [];
const shots = process.env.SHOTS_DIR;
const shot = (page, name) =>
    shots ? page.screenshot({ path: `${shots}/${name}.png` }) : null;

try {
    const shop = await shopLogin(browser);
    shop.on('pageerror', (e) => errors.push(`shop: ${e.message}`));
    await shop.setViewportSize({ width: 360, height: 740 });
    await shop.goto(`${BASE}/dashboard/history`);
    await shop.click('[data-test="support-button"]');
    await shop.click('[data-test="support-category-printing"]');
    const text = `ছবির প্রিন্ট অর্ধেক আসছে ${Date.now()}`;
    await shop.fill('[data-test="support-body"]', `${text}\nডকুমেন্ট ঠিক আছে`);
    // Bigger than the server takes: the page has to shrink it first.
    const png = await shop.evaluate(async () => {
        const c = document.createElement('canvas');
        c.width = 4000;
        c.height = 3000;
        const g = c.getContext('2d');
        g.fillStyle = '#0f766e';
        g.fillRect(200, 200, 3000, 2000);

        return c.toDataURL('image/png').split(',')[1];
    });
    await shop.setInputFiles('[data-test="support-image"]', {
        name: 'screen.png',
        mimeType: 'image/png',
        buffer: Buffer.from(png, 'base64'),
    });
    await shop.waitForSelector('[data-test="support-preview"]');
    await shot(shop, 'support-form');
    await shop.click('[data-test="support-send"]');
    await shop.waitForURL(/\/dashboard\/support\/\d+$/);
    const width = await shop.evaluate(async () => {
        const img = document.querySelector('[data-test="ticket-message"] img');
        img.loading = 'eager';
        await img.decode();

        return img.naturalWidth;
    });
    step('shop sends a ticket with a picture from the button', width === 2000);
    step(
        'the ticket fits a 360px phone',
        await shop.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    );
    await shop.fill('[data-test="ticket-reply"]', 'আরেকটা কথা');
    await shop.click('[data-test="ticket-send"]');
    await shop.waitForFunction(
        () =>
            document.querySelectorAll('[data-test="ticket-message"]').length ===
            2,
    );
    step('shop writes again in the same ticket', true);
    const id = shop.url().split('/').pop();
    await shot(shop, 'support-ticket');

    const admin = await (
        await browser.newContext({ viewport: { width: 1400, height: 900 } })
    ).newPage();
    admin.on('pageerror', (e) => errors.push(`admin: ${e.message}`));
    await admin.goto(`${BASE}/login`);
    await admin.fill('input[type=email]', 'admin@dokanprint.test');
    await admin.fill('input[type=password]', 'password');
    await admin.click('button[type=submit]');
    await admin.waitForURL(/\/admin$/);
    const waiting = await admin.innerText('[data-test="support-waiting"]');
    await shot(admin, 'support-admin-button');
    await admin.click('[data-test="support-button"]');
    await admin.click(`[data-test="ticket-${id}"]`);
    const details = await admin.innerText('[data-test="ticket-details"]');
    step(
        'super admin sees the number, the ticket and the page it came from',
        Number(asciiDigits(waiting)) >= 1 &&
            details.includes('/dashboard/history'),
    );
    await admin.fill('[data-test="ticket-reply"]', 'কাগজ 4R সিলেক্ট করুন।');
    await admin.click('[data-test="ticket-send"]');
    await admin.waitForFunction(
        () =>
            document.querySelectorAll('[data-test="ticket-message"]').length ===
            3,
    );
    step(
        'the answer is in the same ticket',
        (await admin.inputValue('[data-test="ticket-reply"]')) === '',
    );
    await shot(admin, 'support-admin-ticket');

    await shop.goto(`${BASE}/dashboard/history`);
    const unread = await shop.innerText('[data-test="support-waiting"]');
    await shot(shop, 'support-waiting');
    await shop.click('[data-test="support-button"]');
    await shop.click(`[data-test="ticket-${id}"]`);
    await shop.waitForSelector('text=কাগজ 4R সিলেক্ট করুন।');
    step('shop sees and reads the answer', asciiDigits(unread) === '1');
    await shop.click('[data-test="ticket-close"]');
    await shop.waitForSelector('[data-test="ticket-close"]', {
        state: 'detached',
    });
    step('shop marks it solved', true);
    step('no JS errors', errors.length === 0, errors.join('; '));
} finally {
    await browser.close();
}

finish();
