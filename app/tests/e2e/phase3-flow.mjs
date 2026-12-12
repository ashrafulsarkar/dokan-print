/**
 * Phase 3 end-to-end (§17): public pricing toggle, admin sets the bKash number, the owner
 * pays by bKash with a TrxID, the admin approves it, the owner sees the new plan and
 * invoice; then the admin logs in as the owner and comes back; live yearly preview.
 *
 * Needs the app running with the demo seed: node tests/e2e/phase3-flow.mjs
 */
import {
    BASE,
    asciiDigits,
    chromium,
    devices,
    reporter,
    shopLogin,
} from './helpers.mjs';

const { step, finish } = reporter();
const browser = await chromium.launch();
const errors = [];
const shots = process.env.SHOTS_DIR;

async function adminLogin() {
    const page = await (
        await browser.newContext({ viewport: { width: 1400, height: 900 } })
    ).newPage();
    page.on('pageerror', (e) => errors.push(`admin: ${e.message}`));
    page.on('dialog', (d) =>
        d.accept(d.type() === 'prompt' ? 'test' : undefined),
    );
    await page.goto(`${BASE}/login`);
    await page.fill('input[type=email]', 'admin@dokanprint.test');
    await page.fill('input[type=password]', 'password');
    await page.click('button[type=submit]');
    await page.waitForLoadState('networkidle');

    return page;
}

try {
    // --- public pricing page at 360px ---------------------------------------------
    const pctx = await browser.newContext({
        ...devices['Galaxy S9+'],
        viewport: { width: 360, height: 740 },
        locale: 'bn-BD',
    });
    const pp = await pctx.newPage();
    pp.on('pageerror', (e) => errors.push(`pricing: ${e.message}`));
    await pp.goto(`${BASE}/pricing`);
    const monthly = await pp
        .locator('[data-test="plan-pro"] [data-test="plan-price"]')
        .innerText();
    const badge = await pp.locator('[data-test="savings-badge"]').innerText();
    await pp.click('[data-test="cycle-yearly"]');
    const yearly = await pp
        .locator('[data-test="plan-pro"] [data-test="plan-price"]')
        .innerText();
    step(
        'pricing: monthly ৳৫৯৯, badge 20% from the database',
        asciiDigits(monthly).includes('599') &&
            asciiDigits(badge).includes('20'),
        `${monthly.split('\n')[0]} · ${badge}`,
    );
    step(
        'pricing: yearly ৳৫,৭৫০ with per-month price',
        asciiDigits(yearly).includes('5,750') &&
            asciiDigits(yearly).includes('479'),
        yearly.replace(/\n/g, ' '),
    );
    const overflow = await pp.evaluate(
        () => document.documentElement.scrollWidth > window.innerWidth,
    );
    step('pricing: no sideways scroll at 360px', !overflow);
    if (shots)
        await pp.screenshot({
            path: `${shots}/pricing-360.png`,
            fullPage: true,
        });

    // --- admin sets the manual bKash number ------------------------------------------
    const ap = await adminLogin();
    await ap.goto(`${BASE}/admin/settings`);
    await ap.fill('[data-test="setting-manual_bkash_number"]', '01700000001');
    await ap.click('[data-test="settings-save"]');
    await ap.waitForLoadState('networkidle');
    await ap.goto(`${BASE}/admin`);
    step(
        'admin: dashboard shows metrics',
        await ap.locator('[data-test="metric-shops_total"]').isVisible(),
    );

    // --- owner pays by bKash ---------------------------------------------------------------
    const op = await shopLogin(browser);
    op.on('pageerror', (e) => errors.push(`owner: ${e.message}`));
    await op.goto(`${BASE}/dashboard/billing`);
    await op.click('[data-test="billing-plan-business"]');
    await op.waitForFunction(() =>
        /৯৯৯|999/.test(
            document.querySelector('[data-test="quote-total"]')?.textContent ??
                '',
        ),
    );
    const total = await op.locator('[data-test="quote-total"]').innerText();
    step(
        'owner: quote for Business monthly',
        asciiDigits(total).includes('999'),
        total,
    );
    await op.fill('[data-test="coupon-input"]', 'NOPE');
    await op.click('text=প্রয়োগ');
    await op.locator('[data-test="quote-error"]').waitFor();
    step(
        'owner: unknown coupon is refused',
        true,
        await op.locator('[data-test="quote-error"]').innerText(),
    );
    await op.fill('[data-test="coupon-input"]', '');
    await op.click('text=প্রয়োগ');
    await op.locator('[data-test="quote-total"]').waitFor();
    const sendTo = await op.locator('[data-test="send-to"]').innerText();
    step(
        'owner: sees where to send money',
        asciiDigits(sendTo).includes('01700000001'),
        sendTo,
    );
    const trx = 'E2E' + Date.now().toString(36).toUpperCase();
    await op.fill('[data-test="trx-input"]', trx);
    await op.fill('[data-test="sender-input"]', '01811111111');
    await op.click('[data-test="submit-manual"]');
    await op.locator(`text=${trx}`).waitFor();
    step(
        'owner: payment waits for approval',
        (await op.locator('tr', { hasText: trx }).innerText()).includes(
            'অনুমোদনের অপেক্ষায়',
        ),
    );
    if (shots)
        await op.screenshot({ path: `${shots}/billing.png`, fullPage: true });

    // --- admin approves ------------------------------------------------------------------------
    await ap.goto(`${BASE}/admin/payments`);
    const row = ap.locator('[data-test^="admin-payment-"]', { hasText: trx });
    await row.locator('[data-test="approve"]').click();
    await ap
        .locator('[data-test^="admin-payment-"]', { hasText: trx })
        .waitFor({ state: 'detached' });
    await ap.goto(`${BASE}/admin/payments?status=paid`);
    step(
        'admin: approved payment is paid',
        await ap
            .locator('[data-test^="admin-payment-"]', { hasText: trx })
            .isVisible(),
    );

    await op.goto(`${BASE}/dashboard/billing`);
    const current = await op
        .locator('[data-test="billing-current"]')
        .innerText();
    const invoice = await op
        .locator('tr', { hasText: trx })
        .locator('a')
        .count();
    step(
        'owner: now on Business, active, with an invoice',
        current.includes('বিজনেস') && current.includes('চালু') && invoice === 1,
        current.split('\n').slice(0, 2).join(' '),
    );

    // --- impersonation -----------------------------------------------------------------------
    await ap.goto(`${BASE}/admin/shops?q=demo`);
    await ap.locator('[data-test^="admin-shop-"] a').first().click();
    await ap.locator('[data-test="impersonate"]').waitFor();
    if (shots)
        await ap.screenshot({
            path: `${shots}/admin-shop.png`,
            fullPage: true,
        });
    await ap.click('[data-test="impersonate"]');
    await ap.waitForURL('**/dashboard');
    const banner = ap.locator('[data-test="impersonation-banner"]');
    step(
        'admin: logged in as owner, red banner shown',
        await banner.isVisible(),
    );
    await banner.locator('button').click();
    await ap.waitForURL('**/admin/shops');
    step('admin: back in the admin panel', true);

    // --- live yearly preview ---------------------------------------------------------------
    await ap.goto(`${BASE}/admin/plans`);
    await ap
        .locator('[data-test="admin-plan-pro"] button', { hasText: 'এডিট' })
        .or(
            ap.locator('[data-test="admin-plan-pro"] button', {
                hasText: 'Edit',
            }),
        )
        .first()
        .click();
    await ap.fill('[data-test="plan-monthly"]', '700');
    await ap.locator('[data-test="plan-preview"]').waitFor();
    await ap.waitForFunction(() =>
        /6,720|৬,৭২০/.test(
            document.querySelector('[data-test="plan-preview"]')?.textContent ??
                '',
        ),
    );
    step(
        'admin: yearly preview follows the monthly price',
        true,
        await ap.locator('[data-test="plan-preview"]').innerText(),
    );

    step('no page errors', errors.length === 0, errors.join(' | '));
} catch (e) {
    step('flow finished', false, e.message.split('\n')[0]);
    if (errors.length) console.log(errors.join('\n'));
} finally {
    await browser.close();
    finish();
}
