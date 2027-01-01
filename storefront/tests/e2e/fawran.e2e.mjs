/**
 * Browser check of Fawran bank transfer (docs/api/FAWRAN.md): the checkout option, the order page panel in every state (with every way to reach the
 * account: an older server's mobile number and IBAN, a corporate account's CR/IBAN tabs, an individual's one field), the report form (its checks,
 * the receipt, the multipart request, the server's refusals), the live change to "confirmed", the switch to another way to pay, the order side
 * window and the orders list. English and Arabic, desktop and phone. Every response is mocked, so only the built store has to be served:
 *
 *   npx vite build --outDir /tmp/fw-dist --emptyOutDir && npx vite preview --outDir /tmp/fw-dist --port 4178 &
 *   STORE_URL=http://127.0.0.1:4178 DIST=/tmp/fw-dist SHOTS=/tmp/fw-shots node tests/e2e/fawran.e2e.mjs
 *
 * Not part of `npm test` (needs Chromium; CHROME=/path/to/chrome to use an installed one). Exit code 1 on any failure.
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const { chromium } = createRequire(import.meta.url)('playwright');

const BASE = process.env.STORE_URL ?? 'http://127.0.0.1:4178';
const DIST = process.env.DIST ?? new URL('../../dist', import.meta.url).pathname;
const SHOTS = process.env.SHOTS ?? join(tmpdir(), 'fw-shots');
mkdirSync(SHOTS, { recursive: true });
const INDEX = readFileSync(join(DIST, 'index.html'), 'utf8');
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const OID = '7c2e9a10-4b6d-4f1e-8a3b-2d5c6e7f8a9b'; // the side window opens only for an order id that looks like one
// A 1x1 PNG, the smallest real picture, for the receipt.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');

let failures = 0;
const check = (ctx, name, ok, extra = '') => { if (!ok) failures += 1; console.log(`${ok ? 'PASS' : 'FAIL'} [${ctx}] ${name}${extra ? ` (${extra})` : ''}`); };

const money = (v, lang = 'en') => ({ amount: Number(v).toFixed(2), currency: 'QAR', formatted: lang === 'ar' ? `${Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2 })} ر.ق` : `QAR ${Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2 })}` });
const USER = { id: 'u1', type: 'customer', name: 'Mariam Al-Kuwari', phone: '+97455000000', alternate_phone: null, email: null, phone_verified: true, locale: 'en', avatar_url: null, date_of_birth: null, gender: null, referral_code: 'X', marketing_consent: false, has_password: true, created_at: '2026-01-01' };
const BRANCHES = [{ id: 'br1', code: 'DOH', name: 'Doha Branch', description: null, phone: '+97444000000', email: null, address: 'Salwa Road', area: 'Doha', zone_number: '55', latitude: null, longitude: null, pickup_enabled: true, delivery_enabled: true, cod_enabled: true, pay_at_pickup_enabled: true, opening: { is_open: true, reason: 'open', closes_at: null, next_open_at: null } }];
const ADDRESS = { id: 'a1', label: 'Home', recipient_name: 'Mariam', recipient_phone: '+97455000000', delivery_zone: { id: 'z1', name: 'Zone 1' }, zone_number: '55', street_number: '12', building_number: '4', unit_number: null, area: 'West Bay', city: 'Doha', landmark: null, instructions: null, latitude: null, longitude: null, is_default: true, summary: 'Zone 55, Street 12, Building 4' };
const ITEM = (lang) => (lang === 'ar' ? 'طقم أواني طهي من الستانلس ستيل' : 'Stainless steel cookware set');
const card = (lang) => ({ id: 'p1', slug: 'cookware-set', sku: 'K1', name: ITEM(lang), short_description: 'x', brand: null, image: null, price: { regular: money(389, lang), sale: null, final: money(389, lang), discount_percent: 0, sale_ends_at: null, source: 'base' }, rating: { average: 0, count: 0 }, badges: [], in_stock: true, purchasable: true, has_variants: false, variant_id: 'v1' });
const cartOf = (lang) => ({ id: 'c', branch_id: 'br1', fulfillment_type: 'delivery', address_id: null, coupon_code: null, loyalty_points: 0, items_count: 1, subtotal: money(389, lang), warnings: [],
  items: [{ id: 'ci1', variant_id: 'v1', product: card(lang), deal: null, variant_name: null, quantity: 1, unit_price: card(lang).price, line_total: money(389, lang), available: true, available_quantity: 9, price_changed: false, previous_price: null, issue: null }] });

function quoteOf(lang, body, sc) {
  const M = (v) => money(v, lang);
  return {
    quote_hash: `h-${body.fulfillment_type}`, currency: 'QAR', fulfillment_type: body.fulfillment_type, payment_method: body.payment_method || null, is_split: false, errors: [], can_place_order: true,
    fulfillments: [{ branch: { id: 'br1', name: 'Doha Branch', area: 'Doha' }, type: body.fulfillment_type, items: [], subtotal: M(389), delivery_fee: M(0), eta_minutes: 120, slot: null, slot_required: false, allocation_reason: 'x' }],
    lines: [], totals: { subtotal: M(389), discount: M(0), delivery_fee: M(0), extra_delivery_fee: M(0), service_fee: M(0), tax: M(0), loyalty_discount: M(0), grand_total: M(389), deal_savings: M(0) },
    delivery_extras: [], discounts: [], loyalty: { balance: 0, max_redeemable_points: 0, points_applied: 0, points_to_earn: 0 }, warnings: [],
    payment_methods: sc.methods ?? [
      { code: 'sadad', available: true, reason: null },
      { code: 'cod', available: true, reason: null },
      { code: 'pay_at_pickup', available: false, reason: 'pickup_only' },
      { code: 'fawran', available: true, reason: null },
    ],
  };
}

// The server's clock: `SKEW` ahead of this machine's (set per scenario), so a phone with a wrong clock can be played.
let SKEW = 0;
const minutes = (n) => new Date(Date.now() + SKEW + n * 60_000).toISOString();
/** The order in one of the states of the contract. */
function orderOf(lang, S) {
  const st = S.state;
  const M = (v) => money(v, lang);
  const pending = ['awaiting_transfer', 'awaiting_verification', 'rejected'].includes(st);
  // What was reported, as the server records it (the last report sent here, else a sample); `S.bare` plays an older server without it.
  const sent = S.sent ?? { reported_amount: M(389), sender_name: 'Mariam Al-Kuwari', sender_account_hint: '4821', sender_bank: 'QNB', bank_reference: 'FT26363XYZ', sent_at: minutes(-10), has_receipt: true };
  const report = (status, extra = {}) => ({ submitted_at: S.submittedAt ?? minutes(-4), status, reject_reason: null, reject_reason_label: null, review_note: null, ...(S.bare ? {} : sent), ...extra });
  const fawran = st === 'switched' ? null : {
    state: st, amount: M(389), reference: 'AB100024',
    // An older server's two fields unless the scenario gives the newer `methods` list (`S.payTo`).
    pay_to: S.payTo ?? { alias_mobile: '+97433445566', iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Home & Living W.L.L.', bank_name: 'Doha Bank' },
    report_due_at: st === 'awaiting_transfer' ? S.due : st === 'rejected' ? minutes(24 * 60) : null,
    require_receipt: S.requireReceipt ?? true, can_report: st === 'awaiting_transfer' ? S.canReport ?? true : st === 'rejected',
    last_report: st === 'awaiting_transfer' ? null : st === 'awaiting_verification' ? report('submitted') : st === 'verified' ? report('verified')
      : st === 'rejected' ? report('rejected', { reject_reason: 'wrong_reference', reject_reason_label: lang === 'ar' ? 'تعذّرت مطابقة رقم الطلب' : 'Reference did not match', review_note: lang === 'ar' ? 'لم نجد رقم الطلب في ملاحظة التحويل.' : 'We could not find AB100024 in the transfer note.' }) : null,
    can_switch_to: pending ? ['cod', 'pay_at_pickup'] : [],
    ...(S.noClock ? {} : { server_now: minutes(0) }),
  };
  const status = { verified: 'confirmed', expired: 'cancelled', switched: 'confirmed' }[st] ?? 'pending_payment';
  return {
    id: OID, number: 'AB100024', status, status_label: { confirmed: 'Confirmed', cancelled: 'Cancelled', pending_payment: 'Awaiting payment' }[status],
    payment_status: { awaiting_transfer: 'pending', awaiting_verification: 'processing', verified: 'paid', rejected: 'failed', expired: 'expired', switched: 'pending' }[st],
    payment_method: st === 'switched' ? 'cod' : 'fawran', fulfillment_type: 'delivery', items_count: 1, grand_total: M(389), placed_at: S.placedAt, thumbnail_url: null,
    totals: { subtotal: M(389), discount: M(0), delivery_fee: M(0), grand_total: M(389) }, discounts: [], address: null, customer_notes: null,
    items: [{ id: 'oi1', product_id: 'p1', variant_id: 'v1', sku: 'K1', name: ITEM(lang), variant_name: null, image_url: null, quantity: 1, fulfillment_id: 'f1', unit_price: M(389), line_total: M(389), deal: null }],
    fulfillments: [{ id: 'f1', number: 'F1', type: 'delivery', status: 'pending', status_label: 'Pending', branch: { id: 'br1', name: 'Doha Branch', phone: null, latitude: null, longitude: null }, subtotal: M(389), delivery_fee: M(0), slot: null, delivery: null, pickup: null, timestamps: {} }],
    can_cancel: pending, can_pay: false, can_return: false, return_request: null, payment_due_at: st === 'awaiting_transfer' ? S.due : null,
    offline_switch: { method: null, reason: 'not_awaiting_payment' }, can_share_payment_link: false, fawran,
  };
}

/** The parts of a multipart body, by field name (the receipt by its file name and type). */
function parts(buf, ctype) {
  const boundary = /boundary=(.+)$/.exec(ctype ?? '')?.[1];
  const out = {};
  if (!boundary) return out;
  for (const chunk of buf.toString('latin1').split(`--${boundary}`)) {
    const m = /name="([^"]+)"(?:; filename="([^"]*)")?\r\n(?:Content-Type: ([^\r]+)\r\n)?\r\n([\s\S]*)\r\n$/.exec(chunk);
    if (m) out[m[1]] = m[2] !== undefined ? { filename: m[2], type: m[3], size: m[4].length } : Buffer.from(m[4], 'latin1').toString('utf8');
  }
  return out;
}

async function open(browser, sc, path, { w = 1280, h = 900 } = {}) {
  const lang = sc.lang ?? 'en';
  SKEW = sc.skew ?? 0;
  const S = { state: sc.state ?? 'awaiting_transfer', placedAt: minutes(-6), due: minutes(sc.dueIn ?? 24), reports: [], switches: [], orders: [], orderGets: 0, ...sc.S };
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, locale: lang === 'ar' ? 'ar-QA' : 'en-GB', reducedMotion: sc.motion ? 'no-preference' : 'reduce', hasTouch: w < 500, isMobile: w < 500 });
  await ctx.addInitScript(([l]) => {
    localStorage.setItem('albahar.locale', l);
    localStorage.setItem('albahar.tokens', JSON.stringify({ access_token: 'a1', refresh_token: 'r1', token_type: 'Bearer', expires_in: 3600, session_id: 's' }));
    window.__copied = [];
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async (s) => { window.__copied.push(s); } } });
  }, [lang]);
  await ctx.route((u) => u.origin === new URL(BASE).origin && !u.pathname.startsWith('/store/') && !u.pathname.startsWith('/api/'), (route) => (route.request().resourceType() === 'document' ? route.fulfill({ status: 200, contentType: 'text/html', body: INDEX }) : route.fulfill({ status: 404, body: '' })));
  await ctx.route('**/api/v1/**', async (route) => {
    const req = route.request(); const path = new URL(req.url()).pathname.replace(/^.*\/api\/v1/, ''); const method = req.method();
    const json = (data, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });
    if (path === '/me') return json({ data: { ...USER, locale: lang } });
    if (path === '/realtime-config') return json({ data: { enabled: false, key: null, auth_endpoint: '', path: '' } });
    if (path === '/app-config') return json({ data: { alternate_phone_enabled: false } });
    if (path === '/theme') return json({ message: 'none' }, 404);
    if (path === '/branches') return json({ data: BRANCHES });
    if (path === '/me/addresses') return json({ data: [ADDRESS] });
    if (path === '/cart') return json({ data: S.placed ? { ...cartOf(lang), items: [], items_count: 0 } : cartOf(lang) });
    if (path === '/cart/suggestions') return json({ data: [] });
    if (path === '/checkout/quote') return json({ data: quoteOf(lang, JSON.parse(req.postData() || '{}'), sc) });
    if (/\/branches\/[^/]+\/(delivery|pickup)-slots$/.test(path)) return json({ data: [] });
    if (path === '/checkout/orders' && method === 'POST') {
      S.orders.push(JSON.parse(req.postData() || '{}')); S.placed = true; S.placedAt = minutes(0); S.due = minutes(30);
      const o = orderOf(lang, S);
      // The contract puts the `fawran` block with the payment answer: the order here has none, so the page must take it from there.
      return json({ data: { order: { ...o, fawran: undefined }, payment: { payment_id: 'pay1', method: 'fawran', status: 'pending', action: 'fawran_transfer', redirect_url: null, expires_at: S.due, fawran: o.fawran } } }, 201);
    }
    if (path === `/orders/${OID}`) { S.orderGets += 1; return json({ data: orderOf(lang, S) }); }
    if (path === `/orders/${OID}/timeline`) return json({ data: [] });
    if (path === `/orders/${OID}/fawran-transfer` && method === 'POST') {
      const body = parts(req.postDataBuffer() ?? Buffer.alloc(0), req.headers()['content-type']);
      S.reports.push({ body, ctype: req.headers()['content-type'], idem: req.headers()['idempotency-key'] });
      await sleep(sc.reportDelay ?? 500);
      const reply = sc.reportReplies?.[S.reports.length - 1];
      if (reply) { if (reply.state) S.state = reply.state; return json(reply.body, reply.status); }
      S.state = 'awaiting_verification'; S.submittedAt = minutes(0);
      S.sent = { reported_amount: money(Number(body.reported_amount), lang), sender_name: body.sender_name ?? null, sender_account_hint: body.sender_account_hint ?? null,
        sender_bank: body.sender_bank ?? null, bank_reference: body.bank_reference ?? null, sent_at: body.sent_at ?? null, has_receipt: !!body.receipt };
      return json({ data: orderOf(lang, S) });
    }
    if (path === `/orders/${OID}/payment-method` && method === 'POST') {
      S.switches.push(JSON.parse(req.postData() || '{}'));
      await sleep(400);
      S.state = 'switched';
      return json({ data: { outcome: 'switched', payment_method: 'cod', order: orderOf(lang, S) } });
    }
    if (path === '/orders') {
      const o = orderOf(lang, S);
      return json({ data: [{ id: o.id, number: o.number, status: o.status, status_label: o.status_label, payment_status: o.payment_status, payment_method: o.payment_method, fulfillment_type: 'delivery', items_count: 1, grand_total: o.grand_total, placed_at: o.placed_at, thumbnail_url: null }], meta: { current_page: 1, last_page: 1, total: 1 } });
    }
    return json({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
  });
  const page = await ctx.newPage();
  const errors = [];
  page.on('console', (m) => { if (m.type() === 'error' && !/^Failed to load resource/.test(m.text())) errors.push(`console: ${m.text()}`); });
  page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
  if (path) await page.goto(`${BASE}${path}`);
  return { ctx, page, S, errors };
}

const panel = (page) => page.getByTestId('fawran-panel');
const stateOf = async (page) => (await panel(page).count()) ? panel(page).first().getAttribute('data-state') : null;
const noScroll = (page) => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
const small = async (loc) => { const out = []; for (const el of await loc.all()) { const b = await el.boundingBox(); if (b && b.height < 44) out.push(`${(await el.innerText()).slice(0, 20)} ${Math.round(b.height)}`); } return out; };

const browser = await chromium.launch({ executablePath: process.env.CHROME ?? undefined });
try {
  /* ───── 1. Checkout: the option, its words, and placing goes to the panel ───── */
  for (const [lang, w] of [['en', 1280], ['ar', 390]]) {
    const id = `checkout ${lang} ${w}`;
    const { ctx, page, S, errors } = await open(browser, { lang, state: 'awaiting_transfer' }, '/checkout', { w });
    const name = lang === 'ar' ? 'تحويل فوران' : 'Fawran bank transfer';
    const radio = page.getByRole('radio', { name: new RegExp(name) });
    await radio.waitFor({ timeout: 15_000 });
    check(id, 'the option is listed with its line', (await radio.innerText()).includes(lang === 'ar' ? 'ادفعوا فورًا من تطبيق البنك' : 'Pay instantly from your bank app. We confirm it, then prepare your order.'));
    await radio.click();
    check(id, 'chosen', (await radio.getAttribute('aria-checked')) === 'true');
    const next = page.getByTestId('fawran-next');
    check(id, 'says what happens next under the button', (await next.count()) === 1 && (await next.innerText()).length > 10);
    if (w < 500) await page.screenshot({ path: join(SHOTS, `checkout-${lang}.png`), fullPage: true });
    const place = page.getByRole('button', { name: lang === 'ar' ? /تأكيد الطلب/ : /Place order/ }).first();
    await page.waitForFunction(() => [...document.querySelectorAll('button')].some((b) => /Place order|تأكيد الطلب/.test(b.textContent || '') && !b.disabled), null, { timeout: 10_000 }).catch(() => undefined);
    await place.click();
    await page.waitForURL(/\/orders\/.+\?placed=1/, { timeout: 10_000 });
    await panel(page).first().waitFor({ timeout: 10_000 });
    check(id, 'sent payment_method fawran', S.orders[0]?.payment_method === 'fawran', JSON.stringify(S.orders[0] ?? {}));
    check(id, 'the order page opens on the transfer panel', (await stateOf(page)) === 'awaiting_transfer');
    const text = await page.locator('#root').innerText();
    check(id, 'no "thank you, your order is confirmed" before the money', !/your order is confirmed|تم تأكيد طلبك/.test(text));
    check(id, 'the order number is the page heading', (await page.getByRole('heading', { level: 1 }).innerText()).includes('AB100024'));
    check(id, 'details shown from the placing answer', text.includes('AB100024') && /QA58 DOHB 0000 1234 5678 90AB CDEF G/.test(text));
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }
  { // Outside Fawran's limits: the limit next to the basket, the option not choosable.
    const { ctx, page } = await open(browser, { methods: [{ code: 'sadad', available: true, reason: null }, { code: 'fawran', available: false, reason: 'outside_limits', limits: { min: '500', max: '20000' } }, { code: 'brand_new_method', available: true, reason: null }] }, '/checkout');
    await page.waitForSelector('text=Fawran transfer is available for orders from QAR 500.00. Your basket is QAR 389.00.', { timeout: 15_000 });
    check('checkout limits', 'the minimum and the basket, from a bare amount', true);
    check('checkout limits', 'not choosable', await page.getByRole('radio', { name: /Fawran bank transfer/ }).isDisabled());
    check('checkout limits', 'a way to pay this store does not know is left out', (await page.getByRole('radiogroup', { name: 'Payment' }).getByRole('radio').count()) === 2);
    await ctx.close();
  }

  /* ───── 2. Send, report, wait, confirmed (English, desktop) ───── */
  {
    const id = 'en desktop';
    const { ctx, page, S, errors } = await open(browser, { motion: true }, `/orders/${OID}`);
    await panel(page).first().waitFor();
    const p = panel(page).first();
    const text = await p.innerText();
    check(id, 'asks to send the transfer', text.includes('Send your transfer to confirm your order'));
    check(id, 'the exact amount, large', text.includes('QAR 389.00') && text.includes('Send this exact amount in one transfer.'));
    check(id, 'mobile with the country code, IBAN in groups of four', text.includes('+974 3344 5566') && text.includes('QA58 DOHB 0000 1234 5678 90AB CDEF G'));
    check(id, 'account name, bank and reference', text.includes('Al Bahar Home & Living W.L.L.') && text.includes('Doha Bank') && text.includes('AB100024') && text.includes('Write your order number in the transfer note'));
    const clock = page.getByTestId('fawran-clock');
    check(id, 'a calm countdown with the deadline and what happens after', /\b2[0-4]:\d{2}\b/.test(await clock.innerText()) && (await clock.innerText()).includes('the order is cancelled and the items go back on sale'), (await clock.innerText()).replace(/\n/g, ' | '));
    check(id, 'the timer reads minutes in words', /Time left to send the transfer: 2\d minutes/.test(await page.getByRole('timer').getAttribute('aria-label')));
    for (const label of ['Amount to send', 'Fawran mobile number', 'IBAN', 'Transfer note']) await p.getByRole('button', { name: `Copy: ${label}` }).click();
    const copied = await page.evaluate(() => window.__copied);
    check(id, 'copies the amount, the 8 local digits, the IBAN without spaces and the reference', JSON.stringify(copied) === JSON.stringify(['389.00', '33445566', 'QA58DOHB00001234567890ABCDEFG', 'AB100024']), JSON.stringify(copied));
    check(id, '"Copied" feedback', (await p.getByText('Copied', { exact: true }).count()) >= 1);
    check(id, 'buttons are at least 44px', (await small(p.getByRole('button'))).length === 0, (await small(p.getByRole('button'))).join(', '));
    check(id, 'no card "Pay now" block', (await page.getByRole('button', { name: /Pay now/ }).count()) === 0);
    check(id, 'badge says waiting for your transfer', (await page.getByText('Waiting for your transfer').count()) >= 1);
    await page.screenshot({ path: join(SHOTS, 'en-send.png'), fullPage: true });

    // The form: checks, Arabic digits, a different amount, the receipt.
    await page.getByTestId('fawran-sent').click();
    const dlg = page.getByRole('dialog', { name: 'Your transfer details' });
    await dlg.waitFor();
    check(id, 'focus starts in the name field, prefilled', (await page.evaluate(() => document.activeElement?.value)) === 'Mariam Al-Kuwari');
    const amount = dlg.getByLabel('Amount you sent (QAR)');
    check(id, 'amount prefilled with the order total', (await amount.inputValue()) === '389.00');
    const hint = dlg.getByLabel('Last 4 digits of the sending mobile or IBAN');
    check(id, 'numeric keyboard for the 4 digits', (await hint.getAttribute('inputmode')) === 'numeric');
    await dlg.getByRole('button', { name: 'Send transfer details' }).click();
    check(id, 'nothing sent with missing details', S.reports.length === 0);
    check(id, 'the 4 digits and the receipt are asked for', (await dlg.getByText('Please enter exactly 4 digits.').count()) === 1 && (await dlg.getByText('Please add a screenshot of the receipt.').count()) === 1);
    check(id, 'focus on the first field to fix', (await page.evaluate(() => document.activeElement?.getAttribute('inputmode'))) === 'numeric');
    await hint.fill('٤٨٢١x9');
    check(id, 'Arabic digits become 0-9, never more than four', (await hint.inputValue()) === '4821');
    await amount.fill('400');
    check(id, 'a different amount is a soft warning', (await dlg.getByText(/This is different from the order total of/).count()) === 1);
    await amount.fill('389');
    await dlg.getByTestId('fawran-receipt-input').setInputFiles({ name: 'receipt.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF') });
    check(id, 'a PDF is refused at once', (await dlg.getByText('Please choose a JPG, PNG or WebP image.').count()) === 1);
    await dlg.getByTestId('fawran-receipt-input').setInputFiles({ name: 'receipt.png', mimeType: 'image/png', buffer: PNG });
    check(id, 'the receipt is previewed and can be replaced or removed', (await dlg.getByRole('img', { name: 'Your receipt screenshot' }).count()) === 1 && (await dlg.getByRole('button', { name: 'Replace' }).count()) === 1 && (await dlg.getByRole('button', { name: 'Remove' }).count()) === 1);
    check(id, 'form buttons are at least 44px', (await small(dlg.getByRole('button'))).length === 0, (await small(dlg.getByRole('button'))).join(', '));
    await dlg.getByLabel('Bank reference (optional)').fill('FT26363ABC');
    await dlg.getByLabel('Your bank (optional)').fill('QNB');
    check(id, 'the "check the details" note goes once all is fixed', (await dlg.getByText('Please check the details marked above.').count()) === 0);
    await page.screenshot({ path: join(SHOTS, 'en-form.png') });
    const submit = dlg.getByRole('button', { name: 'Send transfer details' });
    await submit.click();
    await submit.click({ timeout: 300 }).catch(() => undefined);
    await page.waitForFunction(() => document.querySelector('[data-testid=fawran-panel]')?.getAttribute('data-state') === 'awaiting_verification', null, { timeout: 8000 });
    const r = S.reports[0]?.body ?? {};
    check(id, 'one request, multipart, with the contract fields', S.reports.length === 1 && /multipart\/form-data/.test(S.reports[0].ctype) && r.sender_name === 'Mariam Al-Kuwari' && r.sender_account_hint === '4821' && r.reported_amount === '389.00' && r.sender_bank === 'QNB' && r.bank_reference === 'FT26363ABC', JSON.stringify(r));
    check(id, 'the receipt goes as a file', r.receipt?.filename === 'receipt.png' && r.receipt?.type === 'image/png', JSON.stringify(r.receipt));
    check(id, 'empty optional fields are left out', !('sent_at' in r));
    await sleep(300);
    const v = await panel(page).first().innerText();
    check(id, 'reassures: received, being confirmed with the bank', v.includes('We’ve received your transfer details') && v.includes('Our team is confirming it with the bank'));
    check(id, 'shows what was sent', v.includes('QAR 389.00') && /Mariam Al-Kuwari · ending 4821/.test(v.replace(/[\u2068\u2069]/g, '')) && v.includes('FT26363ABC') && v.includes('Receipt attached'), v.replace(/\n/g, ' | '));
    check(id, 'focus on the new heading', (await page.evaluate(() => document.activeElement?.textContent)) === 'We’ve received your transfer details');
    check(id, 'thank-you toast', (await page.getByText('Thank you! We’ve received your transfer details.').count()) === 1);
    check(id, 'badge says awaiting verification', (await page.getByText('Awaiting verification').count()) >= 1);
    check(id, 'the step under review is marked current', (await page.locator('[aria-current=step]').innerText()).includes('Confirming with the bank'));
    await page.screenshot({ path: join(SHOTS, 'en-verify.png'), fullPage: true });

    // The branch confirms it: the page follows by itself (polling, as the socket is off here), with its moment.
    S.state = 'verified';
    await page.waitForFunction(() => document.querySelector('[data-testid=fawran-panel]')?.getAttribute('data-state') === 'verified', null, { timeout: 25_000 });
    await sleep(400);
    check(id, 'the success moment, live', (await panel(page).first().innerText()).includes('Transfer confirmed. Thank you!'));
    check(id, 'said aloud', (await page.locator('[role=status][aria-live=polite]').allInnerTexts()).some((x) => x.includes('Transfer confirmed. Thank you!')));
    check(id, 'badge says paid', (await page.getByText('Paid', { exact: true }).count()) >= 1);
    await page.screenshot({ path: join(SHOTS, 'en-verified.png') });
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }

  /* ───── 3. Arabic, phone: right to left, IBAN left to right, the form as a sheet ───── */
  {
    const id = 'ar phone';
    const { ctx, page, errors } = await open(browser, { lang: 'ar', dueIn: 4 }, `/orders/${OID}`, { w: 390, h: 844 });
    await panel(page).first().waitFor();
    const p = panel(page).first();
    check(id, 'right to left', await page.evaluate(() => document.documentElement.dir === 'rtl'));
    check(id, 'Arabic heading', (await p.innerText()).includes('تفضّلوا بإرسال التحويل لتأكيد طلبكم'));
    check(id, 'IBAN and mobile kept left to right', await page.evaluate(() => [...document.querySelectorAll('[data-testid=fawran-panel] bdi[dir=ltr]')].some((b) => b.textContent === 'QA58 DOHB 0000 1234 5678 90AB CDEF G') && [...document.querySelectorAll('bdi[dir=ltr]')].some((b) => b.textContent === '+974 3344 5566')));
    check(id, 'the last minutes turn amber', /text-warning/.test(await page.getByRole('timer').getAttribute('class')));
    check(id, 'no sideways scroll', await noScroll(page));
    check(id, 'touch targets at least 44px', (await small(p.getByRole('button'))).length === 0, (await small(p.getByRole('button'))).join(', '));
    await page.screenshot({ path: join(SHOTS, 'ar-send.png'), fullPage: true });
    await page.getByTestId('fawran-sent').click();
    const dlg = page.getByRole('dialog', { name: 'تفاصيل التحويل' });
    await dlg.waitFor();
    await sleep(300);
    const box = await dlg.boundingBox();
    check(id, 'a sheet from the bottom on a phone', !!box && Math.abs(box.y + box.height - 844) < 2 && box.width >= 389, JSON.stringify(box));
    await page.screenshot({ path: join(SHOTS, 'ar-form.png') });
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }

  /* ───── 3a. Every way to reach the account (pay_to.methods): a corporate account's tabs, an individual account's one field ───── */
  {
    const IBAN = { type: 'iban', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG' };
    const corporate = {
      alias_mobile: null, iban: IBAN.value, account_name: 'Al Bahar Trading W.L.L.', bank_name: 'Doha Bank', account_type: 'corporate',
      methods: [
        { type: 'cr', label: 'CR number', value: '12345', copy: '12345', steps: ['Fawran', 'New beneficiary', 'Corporate', 'CR'] },
        { ...IBAN, label: 'IBAN', steps: ['Fawran', 'New beneficiary', 'Corporate', 'IBAN'] },
      ],
    };
    const id = 'corporate account, en desktop';
    const { ctx, page, errors } = await open(browser, { S: { payTo: corporate } }, `/orders/${OID}`);
    await panel(page).first().waitFor();
    const cr = page.getByTestId('fawran-method-cr');
    check(id, 'the CR row with its label and number', (await cr.count()) === 1 && /CR number\s+12345/.test(await cr.innerText()), await cr.innerText().catch(() => ''));
    const crSteps = await cr.getByTestId('fawran-steps-cr').innerText();
    check(id, 'its own steps in the bank app, the words apart', crSteps.replace(/\s+/g, ' ').trim() === 'In your bank app: Fawran New beneficiary Corporate CR', crSteps);
    check(id, 'the IBAN with its own steps', (await page.getByTestId('fawran-steps-iban').innerText()).includes('Corporate') && (await page.getByTestId('fawran-steps-iban').innerText()).includes('IBAN'));
    check(id, 'no shared steps line, no mobile row', (await page.getByTestId('fawran-steps').count()) === 0 && (await page.getByTestId('fawran-method-mobile').count()) === 0);
    check(id, '"any one of these"', (await page.getByText('Use any one of these, whichever your bank app offers.').count()) === 1);
    await cr.getByRole('button', { name: 'Copy: CR number' }).click();
    await page.getByTestId('fawran-method-iban').getByRole('button', { name: 'Copy: IBAN' }).click();
    const copied = await page.evaluate(() => window.__copied);
    check(id, 'copying the CR row copies 12345, the IBAN row the IBAN in one block', JSON.stringify(copied) === JSON.stringify(['12345', 'QA58DOHB00001234567890ABCDEFG']), JSON.stringify(copied));
    check(id, 'the chevrons point right', (await cr.locator('svg.lucide-chevron-right').count()) === 3);
    await page.screenshot({ path: join(SHOTS, 'en-corporate.png'), fullPage: true });
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }
  {
    const steps = ['فوران', 'مستفيد جديد', 'فرد', 'رقم الجوال/الآيبان/الاسم المستعار'];
    const individual = {
      alias_mobile: '+974 5555 1234', iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Home & Living W.L.L.', bank_name: 'Doha Bank', account_type: 'individual',
      methods: [
        { type: 'mobile', label: 'رقم جوال فوران', value: '+974 5555 1234', copy: '55551234', steps },
        { type: 'alias', label: 'الاسم المستعار في فوران', value: 'ALBAHAR', copy: 'ALBAHAR', steps },
        { type: 'iban', label: 'رقم الآيبان', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps },
      ],
    };
    const id = 'individual account, ar phone';
    const { ctx, page, errors } = await open(browser, { lang: 'ar', S: { payTo: individual } }, `/orders/${OID}`, { w: 390, h: 844 });
    await panel(page).first().waitFor();
    check(id, 'three ways, in the server\'s order', (await page.locator('[data-testid^=fawran-method-]').evaluateAll((els) => els.map((e) => e.dataset.testid)).then((ids) => ids.join(','))) === 'fawran-method-mobile,fawran-method-alias,fawran-method-iban');
    check(id, 'the steps once, under the list', (await page.getByTestId('fawran-steps').count()) === 1 && (await page.locator('[data-testid^=fawran-steps-]').count()) === 0);
    check(id, 'in Arabic, the chevrons pointing left', (await page.getByTestId('fawran-steps').innerText()).startsWith('في تطبيق البنك:') && (await page.getByTestId('fawran-steps').locator('svg.lucide-chevron-left').count()) === 3);
    const order = await page.getByTestId('fawran-steps').evaluate((el) => {
      // Each step's first line piece against the previous step's last one: on the same line it is to the left; otherwise on a lower line.
      const pieces = [...el.querySelectorAll('bdi')].map((b) => [...b.getClientRects()].map((r) => ({ top: Math.round(r.top), left: Math.round(r.left), right: Math.round(r.right) })));
      const ok = pieces.every((p, i) => !i || p[0].top > pieces[i - 1].at(-1).top + 2 || p[0].right <= pieces[i - 1].at(-1).left + 1);
      return { ok, pieces: JSON.stringify(pieces) };
    });
    check(id, 'the steps read right to left, in order', order.ok, order.pieces);
    await page.getByTestId('fawran-method-alias').getByRole('button', { name: 'نسخ: الاسم المستعار في فوران' }).click();
    check(id, 'the alias is copied', JSON.stringify(await page.evaluate(() => window.__copied)) === JSON.stringify(['ALBAHAR']));
    check(id, 'no sideways scroll', await noScroll(page));
    check(id, 'touch targets at least 44px', (await small(panel(page).first().getByRole('button'))).length === 0, (await small(panel(page).first().getByRole('button'))).join(', '));
    await page.screenshot({ path: join(SHOTS, 'ar-individual.png'), fullPage: true });
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }

  /* ───── 3b. A phone whose clock is wrong: the countdown follows the server's clock (fawran.server_now) ───── */
  for (const [name, skew, sc] of [['phone 10 minutes slow', 10, {}], ['phone 30 minutes fast', -30, {}], ['older server, no clock sent', 0, { S: { noClock: true } }]]) {
    const id = `clock: ${name}`;
    const { ctx, page, errors } = await open(browser, { dueIn: 24, skew: skew * 60_000, ...sc }, `/orders/${OID}`);
    await panel(page).first().waitFor();
    const shown = await page.getByTestId('fawran-clock').innerText();
    check(id, 'the time left is the server\'s 24 minutes', /\b2[34]:\d{2}\b/.test(shown) && !/Time’s up|time is up/i.test(shown), shown.replace(/\n/g, ' | '));
    check(id, 'the timer says it in words', /Time left to send the transfer: 2[34] minutes/.test(await page.getByRole('timer').getAttribute('aria-label')));
    check(id, '"I\'ve sent the transfer" is still there', (await page.getByTestId('fawran-sent').count()) === 1);
    check(id, 'paying another way is still offered', (await page.getByTestId('fawran-switch').count()) === 1);
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }

  /* ───── 3c. What was reported: the server's record, or (older server) what this browser sent ───── */
  {
    const { ctx, page } = await open(browser, { state: 'awaiting_verification' }, `/orders/${OID}`);
    await panel(page).first().waitFor();
    const t = (await panel(page).first().innerText()).replace(/[\u2068\u2069]/g, '');
    check('reported: server record', 'shows what the server recorded', t.includes('FT26363XYZ') && t.includes('Mariam Al-Kuwari · ending 4821') && t.includes('QNB') && t.includes('Receipt attached'), t.replace(/\n/g, ' | '));
    await ctx.close();
  }
  {
    const id = 'reported: older server';
    const { ctx, page } = await open(browser, { S: { bare: true, requireReceipt: false } }, `/orders/${OID}`);
    await page.getByTestId('fawran-sent').click();
    const dlg = page.getByRole('dialog');
    await dlg.waitFor();
    await dlg.getByLabel('Last 4 digits of the sending mobile or IBAN').fill('7310');
    await dlg.getByLabel('Bank reference (optional)').fill('REF-555');
    await dlg.getByRole('button', { name: 'Send transfer details' }).click();
    await page.waitForFunction(() => document.querySelector('[data-testid=fawran-panel]')?.getAttribute('data-state') === 'awaiting_verification', null, { timeout: 8000 });
    await sleep(300);
    const t = (await panel(page).first().innerText()).replace(/[\u2068\u2069]/g, '');
    check(id, 'falls back to what this browser sent', t.includes('REF-555') && t.includes('ending 7310'), t.replace(/\n/g, ' | '));
    await ctx.close();
  }

  /* ───── 4. Refusals and errors in plain words ───── */
  for (const [name, reply, expect] of [
    ['window passed', { status: 409, body: { message: 'Window passed', code: 'fawran_report_window_passed' }, state: 'expired' }, 'This order was cancelled'],
    ['not allowed', { status: 409, body: { message: 'Not allowed', code: 'fawran_report_not_allowed' }, state: 'awaiting_verification' }, 'We’ve received your transfer details'],
    ['validation', { status: 422, body: { message: 'The given data was invalid.', code: 'validation_failed', errors: { sender_account_hint: ['The last 4 digits must be numbers.'] } } }, 'The last 4 digits must be numbers.'],
    ['too many', { status: 429, body: { message: 'Too many', code: 'too_many_requests', context: { seconds: 600 } } }, 'Please try again in 10 minutes.'],
  ]) {
    const id = `error ${name}`;
    const { ctx, page, S } = await open(browser, { reportReplies: [reply], S: { requireReceipt: false } }, `/orders/${OID}`);
    await page.getByTestId('fawran-sent').click();
    const dlg = page.getByRole('dialog');
    await dlg.waitFor();
    await dlg.getByLabel('Last 4 digits of the sending mobile or IBAN').fill('4821');
    await dlg.getByRole('button', { name: 'Send transfer details' }).click();
    await page.getByText(expect).first().waitFor({ timeout: 8000 }).catch(() => undefined);
    check(id, `says "${expect}"`, (await page.getByText(expect).count()) >= 1);
    check(id, 'sent once', S.reports.length === 1);
    if (reply.status === 409) check(id, 'the form closes and the order is read again', (await page.getByRole('dialog').count()) === 0 && S.orderGets >= 2);
    else check(id, 'the form stays open with what was typed', (await dlg.getByLabel('Last 4 digits of the sending mobile or IBAN').inputValue()) === '4821');
    if (name === 'validation') check(id, 'the message sits on its field', (await dlg.getByLabel('Last 4 digits of the sending mobile or IBAN').getAttribute('aria-invalid')) === 'true');
    await ctx.close();
  }

  /* ───── 5. Not confirmed: the reason, what to do, pay another way ───── */
  for (const [lang, w] of [['en', 390], ['ar', 1280]]) {
    const id = `rejected ${lang} ${w}`;
    const { ctx, page, S, errors } = await open(browser, { lang, state: 'rejected' }, `/orders/${OID}`, { w });
    await panel(page).first().waitFor();
    const t = await panel(page).first().innerText();
    check(id, 'title, reason and the team note', lang === 'en' ? t.includes('Transfer not confirmed') && t.includes('Reference did not match') && t.includes('We could not find AB100024 in the transfer note.') : t.includes('لم يتم تأكيد التحويل') && t.includes('تعذّرت مطابقة رقم الطلب'));
    check(id, 'what to do and until when the items are held', lang === 'en' ? t.includes('send the details again with the bank’s reference number') && /We’re holding your items until/.test(t) : /نحتفظ بمنتجاتكم حتى/.test(t));
    check(id, 'send again', (await page.getByTestId('fawran-again').count()) === 1);
    check(id, 'badge says not confirmed', (await page.getByText(lang === 'en' ? 'Transfer not confirmed' : 'لم يتم تأكيد التحويل').count()) >= 2);
    if (lang === 'en') await page.screenshot({ path: join(SHOTS, 'en-rejected.png'), fullPage: true });
    await page.getByTestId('fawran-switch').click();
    const dlg = page.getByRole('alertdialog');
    await dlg.waitFor();
    check(id, 'the switch says not to send a transfer', (await dlg.innerText()).includes(lang === 'en' ? 'Please don’t send a Fawran transfer for this order.' : 'يُرجى عدم إرسال تحويل فوران لهذا الطلب.'));
    await dlg.getByRole('button', { name: lang === 'en' ? 'Confirm pay on delivery' : 'تأكيد الدفع عند الاستلام' }).click();
    await page.waitForFunction(() => !document.querySelector('[data-testid=fawran-panel]'), null, { timeout: 8000 }).catch(() => undefined);
    check(id, 'switched to cash on delivery; the panel goes', S.switches[0]?.payment_method === 'cod' && (await panel(page).count()) === 0);
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }

  /* ───── 6. Expired, the side window and the orders list ───── */
  {
    const { ctx, page } = await open(browser, { state: 'expired' }, `/orders/${OID}`);
    await panel(page).first().waitFor();
    const t = await panel(page).first().innerText();
    check('expired', 'cancelled explanation and whom to contact', t.includes('This order was cancelled') && t.includes('Already sent the money?') && (await panel(page).getByRole('link', { name: 'Contact us' }).count()) === 1);
    await ctx.close();
  }
  {
    const id = 'side window + list';
    const { ctx, page, errors } = await open(browser, {}, '/account/orders', { w: 1280 });
    await page.getByText('Waiting for your transfer').first().waitFor({ timeout: 10_000 });
    check(id, 'the orders list says the transfer is awaited', true);
    await page.getByRole('link', { name: /AB100024/ }).first().click();
    const win = page.getByRole('dialog');
    await win.getByTestId('fawran-panel').waitFor({ timeout: 10_000 });
    check(id, 'the panel in the side window', (await win.getByTestId('fawran-panel').getAttribute('data-state')) === 'awaiting_transfer');
    check(id, 'no card "Pay now" in the footer', (await win.getByRole('button', { name: /Pay now/ }).count()) === 0);
    await page.screenshot({ path: join(SHOTS, 'en-drawer.png') });
    check(id, 'no console errors', errors.length === 0, errors.slice(0, 2).join(' | '));
    await ctx.close();
  }
} finally {
  await browser.close();
}
console.log(failures ? `\n${failures} check(s) failed` : '\nAll checks passed');
process.exit(failures ? 1 : 0);
