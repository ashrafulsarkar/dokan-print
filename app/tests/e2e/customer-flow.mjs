/**
 * End-to-end check of the customer flow on a slow phone (§18-5):
 *   Pixel 5 emulation, 4× CPU throttling, photo + PDF upload, token shown in < 15 s,
 *   status page live, order visible on the shop board.
 *
 * Needs a running app with the demo seed:  php artisan migrate:fresh --seed && php artisan serve
 * Run:  node tests/e2e/customer-flow.mjs   (BASE_URL defaults to http://127.0.0.1:8000)
 */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { PDFDocument } from 'pdf-lib';

const require = createRequire(import.meta.url);
const { chromium, devices } = require('playwright');

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
const LIMIT_MS = 15_000;
const results = [];

function step(name, ok, detail = '') {
    results.push({ name, ok, detail });
    console.log(`${ok ? '✓' : '✗'} ${name}${detail ? ` — ${detail}` : ''}`);
}

async function makePdf(pages) {
    const pdf = await PDFDocument.create();
    for (let i = 0; i < pages; i++) {
        pdf.addPage([595, 842]).drawText(`Page ${i + 1}`, {
            x: 50,
            y: 780,
            size: 24,
        });
    }

    return Buffer.from(await pdf.save());
}

/** A 1500×2000 "portrait" drawn in the browser (no binary fixtures in the repo). */
async function makePhoto(page) {
    const dataUrl = await page.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 1500;
        c.height = 2000;
        const g = c.getContext('2d');
        g.fillStyle = '#8a9bb0';
        g.fillRect(0, 0, 1500, 2000);
        g.fillStyle = '#2b2b2b';
        g.beginPath();
        g.ellipse(750, 1700, 520, 420, 0, 0, Math.PI * 2);
        g.fill();
        g.fillStyle = '#d7a77f';
        g.beginPath();
        g.ellipse(750, 900, 260, 340, 0, 0, Math.PI * 2);
        g.fill();
        g.fillStyle = '#222';
        [
            [650, 840],
            [850, 840],
        ].forEach(([x, y]) => {
            g.beginPath();
            g.ellipse(x, y, 30, 18, 0, 0, Math.PI * 2);
            g.fill();
        });
        g.fillRect(690, 1080, 120, 18);

        return c.toDataURL('image/jpeg', 0.9);
    });

    return Buffer.from(dataUrl.split(',')[1], 'base64');
}

const browser = await chromium.launch();

try {
    const context = await browser.newContext({
        ...devices['Pixel 5'],
        locale: 'bn-BD',
    });
    const page = await context.newPage();
    const cdp = await context.newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });

    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));

    await page.goto(`${BASE}/s/demo`);
    step(
        'customer page loads at 360–393 px width',
        await page.locator('[data-test="pick-photo"]').isVisible(),
    );

    const photo = await makePhoto(page);
    const pdf = await makePdf(3);
    const started = Date.now();

    const [photoChooser] = await Promise.all([
        page.waitForEvent('filechooser'),
        page.click('[data-test="pick-photo"]'),
    ]);
    await photoChooser.setFiles({
        name: 'me.jpg',
        mimeType: 'image/jpeg',
        buffer: photo,
    });

    const [docChooser] = await Promise.all([
        page.waitForEvent('filechooser'),
        page.click('[data-test="pick-document"]'),
    ]);
    await docChooser.setFiles({
        name: 'form.pdf',
        mimeType: 'application/pdf',
        buffer: pdf,
    });

    await page
        .locator('[data-test="item-done"]')
        .nth(1)
        .waitFor({ timeout: LIMIT_MS });
    const uploadedMs = Date.now() - started;
    step('photo processed + both files uploaded', true, `${uploadedMs} ms`);
    step(
        'PDF page count read in the browser',
        (await page.locator('[data-test="items"]').innerText()).includes('৩'),
    );

    await page.click('[data-test="submit"]');
    await page
        .locator('[data-test="done"] [data-test="token"]')
        .waitFor({ timeout: LIMIT_MS });
    const totalMs = Date.now() - started;
    const token = (
        await page.locator('[data-test="token"]').innerText()
    ).trim();
    step(
        `token shown in < ${LIMIT_MS / 1000} s with 4× CPU throttle`,
        totalMs < LIMIT_MS,
        `${totalMs} ms, token ${token}`,
    );

    await page.click('text=অবস্থা দেখুন');
    await page.locator('[data-test="current-stage"]').waitFor();
    step(
        'status page shows the current stage',
        true,
        (await page.locator('[data-test="current-stage"]').innerText()).trim(),
    );
    step(
        'no JavaScript errors on the customer side',
        errors.length === 0,
        errors.join('; '),
    );

    // Shop side: the order appears on the board.
    const shop = await (
        await browser.newContext({ viewport: { width: 1400, height: 900 } })
    ).newPage();
    await shop.goto(`${BASE}/login`);
    await shop.fill('input[type=email]', 'owner@dokanprint.test');
    await shop.fill('input[type=password]', 'password');
    await shop.click('button[type=submit]');
    await shop.waitForURL('**/dashboard');
    const board = await shop.locator('[data-test="column-new"]').innerText();
    step(
        'order appears in the "নতুন" column',
        board.includes(token),
        `token ${token}`,
    );
    const tokenNo = token.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
    const card = await shop.locator(`[data-test="order-${tokenNo}"]`).innerText();
    step(
        'photo arrived already processed on the phone (no dashboard fallback)',
        !card.includes('অটো ঠিক করা হচ্ছে'),
    );
    await shop.screenshot({
        path: process.env.SCREENSHOT ?? 'storage/app/e2e-board.png',
        fullPage: true,
    });
    await page.screenshot({
        path: (process.env.SCREENSHOT ?? 'storage/app/e2e-board.png').replace(
            'board',
            'status',
        ),
    });
} catch (e) {
    step('flow finished', false, e.message);
} finally {
    await browser.close();
}

const failed = results.filter((r) => !r.ok);
console.log(
    `\n${results.length - failed.length}/${results.length} checks passed`,
);
assert.equal(failed.length, 0);
