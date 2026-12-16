/**
 * Phase 2 end-to-end (§17): a customer keeps their photos; the shop merges two PDFs,
 * makes a card copy from a phone picture of a card, adds a manual service, puts the
 * order on credit and takes a payment; then reprints the kept photo from the dashboard
 * and the customer reprints it from the status page.
 *
 * Needs the app (demo seed + queue worker) running: node tests/e2e/phase2-flow.mjs
 */
import { execFileSync } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
    asciiDigits,
    BASE,
    chromium,
    devices,
    makePdf,
    makePhoto,
    reporter,
    shopLogin,
} from './helpers.mjs';

const AGENT = resolve(
    process.env.AGENT_BIN ?? '../agent/target/debug/dokanprint-agent',
);
const agentEnv = {
    ...process.env,
    DOKANPRINT_HOME: mkdtempSync(join(tmpdir(), 'dp-agent-')),
    NO_PROXY: '*',
    no_proxy: '*',
};
const agent = (...args) =>
    execFileSync(AGENT, args, { env: agentEnv, encoding: 'utf8' });
const { step, finish } = reporter();
const browser = await chromium.launch();
const PHONE = '01712345678';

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
    await cp.locator('[data-test="pick-photo"]').waitFor();
    const photo = await makePhoto(cp);
    const front = await makeCardPhoto(cp, 'FRONT');
    const back = await makeCardPhoto(cp, 'BACK');

    let chooser;
    [chooser] = await Promise.all([
        cp.waitForEvent('filechooser'),
        cp.click('[data-test="pick-photo"]'),
    ]);
    await chooser.setFiles({
        name: 'me.jpg',
        mimeType: 'image/jpeg',
        buffer: photo,
    });
    [chooser] = await Promise.all([
        cp.waitForEvent('filechooser'),
        cp.click('[data-test="pick-document"]'),
    ]);
    await chooser.setFiles([
        {
            name: 'a.pdf',
            mimeType: 'application/pdf',
            buffer: await makePdf(2),
        },
        {
            name: 'b.pdf',
            mimeType: 'application/pdf',
            buffer: await makePdf(3),
        },
        { name: 'front.jpg', mimeType: 'image/jpeg', buffer: front },
        { name: 'back.jpg', mimeType: 'image/jpeg', buffer: back },
    ]);
    await cp
        .locator('[data-test="item-done"]')
        .nth(4)
        .waitFor({ timeout: 30_000 });

    const more = cp.locator('button.underline').last();
    if (await more.isVisible()) {
        await more.click();
    }
    await cp.fill('input[type=tel]', PHONE);
    await cp.locator('input[type=checkbox].size-4').check();
    const keepText = await cp
        .locator('label:has(input[type=checkbox].size-4)')
        .innerText();
    step(
        'keep-photos checkbox names the days',
        /[০-৯0-9]+ দিন/.test(keepText),
        keepText.trim(),
    );
    await cp.click('[data-test="submit"]');
    await cp
        .locator('[data-test="done"] [data-test="token"]')
        .waitFor({ timeout: 15_000 });
    const token = asciiDigits(
        (await cp.locator('[data-test="token"]').innerText()).trim(),
    );
    const statusUrl = await cp
        .locator('a:has-text("অবস্থা দেখুন")')
        .getAttribute('href');
    step('customer order with kept photos', !!token, `token ${token}`);

    // --- shop -------------------------------------------------------------------
    const sp = await shopLogin(browser);
    sp.on('pageerror', (e) => errors.push(`dashboard: ${e.message}`));
    sp.on(
        'console',
        (m) => m.type() === 'warning' && console.log('  [console]', m.text()),
    );
    // The owner sets up a manual service first (§7.3).
    await sp.goto(`${BASE}/dashboard/shop/services`);
    await sp.fill('[data-test="service-name"]', 'অনলাইন আবেদন');
    await sp.fill('[data-test="service-form-price"]', '100');
    await sp.click('[data-test="service-form-save"]');
    await sp.waitForTimeout(800);
    step('owner adds a service', (await sp.content()).includes('অনলাইন আবেদন'));
    await sp.goto(`${BASE}/dashboard`);

    const card = sp.locator(`[data-test="order-${token}"]`);
    await card.waitFor({ timeout: 15_000 });
    step(
        '📁 kept-photos badge on the order',
        (await card.innerText()).includes('📁'),
    );

    const itemIds = async (re) => {
        const ids = [];
        for (const el of await card.locator('[data-test^="item-"]').all()) {
            const text = await el.innerText();
            const id = (await el.getAttribute('data-test')).replace(
                'item-',
                '',
            );
            if (re.test(text)) {
                ids.push(id);
            }
        }

        return ids;
    };

    // Merge the two PDFs.
    const pdfs = await itemIds(/\b[ab]\.pdf/);
    for (const id of pdfs) {
        await card.locator(`[data-test="pick-${id}"]`).check();
    }
    await card.locator('[data-test="file-tools"]').click();
    const tools = sp.locator('[data-test="tools-dialog"]');
    await tools.waitFor();
    await tools.locator('[data-test="tool-run"]').click();
    await tools
        .locator('[data-test="tool-result"]')
        .waitFor({ timeout: 20_000 });
    const resultText = await tools
        .locator('[data-test="tool-result"]')
        .innerText();
    await tools.locator('[data-test="tool-add"]').click();
    await tools.waitFor({ state: 'detached', timeout: 15_000 });
    await sp.waitForTimeout(500);
    const cardText = await card.innerText();
    step(
        'two PDFs merged into one 5-page PDF in the browser',
        /৫|5/.test(resultText) && /টোকেন-[০-৯]+\.pdf/.test(cardText),
        resultText.replace(/\s+/g, ' ').trim(),
    );

    // Card copy from the two card pictures.
    const cards = await itemIds(/front\.jpg|back\.jpg/);
    for (const id of cards) {
        await card.locator(`[data-test="pick-${id}"]`).check();
    }
    await card.locator('[data-test="card-copy"]').click();
    const nid = sp.locator('[data-test="card-dialog"]');
    await nid.waitFor();
    await nid
        .locator('[data-test="card-preview-1"]')
        .waitFor({ timeout: 30_000 })
        .catch(async (e) => {
            await sp.screenshot({ path: process.env.SHOT ?? '/tmp/nid.png' });
            throw e;
        });
    await nid.locator('[data-test="card-save"]').click();
    await nid.waitFor({ state: 'detached', timeout: 20_000 });
    await sp.waitForTimeout(500);
    const afterNid = await card.innerText();
    step(
        'card copy made (front + back on one A4)',
        /front\.jpg, back\.jpg/.test(afterNid) &&
            (await card.locator('[data-test^="undo-"]').count()) >= 2,
    );

    // Photo editor: mask brush (remove a patch of background), then save.
    const [photoId] = await itemIds(/me\.jpg|পাসপোর্ট|স্ট্যাম্প/);
    await card
        .locator(`[data-test="item-${photoId}"] button:has-text("এডিট")`)
        .click();
    const editor = sp.locator('[data-test="photo-editor"]');
    await editor.waitFor({ timeout: 15_000 });
    await editor.locator('[data-test="mask-brush"] button').nth(2).click();
    const box = await editor.locator('canvas').boundingBox();
    await sp.mouse.move(box.x + 20, box.y + 20);
    await sp.mouse.down();
    await sp.mouse.move(box.x + 120, box.y + 40, { steps: 8 });
    await sp.mouse.up();
    const [saveResp] = await Promise.all([
        sp.waitForResponse(
            (r) =>
                r.url().includes('/photo') && r.request().method() === 'POST',
        ),
        editor.locator('button.bg-slate-800').click(),
    ]);
    await editor.waitFor({ state: 'detached', timeout: 15_000 });
    // The edited mask is stored next to the automatic one (§6.3).
    const sentMask = execFileSync(
        'php',
        [
            'artisan',
            'tinker',
            '--execute',
            `echo App\\Models\\OrderItem::withoutGlobalScopes()->find(${Number(photoId)})?->edited_mask_path ? 'yes' : 'no';`,
        ],
        { encoding: 'utf8' },
    ).trim();
    step(
        'mask brush edit saved with the edited mask',
        saveResp.status() < 400 && sentMask.endsWith('yes'),
    );

    // Manual service.
    await card.locator('[data-test="add-service"]').selectOption({ index: 1 });
    const svc = sp.locator('[data-test="service-dialog"]');
    await svc.waitFor();
    const price = svc.locator('[data-test="service-price"]');
    if (await price.isVisible()) {
        await price.fill('100');
    }
    await svc.locator('[data-test="service-save"]').click();
    await svc.waitFor({ state: 'detached', timeout: 10_000 });
    await card.locator('[data-test="work-list"]').waitFor({ timeout: 10_000 });
    step('manual service in the work list', true);

    // Print everything (dry: no agent paired → jobs wait), then credit.
    await card.locator('[data-test="credit"]').click();
    const cd = sp.locator('[data-test="credit-dialog"]');
    await cd.waitFor();
    // Earlier orders' customers are offered first; then the form opens from "+ new".
    await cd
        .locator('[data-test="credit-name"]')
        .waitFor({ timeout: 3000 })
        .catch(() => cd.locator('button.underline').click());
    await cd.locator('[data-test="credit-name"]').fill('করিম অফিস');
    await cd.locator('[data-test="credit-phone"]').fill('01812345678');
    await cd.locator('[data-test="credit-save"]').click();
    await card
        .locator('[data-test="credit-badge"]')
        .waitFor({ timeout: 10_000 });
    step('order put on credit', true);

    await sp.goto(`${BASE}/dashboard/credit`);
    const due = await sp.locator('[data-test="credit-total-due"]').innerText();
    await sp.locator('[data-test^="credit-row-"] a').first().click();
    await sp.locator('[data-test="customer-balance"]').waitFor();
    const balance = sp.locator('[data-test="customer-balance"]');
    const shown = await balance.innerText();
    const before = asciiDigits(shown);
    await sp.fill('[data-test="payment-amount"]', '50');
    await sp.click('[data-test="payment-save"]');
    // Wait for the new balance; if it never comes, the check below reports it.
    await balance
        .filter({ hasNotText: shown.trim() })
        .waitFor({ timeout: 10_000 })
        .catch(() => {});
    const after = asciiDigits(await balance.innerText());
    const num = (s) => Number(s.replace(/[^0-9.]/g, ''));
    step(
        'payment lowers the balance by ৳50',
        num(before) - num(after) === 50,
        `${due.trim()} · ${before.trim()} → ${after.trim()}`,
    );
    const href = await sp.getAttribute('[data-test="statement-open"]', 'href');
    const resp = await sp.request.get(new URL(href, BASE).toString());
    const pdfOk =
        resp.ok() && (await resp.body()).subarray(0, 4).toString() === '%PDF';
    step('monthly statement PDF', pdfOk);

    // Print it with a dry-run agent and tick the service done → ready → delivered.
    // The photo is kept when the order becomes ready (§5.5).
    await sp.goto(`${BASE}/dashboard/shop/devices`);
    await sp.fill('input[placeholder]', 'E2E PC 2');
    await sp.click('button:has-text("নতুন কম্পিউটার")');
    const code = (
        await sp.locator('[data-test="pairing-code"] .font-mono').innerText()
    ).trim();
    agent('pair', '--server', BASE, '--code', code, '--name', 'E2E PC 2');
    await sp.goto(`${BASE}/dashboard`);
    await card.locator('[data-test^="done-"]').first().check();
    await sp.waitForLoadState('networkidle');
    await card.locator('[data-test="print-all"]').click();
    await sp.waitForLoadState('networkidle');
    agent(
        'run',
        '--once',
        '--dry-run',
        mkdtempSync(join(tmpdir(), 'dp-print-')),
    );
    await sp.reload();
    const ready = sp.locator(
        `[data-test="column-ready"] [data-test="order-${token}"]`,
    );
    await ready.waitFor({ timeout: 10_000 });
    await ready.locator('[data-test="delivered"]').click();
    await sp.waitForLoadState('networkidle');
    step('printed by the agent, service done, delivered', true);
    await sp.goto(`${BASE}/dashboard/saved-photos`);
    await sp.fill('[data-test="saved-phone"]', PHONE);
    await sp.keyboard.press('Enter');
    const saved = sp.locator(
        '[data-test^="saved-"]:not([data-test="saved-phone"]):not([data-test="saved-reprint"])',
    );
    await saved.first().waitFor({ timeout: 10_000 });
    step('kept photo found by phone number', (await saved.count()) >= 1);
    await saved.first().click();
    await sp.click('[data-test="saved-reprint"]');
    await sp.waitForURL('**/dashboard', { timeout: 10_000 });
    step('reprint from the dashboard makes a new order', true);

    // Customer: reprint from the status page.
    await cp.goto(
        statusUrl.startsWith('http') ? statusUrl : `${BASE}${statusUrl}`,
    );
    await cp.locator('[data-test="kept-photos"]').waitFor({ timeout: 10_000 });
    await cp.click('[data-test="kept-reprint"]');
    await cp.waitForURL((u) => !u.toString().includes(statusUrl), {
        timeout: 10_000,
    });
    const newToken = asciiDigits(
        (await cp.locator('[data-test="token"]').innerText()).trim(),
    );
    step(
        'customer reprints from the status page',
        newToken !== token,
        `new token ${newToken}`,
    );

    step('no JavaScript errors', errors.length === 0, errors.join(' | '));
} catch (e) {
    step('flow finished', false, e.message.split('\n').slice(0, 3).join(' / '));
    if (errors.length) {
        console.log(errors.join('\n'));
    }
} finally {
    await browser.close();
    finish();
}
