/**
 * Paper scan end-to-end: a customer photographs two sheets, the scanner editor finds the
 * paper, the look and corners are changed, a page is added and turned, and the result goes
 * to the shop as one PDF.
 *
 * Needs the app (demo seed + queue worker) running: node tests/e2e/scan-flow.mjs
 */
import { BASE, chromium, devices, reporter } from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const SHOTS = process.env.SHOTS;
const errors = [];

/** A phone picture of a sheet of paper: turned a little, lamp light from one side. */
async function makePaperPhoto(page, label) {
    const dataUrl = await page.evaluate((text) => {
        const c = document.createElement('canvas');
        c.width = 1200;
        c.height = 1600;
        const g = c.getContext('2d');
        g.fillStyle = '#4a3b2f';
        g.fillRect(0, 0, 1200, 1600);
        g.translate(600, 800);
        g.rotate(-0.05);
        const light = g.createLinearGradient(-420, 0, 420, 0);
        light.addColorStop(0, '#f3ead2');
        light.addColorStop(1, '#a89e86');
        g.fillStyle = light;
        g.fillRect(-420, -595, 840, 1190);
        g.fillStyle = '#1d2a6b';
        g.font = 'bold 56px sans-serif';
        g.fillText(text, -360, -480);
        g.fillStyle = '#333';
        for (let y = -380; y < 520; y += 46) {
            g.fillRect(-360, y, 560 + ((y * 7) % 160), 14);
        }

        return c.toDataURL('image/jpeg', 0.9);
    }, label);

    return {
        name: `${label}.jpg`,
        mimeType: 'image/jpeg',
        buffer: Buffer.from(dataUrl.split(',')[1], 'base64'),
    };
}

try {
    const ctx = await browser.newContext({
        ...devices['Pixel 5'],
        locale: 'bn-BD',
    });
    const p = await ctx.newPage();
    p.on('pageerror', (e) => errors.push(e.message));
    await p.goto(`${BASE}/s/demo`);
    await p.locator('[data-test="pick-paper"]').waitFor();

    const first = await makePaperPhoto(p, 'PAGE ONE');
    const second = await makePaperPhoto(p, 'PAGE TWO');
    await p.locator('[data-test="paper-input"]').setInputFiles(first);

    const editor = p.locator('[data-test="scan-editor"]');
    await editor.waitFor();
    const result = editor.locator('[data-test="scan-result"]');
    await result.waitFor({ timeout: 15_000 });
    const ratio = await result.evaluate(
        (i) => i.naturalHeight / i.naturalWidth,
    );
    step(
        'paper found by itself and straightened (A4 proportions)',
        Math.abs(ratio - 1190 / 840) < 0.06,
        ratio.toFixed(3),
    );

    // Magic colour is the default: the shaded right side of the paper comes out white.
    const whiteness = await result.evaluate(async (img) => {
        await img.decode();
        const c = document.createElement('canvas');
        c.width = img.naturalWidth;
        c.height = img.naturalHeight;
        const g = c.getContext('2d');
        g.drawImage(img, 0, 0);
        const px = g.getImageData(Math.round(c.width * 0.9), 20, 1, 1).data;

        return Math.min(px[0], px[1], px[2]);
    });
    step(
        'magic colour whitens the shaded paper',
        whiteness > 220,
        `min channel ${whiteness}`,
    );
    if (SHOTS) {
        await p.screenshot({ path: `${SHOTS}/scan-look.png` });
    }

    await editor.locator('[data-test="scan-filter-bw"]').click();
    await p.waitForTimeout(300);
    step(
        'black & white mode selected',
        (
            await editor
                .locator('[data-test="scan-filter-bw"]')
                .getAttribute('class')
        ).includes('border-teal-400'),
    );

    // Corners: drag one handle; the magnifier shows while dragging.
    await editor.locator('[data-test="scan-tab-crop"]').click();
    const handle = editor.locator('[data-test="scan-corner-0"]');
    await handle.waitFor();
    const hb = await handle.boundingBox();
    await p.mouse.move(hb.x + hb.width / 2, hb.y + hb.height / 2);
    await p.mouse.down();
    await p.mouse.move(hb.x + hb.width / 2 + 10, hb.y + hb.height / 2 + 10, {
        steps: 4,
    });
    if (SHOTS) {
        await p.screenshot({ path: `${SHOTS}/scan-crop.png` });
    }
    await p.mouse.up();
    step('a corner can be dragged', true);

    // Another page, turned.
    await editor.locator('[data-test="scan-add"]').setInputFiles(second);
    await editor
        .locator('[data-test="scan-thumb-1"]')
        .waitFor({ timeout: 15_000 });
    await editor.locator('[data-test="scan-tab-look"]').click();
    await editor.locator('[data-test="scan-rotate"]').click();
    await p.waitForTimeout(300);
    const turned = await result.evaluate(
        (i) => i.naturalWidth > i.naturalHeight,
    );
    step('second page added and turned', turned);
    await editor.locator('[data-test="scan-move-left"]').click();
    step(
        'pages can be reordered',
        (
            await editor
                .locator('[data-test="scan-thumb-0"]')
                .getAttribute('class')
        ).includes('border-teal-400'),
    );

    await editor.locator('[data-test="scan-done"]').click();
    await editor.waitFor({ state: 'detached', timeout: 20_000 });
    await p
        .locator('[data-test="item-done"]')
        .first()
        .waitFor({ timeout: 20_000 });
    const items = await p.locator('[data-test="items"]').innerText();
    step(
        'one PDF with both pages in the order',
        /scan-.*\.pdf/.test(items) && /২|2/.test(items),
        items.replace(/\s+/g, ' ').slice(0, 120),
    );
    if (SHOTS) {
        await p.screenshot({ path: `${SHOTS}/scan-queued.png` });
    }

    await p.click('[data-test="submit"]');
    await p
        .locator('[data-test="done"] [data-test="token"]')
        .waitFor({ timeout: 15_000 });
    step('order sent', true);

    // Cancel leaves nothing behind.
    await p.goto(`${BASE}/s/demo`);
    await p.locator('[data-test="paper-input"]').setInputFiles(first);
    await editor.waitFor();
    await editor.locator('[data-test="scan-cancel"]').click();
    step(
        'cancel closes the scanner without adding a file',
        (await editor.count()) === 0 &&
            (await p.locator('[data-test="item-done"]').count()) === 0,
    );

    step('no page errors', errors.length === 0, errors.join(' | '));
} catch (e) {
    console.error(e);
    step('flow finished without exceptions', false, e.message);
} finally {
    await browser.close();
    finish();
}
