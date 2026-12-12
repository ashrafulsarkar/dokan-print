import { createRequire } from 'node:module';
import { PDFDocument } from 'pdf-lib';

const require = createRequire(import.meta.url);
export const { chromium, devices } = require('playwright');
export const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';

export function reporter() {
    const results = [];

    return {
        step: (name, ok, detail = '') => {
            results.push({ name, ok });
            console.log(
                `${ok ? '✓' : '✗'} ${name}${detail ? ` — ${detail}` : ''}`,
            );
        },
        finish: () => {
            const failed = results.filter((r) => !r.ok).length;
            console.log(
                `\n${results.length - failed}/${results.length} checks passed`,
            );
            process.exitCode = failed ? 1 : 0;
        },
    };
}

export async function makePdf(pages) {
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
export async function makePhoto(page) {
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
        for (const [x, y] of [
            [650, 840],
            [850, 840],
        ]) {
            g.beginPath();
            g.ellipse(x, y, 30, 18, 0, 0, Math.PI * 2);
            g.fill();
        }
        g.fillRect(690, 1080, 120, 18);

        return c.toDataURL('image/jpeg', 0.9);
    });

    return Buffer.from(dataUrl.split(',')[1], 'base64');
}

export const asciiDigits = (s) =>
    s.replace(/[০-৯]/g, (d) => String('০১২৩৪৫৬৭৮৯'.indexOf(d)));

/** Customer sends one photo and one PDF; returns the token (ASCII digits) and status URL. */
export async function customerOrder(browser, { throttle = 1 } = {}) {
    const context = await browser.newContext({
        ...devices['Pixel 5'],
        locale: 'bn-BD',
    });
    const page = await context.newPage();
    if (throttle > 1) {
        const cdp = await context.newCDPSession(page);
        await cdp.send('Emulation.setCPUThrottlingRate', { rate: throttle });
    }
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));

    await page.goto(`${BASE}/s/demo`);
    await page.locator('[data-test="pick-photo"]').waitFor();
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
        .waitFor({ timeout: 15_000 });
    const uploadedMs = Date.now() - started;
    const itemsText = await page.locator('[data-test="items"]').innerText();
    await page.click('[data-test="submit"]');
    await page
        .locator('[data-test="done"] [data-test="token"]')
        .waitFor({ timeout: 15_000 });
    const totalMs = Date.now() - started;
    const token = asciiDigits(
        (await page.locator('[data-test="token"]').innerText()).trim(),
    );
    const statusUrl = await page
        .locator('a:has-text("অবস্থা দেখুন")')
        .getAttribute('href');

    return {
        page,
        context,
        token,
        statusUrl,
        uploadedMs,
        totalMs,
        itemsText,
        errors,
    };
}

export async function shopLogin(browser) {
    const page = await (
        await browser.newContext({ viewport: { width: 1400, height: 900 } })
    ).newPage();
    // Login allows 5 tries a minute; when the suites run back to back, wait it out once.
    for (let attempt = 0; attempt < 2; attempt++) {
        await page.goto(`${BASE}/login`);
        await page.fill('input[type=email]', 'owner@dokanprint.test');
        await page.fill('input[type=password]', 'password');
        await page.click('button[type=submit]');
        try {
            await page.waitForURL('**/dashboard', { timeout: 15_000 });

            return page;
        } catch (e) {
            if (attempt === 1) {
                throw e;
            }
            await page.waitForTimeout(61_000);
        }
    }

    return page;
}
