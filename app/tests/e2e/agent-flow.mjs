/**
 * Phase 1 end-to-end (§17): customer upload → shop pairs a print agent from the dashboard
 * → shop prints → the real agent binary in dry-run mode "prints" → customer sees "ready"
 * → shop marks delivered.
 *
 * Needs the app (demo seed) running and the agent CLI built:
 *   (cd ../agent && cargo build -p dokanprint-agent-core)
 *   AGENT_BIN=../agent/target/debug/dokanprint-agent node tests/e2e/agent-flow.mjs
 */
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, statSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
    BASE,
    chromium,
    customerOrder,
    reporter,
    shopLogin,
} from './helpers.mjs';

const AGENT = resolve(
    process.env.AGENT_BIN ?? '../agent/target/debug/dokanprint-agent',
);
const home = mkdtempSync(join(tmpdir(), 'dp-agent-'));
const out = mkdtempSync(join(tmpdir(), 'dp-print-'));
const env = {
    ...process.env,
    DOKANPRINT_HOME: home,
    NO_PROXY: '*',
    no_proxy: '*',
};
const agent = (...args) => execFileSync(AGENT, args, { env, encoding: 'utf8' });

const { step, finish } = reporter();
const browser = await chromium.launch();

try {
    const c = await customerOrder(browser);
    step('customer order placed', !!c.token, `token ${c.token}`);

    // Pair a new agent through the dashboard.
    const shop = await shopLogin(browser);
    await shop.goto(`${BASE}/dashboard/shop/devices`);
    await shop.fill('input[placeholder]', 'E2E PC');
    await shop.click('button:has-text("নতুন কম্পিউটার")');
    const code = (
        await shop.locator('[data-test="pairing-code"] .font-mono').innerText()
    ).trim();
    step('pairing code shown once', /^[A-Z0-9]{8}$/.test(code), code);
    step(
        'agent paired',
        agent(
            'pair',
            '--server',
            BASE,
            '--code',
            code,
            '--name',
            'E2E PC',
        ).includes('paired with'),
    );

    // Shop prints every item of the order.
    await shop.goto(`${BASE}/dashboard`);
    const card = shop.locator(`[data-test="order-${c.token}"]`);
    await card.waitFor();
    // The photo can be printed only after this open board has processed it.
    await card
        .filter({ hasNotText: 'অটো ঠিক করা হচ্ছে' })
        .waitFor({ timeout: 120_000 });
    const buttons = card.locator(
        '[data-test^="print-"]:not([data-test="print-all"])',
    );
    for (let i = 0; i < (await buttons.count()); i++) {
        if (await buttons.nth(i).isEnabled()) {
            // The job is queued once the server has answered.
            await Promise.all([
                shop.waitForResponse((r) => r.request().method() === 'POST'),
                buttons.nth(i).click(),
            ]);
            await shop.waitForLoadState('networkidle');
        }
    }
    await shop
        .locator('[data-test="column-printing"]')
        .filter({ hasText: 'form.pdf' })
        .waitFor({ timeout: 10_000 });
    step('order moved to "প্রিন্ট হচ্ছে"', true);

    // The agent claims and "prints" both jobs into the dry-run folder.
    const log = agent('run', '--once', '--dry-run', out);
    // Only this order's files (an earlier run may have left other jobs in the queue).
    const files = readdirSync(out).filter((f) =>
        f.includes(`_token${c.token}_`),
    );
    const ours = log.split('\n').filter((l) => l.includes(`token ${c.token} `));
    step(
        'agent printed both items of the order',
        ours.length === 2 && ours.every((l) => l.endsWith(': ok')),
        ours.join(' | '),
    );
    step(
        'dry-run files follow job{id}_token{n}_{paper}_{copies}x_{color}.pdf',
        files.length === 2 &&
            files.every((f) =>
                new RegExp(
                    `^job\\d+_token${c.token}_(A4|4R)_\\d+x_(bw|color)\\.pdf$`,
                ).test(f),
            ),
        files.join(', '),
    );
    step(
        'printed files are real PDFs',
        files.every((f) => statSync(join(out, f)).size > 500),
    );

    // Customer status page turns "ready" by itself (signal file).
    await c.page.goto(c.statusUrl);
    await c.page
        .locator('[data-test="current-stage"]:has-text("রেডি")')
        .waitFor({ timeout: 10_000 });
    step('customer sees "রেডি"', true);

    // Shop board: ready column → delivered.
    await shop.reload();
    const ready = shop.locator(
        `[data-test="column-ready"] [data-test="order-${c.token}"]`,
    );
    await ready.waitFor({ timeout: 10_000 });
    await ready.locator('[data-test="delivered"]').click();
    await shop.waitForLoadState('networkidle');
    step(
        'shop marks it delivered',
        !(await shop.locator(`[data-test="order-${c.token}"]`).count()),
    );
} catch (e) {
    step('flow finished', false, e.message.split('\n')[0]);
} finally {
    await browser.close();
    finish();
}
