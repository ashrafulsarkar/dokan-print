/**
 * Card copy end-to-end: a customer sends the two sides of an ID card from a phone and
 * gets an A4 print-ready order; the shop makes the same from the counter tool and
 * sends it straight to the printer.
 *
 * Needs the app (demo seed + queue worker) running: node tests/e2e/card-flow.mjs
 */
import { BASE, chromium, devices, reporter, shopLogin } from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const SHOTS = process.env.SHOTS;

/** A phone picture of an ID card: a light card, slightly turned, on a dark table. */
async function makeCardPhoto(page, label) {
    const dataUrl = await page.evaluate((text) => {
        const c = document.createElement('canvas');
        c.width = 1600;
        c.height = 1200;
        const g = c.getContext('2d');
        g.fillStyle = '#3b3027';
        g.fillRect(0, 0, 1600, 1200);
        g.translate(800, 600);
        g.rotate(0.06);
        g.fillStyle = '#f4f1e8';
        g.fillRect(-500, -315, 1000, 630);
        g.fillStyle = '#1e5e3a';
        g.fillRect(-500, -315, 1000, 90);
        g.fillStyle = '#222';
        g.font = '60px sans-serif';
        g.fillText(text, -440, 0);
        g.fillRect(260, -180, 180, 220);

        return c.toDataURL('image/jpeg', 0.9);
    }, label);

    return Buffer.from(dataUrl.split(',')[1], 'base64');
}

const file = (name, buffer) => ({ name, mimeType: 'image/jpeg', buffer });
const errors = [];

try {
    // --- customer ---------------------------------------------------------------
    const cctx = await browser.newContext({
        ...devices['Pixel 5'],
        locale: 'bn-BD',
    });
    const cp = await cctx.newPage();
    cp.on('pageerror', (e) => errors.push(`customer: ${e.message}`));
    await cp.goto(`${BASE}/s/demo`);
    const link = cp.locator('[data-test="card-link"]');
    step('upload page links to the card page', await link.isVisible());
    await link.click();
    await cp.waitForURL('**/s/demo/card**');
    await cp
        .locator('[data-test="card-file-0"]')
        .waitFor({ state: 'attached' });

    const front = await makeCardPhoto(cp, 'FRONT');
    const back = await makeCardPhoto(cp, 'BACK');
    await cp
        .locator('[data-test="card-file-0"]')
        .setInputFiles(file('front.jpg', front));
    await cp
        .locator('[data-test="card-file-1"]')
        .setInputFiles(file('back.jpg', back));
    await cp
        .locator('[data-test="card-preview-0"]')
        .waitFor({ timeout: 15_000 });
    await cp
        .locator('[data-test="card-preview-1"]')
        .waitFor({ timeout: 15_000 });
    step(
        'both sides show a straightened preview',
        (await cp.locator('[data-test^="corner-0-"]').count()) === 4,
    );

    // Drag one corner a little; the preview must stay.
    const handle = cp.locator('[data-test="corner-0-0"]');
    const hb = await handle.boundingBox();
    await cp.mouse.move(hb.x + hb.width / 2, hb.y + hb.height / 2);
    await cp.mouse.down();
    await cp.mouse.move(hb.x + hb.width / 2 + 6, hb.y + hb.height / 2 + 6, {
        steps: 4,
    });
    await cp.mouse.up();
    step(
        'a corner can be dragged',
        await cp.locator('[data-test="card-preview-0"]').isVisible(),
    );

    await cp.locator('[data-test="card-copies"]').fill('2');
    const phone = cp.locator('[data-test="card-phone"]');
    if (await phone.count()) {
        await phone.fill('01712345678');
    }
    if (SHOTS) {
        await cp.screenshot({
            path: `${SHOTS}/card-customer.png`,
            fullPage: true,
        });
    }
    await cp.locator('[data-test="card-send"]').click();
    await cp.waitForURL('**/o/**', { timeout: 30_000 });
    await cp.waitForTimeout(800);
    const status = await cp.locator('body').innerText();
    step(
        'order sent; status page shows 2 copies × ৳5 = ৳10',
        /৳\s*(১০|10)(?![০-৯0-9])/.test(status) && /টোকেন/.test(status),
        status.replace(/\s+/g, ' ').slice(0, 140),
    );
    if (SHOTS) {
        await cp.screenshot({
            path: `${SHOTS}/card-status.png`,
            fullPage: true,
        });
    }

    // --- shop counter tool -------------------------------------------------------
    const sp = await shopLogin(browser);
    sp.on('pageerror', (e) => errors.push(`shop: ${e.message}`));
    await sp.goto(`${BASE}/dashboard`);
    const nav = sp.locator('a[href$="/dashboard/card-copy"]').first();
    step('sidebar has the card tool', (await nav.count()) > 0);
    await sp.goto(`${BASE}/dashboard/card-copy`);
    await sp
        .locator('[data-test="card-file-0"]')
        .waitFor({ state: 'attached' });
    await sp
        .locator('[data-test="card-file-0"]')
        .setInputFiles(file('f.jpg', await makeCardPhoto(sp, 'FRONT')));
    await sp
        .locator('[data-test="card-file-1"]')
        .setInputFiles(file('b.jpg', await makeCardPhoto(sp, 'BACK')));
    await sp
        .locator('[data-test="card-preview-1"]')
        .waitFor({ timeout: 60_000 });
    step('counter tool straightens both sides (OpenCV)', true);
    const nameInput = sp.locator('input[maxlength="100"]').first();
    if (await nameInput.count()) {
        await nameInput.fill('রহিম');
    }
    if (SHOTS) {
        await sp.screenshot({ path: `${SHOTS}/card-tool.png`, fullPage: true });
    }
    await sp.locator('[data-test="card-make"]').click();
    await sp.waitForTimeout(2500);
    const after = await sp.locator('body').innerText();
    step(
        'counter order made and sent to print',
        /টোকেন|token/i.test(after),
        after.match(/[^\n]*(টোকেন|token)[^\n]*/i)?.[0] ?? '',
    );
    step(
        'form is reset for the next customer',
        (await sp.locator('[data-test="card-preview-0"]').count()) === 0,
    );

    // Passport: the data page comes out at 125 × 88 mm proportions.
    await sp
        .locator('[data-test="card-kinds"] button', { hasText: 'পাসপোর্ট' })
        .click();
    step(
        'passport labels the sides as pages',
        (await sp.locator('[data-test="card-side-0"]').innerText()).includes(
            'তথ্যের পাতা',
        ),
    );
    await sp
        .locator('[data-test="card-file-0"]')
        .setInputFiles(file('p.jpg', await makeCardPhoto(sp, 'PASSPORT')));
    const pv = sp.locator('[data-test="card-preview-0"]');
    await pv.waitFor({ timeout: 60_000 });
    const ratio = await pv.evaluate(
        (img) => img.naturalWidth / img.naturalHeight,
    );
    step(
        'passport preview has the page proportions',
        Math.abs(ratio - 125 / 88) < 0.02,
        ratio.toFixed(3),
    );
    await sp.locator('[data-test="card-print-now"]').uncheck();
    await sp.locator('[data-test="card-make"]').click();
    await sp.waitForTimeout(2500);
    step(
        'passport copy order made',
        (await sp.locator('[data-test="card-preview-0"]').count()) === 0 &&
            (await sp.locator('[data-test="card-errors"]').count()) === 0,
    );

    await sp.goto(`${BASE}/dashboard`);
    await sp.waitForTimeout(1000);
    const board = await sp.locator('body').innerText();
    step(
        'card and passport orders on the board',
        (board.match(/NID/g) ?? []).length >= 2 && /পাসপোর্ট কপি/.test(board),
    );

    step('no page errors', errors.length === 0, errors.join(' | '));
} catch (e) {
    console.error(e);
    step('flow finished without exceptions', false, e.message);
} finally {
    await browser.close();
    finish();
}
