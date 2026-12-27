/**
 * Browser check of the ways out after a failed card payment on the order page and the order side window: "Pay on delivery instead" (or at the
 * showroom) behind a confirmation, and "Share a payment link". Every response is mocked, so only the built store has to be served:
 *
 *   npx vite build --outDir /tmp/pi-dist --emptyOutDir && npx vite preview --outDir /tmp/pi-dist --port 4177 &
 *   STORE_URL=http://127.0.0.1:4177 DIST=/tmp/pi-dist SHOTS=/tmp/pi-shots node tests/e2e/pay-instead.e2e.mjs
 *
 * Not part of `npm test` (needs Chromium; CHROME=/path/to/chrome to use an installed one). Exit code 1 on any failure.
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const { chromium } = createRequire(import.meta.url)('playwright');

const BASE = process.env.STORE_URL ?? 'http://127.0.0.1:4177';
const DIST = process.env.DIST ?? new URL('../../dist', import.meta.url).pathname;
const SHOTS = process.env.SHOTS ?? join(tmpdir(), 'pi-shots');
mkdirSync(SHOTS, { recursive: true });
const INDEX = readFileSync(join(DIST, 'index.html'), 'utf8');
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const OID = '0b6c1f8e-5d0a-4c55-9d3e-7f1a2b3c4d5e'; // the side window opens only for an order id that looks like one
const LINK = `https://store.example.test/pay/${OID}?expires=1&signature=secret-sig`;

let failures = 0;
const check = (ctx, name, ok, extra = '') => { if (!ok) failures += 1; console.log(`${ok ? 'PASS' : 'FAIL'} [${ctx}] ${name}${extra ? ` (${extra})` : ''}`); };

const money = (v, lang) => ({ amount: Number(v).toFixed(2), currency: 'QAR', formatted: lang === 'ar' ? `${Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2 })} ر.ق` : `QAR ${Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2 })}` });
const USER = { id: 'u1', type: 'customer', name: 'Test Customer', phone: '+97455000000', alternate_phone: null, email: null, phone_verified: true, locale: 'en', avatar_url: null, date_of_birth: null, gender: null, referral_code: 'X', marketing_consent: false, has_password: true, created_at: '2026-01-01' };

/** An order whose card payment failed (sc.pickup: collected at the showroom), or the same order once confirmed (sc.switched / sc.paid). */
const orderOf = (lang, sc, state = 'unpaid') => {
  const pickup = !!sc.pickup;
  const unpaid = state === 'unpaid';
  return {
    id: OID, number: 'AB-2001', status: unpaid ? (sc.status ?? 'pending_payment') : 'confirmed', status_label: unpaid ? 'Awaiting payment' : 'Confirmed',
    payment_status: state === 'paid' ? 'paid' : unpaid ? 'failed' : 'pending', payment_method: unpaid || state === 'paid' ? 'sadad' : (pickup ? 'pay_at_pickup' : 'cod'),
    fulfillment_type: pickup ? 'pickup' : 'delivery', items_count: 1, grand_total: money(4250, lang), placed_at: new Date().toISOString(), thumbnail_url: null,
    totals: { subtotal: money(4250, lang), delivery_fee: money(0, lang), grand_total: money(4250, lang) }, discounts: [], address: null, customer_notes: null,
    items: [{ id: 'oi1', product_id: 'p1', variant_id: 'v1', sku: 'S1', name: 'Oslo Sofa', variant_name: 'Grey', image_url: null, quantity: 1, fulfillment_id: 'f1', unit_price: money(4250, lang), line_total: money(4250, lang), deal: null }],
    fulfillments: [{ id: 'f1', number: 'F1', type: pickup ? 'pickup' : 'delivery', status: 'pending', status_label: 'Pending', branch: { id: 'br1', name: 'Doha Showroom', phone: null, latitude: null, longitude: null }, subtotal: money(4250, lang), delivery_fee: money(0, lang), slot: null, delivery: null, pickup: null, timestamps: {} }],
    can_cancel: true, can_pay: unpaid, can_return: false, return_request: null,
    payment_due_at: unpaid ? new Date(Date.now() + 25 * 60_000).toISOString() : null,
    offline_switch: unpaid && sc.offer !== false ? { method: pickup ? 'pay_at_pickup' : 'cod', reason: null } : { method: null, reason: unpaid ? 'outside_cod_limits' : 'not_awaiting_payment' },
    can_share_payment_link: unpaid && sc.link !== false,
  };
};

async function open(browser, sc, path, { w = 1280 } = {}) {
  const lang = sc.lang ?? 'en';
  const S = { state: 'unpaid', switches: [], links: 0, orderGets: 0 };
  const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, locale: lang === 'ar' ? 'ar-QA' : 'en-GB', reducedMotion: 'reduce' });
  await ctx.addInitScript(([l, share]) => {
    localStorage.setItem('albahar.locale', l);
    localStorage.setItem('albahar.tokens', JSON.stringify({ access_token: 'a1', refresh_token: 'r1', token_type: 'Bearer', expires_in: 3600, session_id: 's' }));
    window.__shared = []; window.__copied = [];
    Object.defineProperty(navigator, 'share', { configurable: true, value: share ? async (d) => { window.__shared.push(d); } : undefined });
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async (s) => { window.__copied.push(s); } } });
  }, [lang, !!sc.share]);
  await ctx.route((u) => u.origin === new URL(BASE).origin && !u.pathname.startsWith('/store/') && !u.pathname.startsWith('/api/'), (route) => (route.request().resourceType() === 'document' ? route.fulfill({ status: 200, contentType: 'text/html', body: INDEX }) : route.fulfill({ status: 404, body: '' })));
  await ctx.route('**/api/v1/**', async (route) => {
    const req = route.request(); const path = new URL(req.url()).pathname.replace(/^.*\/api\/v1/, ''); const method = req.method();
    const json = (data, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });
    if (path === '/me') return json({ data: { ...USER, locale: lang } });
    if (path === '/realtime-config') return json({ data: { enabled: false, key: null, auth_endpoint: '', path: '' } });
    if (path === '/app-config') return json({ data: {} });
    if (path === '/theme') return json({ message: 'none' }, 404);
    if (path === '/cart') return json({ data: { id: 'c', branch_id: 'br1', fulfillment_type: 'delivery', address_id: null, coupon_code: null, loyalty_points: 0, items_count: 0, subtotal: money(0, lang), warnings: [], items: [] } });
    if (path === `/orders/${OID}`) { S.orderGets += 1; return json({ data: orderOf(lang, sc, S.state) }); }
    if (path === `/orders/${OID}/timeline`) return json({ data: [] });
    if (path === `/orders/${OID}/payment-method` && method === 'POST') {
      S.switches.push({ body: JSON.parse(req.postData() || '{}'), key: req.headers()['idempotency-key'] });
      await sleep(sc.switchDelay ?? 600);
      const reply = sc.switchReplies?.[S.switches.length - 1];
      if (reply) return json(reply.body, reply.status);
      S.state = sc.paidAfterAll ? 'paid' : 'switched';
      return json({ data: { outcome: sc.paidAfterAll ? 'paid' : 'switched', payment_method: sc.paidAfterAll ? 'sadad' : (sc.pickup ? 'pay_at_pickup' : 'cod'), order: orderOf(lang, sc, S.state) } });
    }
    if (path === `/orders/${OID}/payment-link` && method === 'POST') { S.links += 1; await sleep(300); return json({ data: { url: LINK, expires_at: new Date(Date.now() + 25 * 60_000).toISOString() } }); }
    return json({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
  });
  const page = await ctx.newPage();
  const logs = [];
  page.on('console', (m) => logs.push(m.text()));
  page.on('pageerror', (e) => logs.push(`pageerror: ${e.message}`));
  await page.goto(`${BASE}${path}`);
  return { ctx, page, S, logs };
}

const browser = await chromium.launch({ executablePath: process.env.CHROME ?? undefined });
try {
  { // English, delivery, desktop: switch to cash on delivery
    const { ctx, page, S, logs } = await open(browser, {}, `/orders/${OID}?payment=pay1`);
    const block = page.getByTestId('pay-instead');
    await block.waitFor();
    check('en', 'pay on delivery offered under Pay now', await page.getByRole('button', { name: 'Pay on delivery instead' }).isVisible());
    check('en', 'share a payment link offered', await page.getByRole('button', { name: 'Share a payment link' }).isVisible());
    check('en', 'helper says until when, in Qatar time', /Anyone with this link can pay this order until .*\d{2}:\d{2}/.test(await block.innerText()));
    const h = await page.getByRole('button', { name: 'Pay on delivery instead' }).boundingBox();
    check('en', 'touch target at least 44px', (h?.height ?? 0) >= 44, String(h?.height));
    await page.screenshot({ path: join(SHOTS, 'en-page.png'), fullPage: false });
    await page.getByRole('button', { name: 'Pay on delivery instead' }).click();
    const dlg = page.getByRole('alertdialog');
    await dlg.waitFor();
    check('en', 'dialog asks a question', (await dlg.getByRole('heading').innerText()) === 'Pay on delivery instead?');
    check('en', 'dialog states the consequence with the amount, kept on one line', (await dlg.innerText()).includes('you’ll pay \u2068QAR\u00a04,250.00\u2069 in cash or card to the driver on delivery. Any unfinished card payment will be cancelled.'));
    check('en', 'Cancel has focus', (await page.evaluate(() => document.activeElement?.textContent)) === 'Cancel');
    await page.screenshot({ path: join(SHOTS, 'en-dialog.png') });
    await dlg.getByRole('button', { name: 'Confirm pay on delivery' }).click();
    await page.waitForTimeout(150);
    const busy = dlg.getByRole('button', { name: 'Confirming…' });
    check('en', 'confirm shows Confirming… and is disabled while it runs', (await busy.isVisible()) && (await busy.isDisabled()));
    check('en', 'Cancel disabled while it runs', await dlg.getByRole('button', { name: 'Cancel' }).isDisabled());
    await page.getByText('Your order is confirmed. Pay on delivery.').waitFor({ timeout: 4000 });
    check('en', 'success toast', true);
    await dlg.waitFor({ state: 'detached' });
    check('en', 'options gone once switched', (await page.getByTestId('pay-instead').count()) === 0);
    check('en', 'request body and Idempotency-Key', S.switches.length === 1 && S.switches[0].body.payment_method === 'cod' && /^[A-Za-z0-9\-_]{16,128}$/.test(S.switches[0].key ?? ''), JSON.stringify(S.switches));
    check('en', 'focus moved to the page, not lost', (await page.evaluate(() => document.activeElement?.id)) === 'main');
    check('en', 'the order shows as confirmed without a reload', (await page.getByText('Confirmed').count()) > 0);
    check('en', 'no console errors', !logs.some((l) => /pageerror|error/i.test(l) && !/Failed to load resource/.test(l)), logs.join(' | '));
    await ctx.close();
  }
  { // A refusal shows the server's sentence in the dialog; a retry after a lost answer keeps its key
    const refusal = { status: 409, body: { message: 'Paying on delivery isn\'t offered in your area for this order.', code: 'payment_switch_not_allowed', context: { reason: 'not_offered_in_area' }, request_id: 'r' } };
    const { ctx, page, S } = await open(browser, { switchDelay: 100, switchReplies: [{ status: 503, body: { message: 'Service unavailable', code: 'unavailable' } }, refusal] }, `/orders/${OID}`);
    await page.getByRole('button', { name: 'Pay on delivery instead' }).click();
    const dlg = page.getByRole('alertdialog');
    await dlg.getByRole('button', { name: 'Confirm pay on delivery' }).click();
    await dlg.getByRole('alert').waitFor();
    await dlg.getByRole('button', { name: 'Confirm pay on delivery' }).click();
    await dlg.getByRole('alert').filter({ hasText: 'offered in your area' }).waitFor();
    check('409', 'server message inline with role=alert', true);
    check('409', 'retry reuses the same Idempotency-Key', S.switches.length === 2 && S.switches[0].key === S.switches[1].key);
    check('409', 'confirm disabled after a definitive refusal', await dlg.getByRole('button', { name: 'Confirm pay on delivery' }).isDisabled());
    await page.screenshot({ path: join(SHOTS, 'en-dialog-error.png') });
    const before = S.orderGets;
    await dlg.getByRole('button', { name: 'Cancel' }).click();
    await page.waitForTimeout(400);
    check('409', 'closing after a refusal reloads the order', S.orderGets > before);
    check('409', 'focus back on the button', (await page.evaluate(() => document.activeElement?.textContent)) === 'Pay on delivery instead');
    await ctx.close();
  }
  { // The card was paid after all
    const { ctx, page } = await open(browser, { paidAfterAll: true, switchDelay: 100 }, `/orders/${OID}`);
    await page.getByRole('button', { name: 'Pay on delivery instead' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm pay on delivery' }).click();
    await page.getByText('Your card payment went through. Nothing more to pay.').waitFor({ timeout: 4000 });
    check('paid', 'card-went-through toast', true);
    await ctx.close();
  }
  { // Share a payment link: clipboard (no share sheet), then the share sheet
    const { ctx, page, S, logs } = await open(browser, {}, `/orders/${OID}`);
    await page.getByRole('button', { name: 'Share a payment link' }).click();
    await page.getByText('Payment link copied').waitFor({ timeout: 4000 });
    check('link', 'copied to the clipboard with a toast', (await page.evaluate(() => window.__copied)).join() === LINK);
    check('link', 'the link is never logged', !logs.some((l) => l.includes('secret-sig')));
    await ctx.close();
    const s2 = await open(browser, { share: true }, `/orders/${OID}`);
    await s2.page.getByRole('button', { name: 'Share a payment link' }).click();
    await s2.page.waitForFunction(() => window.__shared.length > 0, null, { timeout: 4000 });
    const shared = await s2.page.evaluate(() => window.__shared[0]);
    check('link', 'share sheet gets title and url', shared.url === LINK && shared.title === 'Payment for order AB-2001', JSON.stringify(shared));
    await s2.page.getByRole('button', { name: 'Share a payment link' }).click();
    await s2.page.waitForFunction(() => window.__shared.length > 1, null, { timeout: 4000 });
    check('link', 'a second tap reuses the link in hand', s2.S.links === 1);
    await s2.ctx.close();
    void S;
  }
  { // Nothing offered: no switch when the server says no, nothing when the order is not awaiting payment
    const a = await open(browser, { offer: false, link: false }, `/orders/${OID}`);
    await a.page.getByText('This order is waiting for payment.').waitFor();
    check('none', 'no options when the server offers none', (await a.page.getByTestId('pay-instead').count()) === 0);
    await a.ctx.close();
    const b = await open(browser, { status: 'confirmed' }, `/orders/${OID}`);
    await b.page.getByText('AB-2001').first().waitFor();
    await b.page.waitForTimeout(300);
    check('none', 'no options when status is not pending_payment', (await b.page.getByTestId('pay-instead').count()) === 0);
    await b.ctx.close();
  }
  { // Arabic, pickup, phone: right to left, showroom wording
    const { ctx, page } = await open(browser, { lang: 'ar', pickup: true }, `/orders/${OID}`, { w: 390 });
    await page.getByTestId('pay-instead').waitFor();
    check('ar', 'page is right to left', (await page.evaluate(() => document.documentElement.dir)) === 'rtl');
    check('ar', 'showroom wording', await page.getByRole('button', { name: 'الدفع في المعرض بدلًا من ذلك' }).isVisible());
    check('ar', 'share wording', await page.getByRole('button', { name: 'مشاركة رابط الدفع' }).isVisible());
    await page.getByTestId('pay-instead').scrollIntoViewIfNeeded();
    await page.screenshot({ path: join(SHOTS, 'ar-phone-page.png') });
    await page.getByRole('button', { name: 'الدفع في المعرض بدلًا من ذلك' }).click();
    const dlg = page.getByRole('alertdialog');
    await dlg.waitFor();
    check('ar', 'Arabic question', (await dlg.getByRole('heading').innerText()) === 'الدفع في المعرض بدلًا من ذلك؟');
    check('ar', 'Arabic confirm verb', await dlg.getByRole('button', { name: 'تأكيد الدفع في المعرض' }).isVisible());
    await page.screenshot({ path: join(SHOTS, 'ar-phone-dialog.png') });
    await ctx.close();
  }
  { // The order side window shows the same options under its notice
    const { ctx, page } = await open(browser, {}, `/account/orders?order=${OID}`);
    const dialog = page.getByRole('dialog');
    await dialog.getByTestId('pay-instead').waitFor({ timeout: 6000 });
    check('drawer', 'options in the side window', await dialog.getByRole('button', { name: 'Pay on delivery instead' }).isVisible());
    await page.screenshot({ path: join(SHOTS, 'en-drawer.png') });
    await dialog.getByRole('button', { name: 'Pay on delivery instead' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm pay on delivery' }).click();
    await page.getByText('Your order is confirmed. Pay on delivery.').waitFor({ timeout: 4000 });
    await page.waitForTimeout(400);
    check('drawer', 'side window footer becomes Reorder', await dialog.getByRole('button', { name: /Reorder|Order again/ }).isVisible());
    check('drawer', 'focus stays in the side window', await page.evaluate(() => !!document.activeElement?.closest('[role="dialog"]')));
    await ctx.close();
  }
} finally {
  await browser.close();
}
console.log(failures ? `\n${failures} check(s) failed` : '\nall checks passed');
process.exit(failures ? 1 : 0);
