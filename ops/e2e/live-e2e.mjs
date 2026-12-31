#!/usr/bin/env node
// Live end-to-end test of the three apps against the real server, run ON the server host (Node 20+, no packages).
//
//   node ops/e2e/live-e2e.mjs flows     # orders: cash delivery, Fawran (not received -> cash, confirmed), pickup, error cases
//   node ops/e2e/live-e2e.mjs speed     # response times of the app and store endpoints, and under parallel load
//
// It acts exactly like the apps (same endpoints, same bodies): the customer app for a test customer, the branch app for a branch
// account and the driver app for a driver, chosen with E2E_CUSTOMER / E2E_STAFF / E2E_DRIVER (and E2E_CASHIER, a branch account that may take
// payment at the counter, optional) (md5 prefixes of their e-mail or
// phone, so no personal data is written here). Each gets a 2-hour token minted inside the app container; tokens stay in this
// process, are never printed and are deleted at the end. The driver's duty and the customer's cart are put back as they were.
// It listens on the same live channels as the apps (Reverb) and reports what arrived and how fast. Exit code 1 if a check failed.
import { execFileSync } from 'node:child_process';

const BASE = process.env.E2E_BASE ?? 'https://albahar.atharqatar.net';
const COMPOSE_DIR = process.env.E2E_COMPOSE_DIR ?? '/var/www/_sites/albahar-app/compose';
const PROJECT = process.env.E2E_PROJECT ?? 'sp-albahar-app';
const WHO = { customer: process.env.E2E_CUSTOMER, staff: process.env.E2E_STAFF, driver: process.env.E2E_DRIVER, cashier: process.env.E2E_CASHIER };
const BRANCH_CODE = process.env.E2E_BRANCH ?? 'MRK';
const UA = 'Mozilla/5.0 (Linux; Android 14) AlBaharLiveE2E/1.0';
const TOKEN_NAME = 'e2e-live-test';

const results = [];
const t0 = Date.now();
const since = new Date().toISOString();
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (...a) => console.log(`[+${((Date.now() - t0) / 1000).toFixed(1)}s]`, ...a);

function check(name, ok, detail = '') {
  results.push({ name, ok: !!ok, detail: String(detail ?? '') });
  log(ok ? 'PASS' : 'FAIL', name, detail ? `- ${detail}` : '');
  return !!ok;
}

// ── server side (inside the app container) ──────────────────────────────────────────────────────────────────────────────
function php(body) {
  const code = `<?php require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
use Illuminate\\Support\\Facades\\DB;
try { ${body} } catch (Throwable $e) { echo "E2E_JSON:", json_encode(['error' => get_class($e).': '.substr($e->getMessage(), 0, 300)]); }`;
  let out;
  try {
    out = execFileSync('docker', ['compose', '-p', PROJECT, 'exec', '-T', 'app', 'php'], { cwd: COMPOSE_DIR, input: code, encoding: 'utf8', maxBuffer: 64e6 });
  } catch (e) {
    throw new Error(`server script failed: ${String(e.stdout ?? '').slice(-400)} ${String(e.stderr ?? '').slice(-200)}`);
  }
  const line = out.split('\n').find((l) => l.startsWith('E2E_JSON:'));
  if (!line) throw new Error('server script printed no result');
  const data = JSON.parse(line.slice(9));
  if (data?.error) throw new Error(data.error);
  return data;
}

function setup() {
  return php(`
    $pick = fn ($h) => App\\Domain\\Identity\\Models\\User::query()->whereRaw('left(md5(coalesce(email, phone)), 6) = ?', [$h])->firstOrFail();
    $exp = now()->addHours(2);
    $out = [];
    foreach (json_decode('${JSON.stringify({ customer: [WHO.customer, 'customer'], staff: [WHO.staff, 'staff'], driver: [WHO.driver, 'staff'], ...(WHO.cashier ? { cashier: [WHO.cashier, 'staff'] } : {}) })}', true) as $k => [$h, $ab]) {
      $u = $pick($h);
      $out[$k] = ['id' => $u->id, 'token' => $u->createToken('${TOKEN_NAME}', [$ab], $exp)->plainTextToken];
    }
    $b = App\\Domain\\Branches\\Models\\Branch::where('code', '${BRANCH_CODE}')->firstOrFail();
    $out['branch_id'] = $b->id;
    $out['address_id'] = DB::table('user_addresses')->where('user_id', $out['customer']['id'])->whereNull('deleted_at')->orderByDesc('is_default')->value('id');
    $out['variants'] = DB::table('branch_inventory as i')->join('product_variants as v', 'v.id', '=', 'i.product_variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
      ->where('i.branch_id', $b->id)->whereRaw('i.on_hand - i.reserved >= 5')->where('p.status', 'active')
      ->orderBy('v.price')->limit(6)->pluck('v.id');
    $img = imagecreatetruecolor(600, 1000); imagefill($img, 0, 0, imagecolorallocate($img, 236, 240, 245));
    imagestring($img, 5, 200, 480, 'E2E TEST', imagecolorallocate($img, 20, 40, 80));
    ob_start(); imagejpeg($img, null, 80); $out['jpeg'] = base64_encode(ob_get_clean());
    echo 'E2E_JSON:', json_encode($out);`);
}

function revokeTokens() {
  return php(`echo 'E2E_JSON:', json_encode(['deleted' => DB::table('personal_access_tokens')->where('name', '${TOKEN_NAME}')->delete()]);`);
}

function notificationAudit(ids) {
  return php(`
    $ids = json_decode('${JSON.stringify(ids)}', true); $since = '${since}';
    $inbox = DB::table('notifications')->whereIn('user_id', array_values($ids))->where('created_at', '>=', $since)->get(['user_id', 'event']);
    $logs = DB::table('notification_logs')->whereIn('user_id', array_values($ids))->where('created_at', '>=', $since)->get(['user_id', 'event', 'channel', 'status', 'error']);
    $who = array_flip($ids);
    echo 'E2E_JSON:', json_encode([
      'inbox' => $inbox->map(fn ($r) => ['app' => $who[$r->user_id], 'event' => $r->event])->values(),
      'logs' => $logs->map(fn ($r) => ['app' => $who[$r->user_id], 'event' => $r->event, 'channel' => $r->channel, 'status' => $r->status, 'error' => $r->error ? substr($r->error, 0, 120) : null])->values(),
      'devices' => DB::table('user_devices')->whereIn('user_id', array_values($ids))->whereNull('disabled_at')->get(['user_id', 'app', 'notification_permission'])
        ->map(fn ($d) => ['app' => $who[$d->user_id], 'device_app' => $d->app, 'permission' => $d->notification_permission])->values(),
    ]);`);
}

function serverErrors() {
  return php(`
    $path = storage_path('logs/laravel.log'); $since = strtotime('${since}'); $hits = [];
    if (is_file($path)) {
      $fh = fopen($path, 'r'); fseek($fh, max(0, filesize($path) - 4000000));
      while (($line = fgets($fh)) !== false) {
        if (preg_match('/^\\[(\\d{4}-\\d\\d-\\d\\d \\d\\d:\\d\\d:\\d\\d)\\] \\w+\\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.{0,220})/', $line, $m) && strtotime($m[1].' UTC') >= $since
          && ! str_contains($line, 'Standard input code')) { $hits[] = $m[1].' '.$m[2].' '.$m[3]; }
      }
    }
    echo 'E2E_JSON:', json_encode(['errors' => array_slice($hits, -40)]);`);
}

// ── HTTP, as the apps call it ───────────────────────────────────────────────────────────────────────────────────────────
const timings = [];
async function call(method, path, { token, json, form, headers = {}, label } = {}) {
  const h = { 'User-Agent': UA, Accept: 'application/json', 'Accept-Language': 'ar', ...headers };
  if (token) h.Authorization = `Bearer ${token}`;
  let body;
  if (json !== undefined) { h['Content-Type'] = 'application/json'; body = JSON.stringify(json); }
  if (form) body = form;
  const start = performance.now();
  let res; let text = '';
  try {
    res = await fetch(BASE + path, { method, headers: h, body, redirect: 'manual' });
    text = await res.text();
  } catch (e) {
    timings.push({ label: label ?? `${method} ${path}`, ms: performance.now() - start, status: 0 });
    return { status: 0, ms: performance.now() - start, data: null, text: String(e?.cause?.message ?? e.message) };
  }
  const ms = performance.now() - start;
  timings.push({ label: label ?? `${method} ${path.split('?')[0]}`, ms, status: res.status });
  let data = null;
  try { data = JSON.parse(text); } catch { /* html or empty */ }
  if (res.status >= 500) check(`no server error on ${method} ${path.split('?')[0]}`, false, `${res.status} ${text.slice(0, 160)}`);
  if (/SQLSTATE|stack trace|vendor\/laravel/i.test(text)) check(`no internals leaked by ${method} ${path.split('?')[0]}`, false, text.slice(0, 160));
  return { status: res.status, ms, data, text };
}
const jpegBlob = (b64) => new Blob([Buffer.from(b64, 'base64')], { type: 'image/jpeg' });

// ── live channels (Reverb, Pusher protocol), as the apps listen ─────────────────────────────────────────────────────────
const events = [];
async function listen(app, token, channels) {
  const cfg = (await call('GET', '/api/v1/realtime-config')).data?.data;
  if (!cfg?.key) return check(`${app}: realtime is configured`, false, 'no key');
  const url = `${cfg.socket.scheme}://${cfg.socket.host}:${cfg.socket.port}${cfg.socket.path}/${cfg.key}?protocol=7&client=e2e&version=1.0&flash=false`;
  return new Promise((resolve) => {
    const ws = new WebSocket(url);
    const done = setTimeout(() => { check(`${app}: live connection opens`, false, 'timeout'); resolve(null); }, 10000);
    ws.onmessage = async (m) => {
      const msg = JSON.parse(m.data);
      if (msg.event === 'pusher:connection_established') {
        const socketId = JSON.parse(msg.data).socket_id;
        for (const ch of channels) {
          const a = await call('POST', '/api/v1/broadcasting/auth', { token, json: { socket_id: socketId, channel_name: ch }, label: 'POST broadcasting/auth' });
          if (!check(`${app}: may listen on ${ch.replace(/\.[0-9a-f-]{36}$/, '.{id}')}`, a.status === 200 && a.data?.auth, `HTTP ${a.status}`)) continue;
          ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { auth: a.data.auth, channel: ch } }));
        }
        clearTimeout(done);
        resolve(ws);
      } else if (msg.event === 'pusher:ping') {
        ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
      } else if (!msg.event?.startsWith('pusher')) {
        events.push({ app, channel: msg.channel, event: msg.event, at: Date.now(), data: msg.data });
      }
    };
    ws.onerror = () => {};
  });
}
// The first live event for [app] after [after] whose name matches [re] and mentions [needle] (an order id or number), waiting up to [ms].
async function eventFor(app, re, needle, after, ms = 12000) {
  const until = Date.now() + ms;
  while (Date.now() < until) {
    const e = events.find((x) => x.app === app && x.at >= after && re.test(x.event) && (!needle || String(x.data).includes(needle)));
    if (e) return { ...e, lag: e.at - after };
    await sleep(150);
  }
  return null;
}

// ── the flows ───────────────────────────────────────────────────────────────────────────────────────────────────────────
async function flows(ctx) {
  const C = ctx.customer.token; const S = ctx.staff.token; const D = ctx.driver.token; const B = ctx.branch_id;
  const sockets = [
    await listen('customer', C, [`private-users.${ctx.customer.id}`]),
    await listen('staff', S, [`private-branches.${B}`]),
    await listen('driver', D, [`private-drivers.${ctx.driver.id}`, `private-users.${ctx.driver.id}`]),
  ];

  // The customer's cart is kept aside and put back at the end.
  const cart0 = (await call('GET', '/api/v1/cart', { token: C })).data?.data;
  const keep = (cart0?.items ?? []).map((i) => ({ variant_id: i.variant_id ?? i.variant?.id, quantity: i.quantity })).filter((i) => i.variant_id);
  const clearCart = async () => {
    const cur = (await call('GET', '/api/v1/cart', { token: C })).data?.data;
    for (const i of cur?.items ?? []) await call('DELETE', `/api/v1/cart/items/${i.id}`, { token: C });
  };
  await clearCart();

  // Access rules: each app only reaches its own endpoints.
  check('a signed-out request to orders is refused (401)', (await call('GET', '/api/v1/orders')).status === 401);
  check('the customer token cannot open the branch overview (403)', (await call('GET', `/api/v1/admin/dispatch/overview?branch_id=${B}`, { token: C })).status === 403);
  check('a staff token cannot use the customer cart (403)', (await call('GET', '/api/v1/cart', { token: S })).status === 403);
  check('an unknown product answers 404', (await call('GET', '/api/v1/products/e2e-no-such-product-xyz')).status === 404);

  let variant = null;
  for (const v of ctx.variants) {
    const r = await call('POST', '/api/v1/cart/items', { token: C, json: { variant_id: v, quantity: 1 } });
    if (r.status === 201 || r.status === 200) { variant = v; break; }
  }
  if (!check('a product in stock goes into the cart', variant, `${ctx.variants.length} candidates`)) return finish();
  check('quantity 0 is refused (422)', (await call('POST', '/api/v1/cart/items', { token: C, json: { variant_id: variant, quantity: 0 } })).status === 422);
  const huge = await call('POST', '/api/v1/cart/items', { token: C, json: { variant_id: variant, quantity: 9999 } });
  check('an impossible quantity is refused with a reason', [409, 422].includes(huge.status), `HTTP ${huge.status} ${huge.data?.code ?? huge.data?.message ?? ''}`);
  await clearCart();

  const place = async (opts, method, label) => {
    await clearCart();
    await call('POST', '/api/v1/cart/items', { token: C, json: { variant_id: variant, quantity: 1 } });
    const q = await call('POST', '/api/v1/checkout/quote', { token: C, json: { ...opts, payment_method: method } });
    if (!check(`${label}: quote`, q.status === 200 && q.data?.data?.quote_hash && !(q.data?.data?.errors?.length), `HTTP ${q.status} ${q.data?.code ?? ''} ${(q.data?.data?.errors ?? []).map((e) => e.code).join(',')}`)) return null;
    const key = crypto.randomUUID();
    const p = await call('POST', '/api/v1/checkout/orders', { token: C, json: { ...opts, payment_method: method, quote_hash: q.data.data.quote_hash, customer_notes: 'E2E live test - please ignore' }, headers: { 'Idempotency-Key': key } });
    if (!check(`${label}: order placed`, p.status === 201, `HTTP ${p.status} ${p.data?.code ?? ''} ${p.data?.message ?? ''} in ${p.ms.toFixed(0)} ms`)) return null;
    const order = p.data.data.order;
    const again = await call('POST', '/api/v1/checkout/orders', { token: C, json: { ...opts, payment_method: method, quote_hash: q.data.data.quote_hash }, headers: { 'Idempotency-Key': key } });
    check(`${label}: the same tap twice makes one order`, [200, 201].includes(again.status) && again.data?.data?.order?.id === order.id, `HTTP ${again.status}`);
    ctx.orders.push(order.number);
    const placedAt = Date.now() - p.ms - 200;
    await sleep(6000); // a person needs a moment before acting; the branch is told on the queue meanwhile
    return { ...order, placedAt };
  };
  const total = (o) => { const g = o?.grand_total ?? o?.totals?.grand_total; return String(g?.amount ?? g); };
  const detail = async (id) => (await call('GET', `/api/v1/orders/${id}`, { token: C })).data?.data;
  const partOf = (o) => (o.fulfillments ?? [])[0]?.id;
  const step = async (fid, status) => {
    const r = await call('POST', `/api/v1/admin/fulfillments/${fid}/transition`, { token: S, json: { status } });
    return check(`branch: ${status}`, r.status === 200, `HTTP ${r.status} ${r.data?.code ?? ''}`);
  };
  const inQueue = async (stage, number) => ((await call('GET', `/api/v1/admin/dispatch/queue?stage=${stage}&branch_id=${B}`, { token: S })).data?.data ?? []).some((r) => JSON.stringify(r).includes(number));

  const deliver = async (o, label, codAmount) => {
    const fid = partOf(await detail(o.id));
    await step(fid, 'accepted');
    const custEvt = await eventFor('customer', /./, o.id, Date.now() - 1500, 8000);
    check(`${label}: the customer app hears "accepted" live`, custEvt, custEvt ? `${custEvt.event} after ${custEvt.lag} ms` : 'nothing in 8 s');
    await step(fid, 'preparing');
    const cancelLate = await call('POST', `/api/v1/orders/${o.id}/cancel`, { token: C, json: { reason: 'changed_mind' } });
    check(`${label}: the customer cannot cancel once it is being prepared`, cancelLate.status >= 400 && cancelLate.status < 500 || cancelLate.data?.data?.status === 'cancellation_requested', `HTTP ${cancelLate.status} ${cancelLate.data?.code ?? cancelLate.data?.data?.status ?? ''}`);
    await step(fid, 'ready');
    const before = Date.now();
    const a = await call('POST', `/api/v1/admin/dispatch/fulfillments/${fid}/assign`, { token: S, json: { driver_id: ctx.driver.id } });
    check(`${label}: branch assigns the driver`, a.status === 200, `HTTP ${a.status} ${a.data?.code ?? a.data?.message ?? ''}`);
    const drvEvt = await eventFor('driver', /./, o.number, before, 10000) ?? await eventFor('driver', /./, o.id, before, 1000);
    check(`${label}: the driver app hears the new job live`, drvEvt, drvEvt ? `${drvEvt.event} after ${drvEvt.lag} ms` : 'nothing in 10 s');
    const jobs = (await call('GET', '/api/v1/admin/dispatch/driver/jobs?scope=active', { token: D })).data?.data ?? [];
    const job = jobs.find((j) => JSON.stringify(j).includes(o.number));
    if (!check(`${label}: the job is in the driver's list`, job, `${jobs.length} jobs`)) return;
    const early = await call('POST', `/api/v1/admin/deliveries/${job.id}/deliver`, { token: D, form: new FormData() });
    check(`${label}: "delivered" before pick-up is refused (409)`, early.status === 409, `HTTP ${early.status} ${early.data?.code ?? ''}`);
    for (const act of ['accept', 'pickup', 'out-for-delivery']) {
      const r = await call('POST', `/api/v1/admin/deliveries/${job.id}/${act}`, { token: D, json: { latitude: 25.3857, longitude: 51.5276 }, headers: { 'Idempotency-Key': crypto.randomUUID() } });
      check(`${label}: driver ${act}`, r.status === 200, `HTTP ${r.status} ${r.data?.code ?? r.data?.message ?? ''}`);
    }
    const f = new FormData();
    f.append('recipient_name', 'E2E Test'); f.append('latitude', '25.3857'); f.append('longitude', '51.5276'); f.append('accuracy', '8'); f.append('answers_assembly', '1');
    f.append('proof', jpegBlob(ctx.jpeg), 'proof.jpg');
    if (codAmount) { f.append('cod[tender]', 'cash'); f.append('cod[amount]', codAmount); }
    const d = await call('POST', `/api/v1/admin/deliveries/${job.id}/deliver`, { token: D, form: f, headers: { 'Idempotency-Key': crypto.randomUUID() } });
    check(`${label}: driver delivers${codAmount ? ` and collects QAR ${codAmount}` : ''}`, d.status === 200, `HTTP ${d.status} ${d.data?.code ?? d.data?.message ?? ''}`);
    await sleep(1500);
    const end = await detail(o.id);
    check(`${label}: the customer sees it delivered and paid`, ['delivered', 'completed'].includes(end?.status) && end?.payment_status === 'paid', `${end?.status}/${end?.payment_status}`);
    const tl = await call('GET', `/api/v1/orders/${o.id}/timeline`, { token: C });
    check(`${label}: the timeline lists the steps`, tl.status === 200 && (tl.data?.data?.length ?? tl.data?.data?.events?.length ?? 0) >= 3, `HTTP ${tl.status}`);
    const inv = await call('GET', `/api/v1/orders/${o.id}/invoice`, { token: C, headers: { Accept: 'application/pdf' } });
    check(`${label}: the invoice PDF downloads`, inv.status === 200 && inv.text.startsWith('%PDF'), `HTTP ${inv.status}`);
  };

  // The driver goes on duty for the test (put back afterwards).
  const me = (await call('GET', '/api/v1/admin/dispatch/driver', { token: D })).data?.data;
  ctx.driverWasOnDuty = !!(me?.on_duty ?? me?.duty?.on_duty);
  const duty = await call('PUT', '/api/v1/admin/dispatch/driver/duty', { token: D, json: { on_duty: true, latitude: 25.3714, longitude: 51.5260 } });
  check('driver goes on duty', duty.status === 200, `HTTP ${duty.status} ${duty.data?.code ?? ''}`);

  // Delivery needs a time slot on live, as in the app: the first one still open today or in the next days.
  ctx.slot = null;
  for (let d = 0; d < 5 && !ctx.slot; d++) {
    const date = new Date(Date.now() + 3 * 3600e3 + d * 86400e3).toISOString().slice(0, 10); // Qatar date
    const slots = (await call('GET', `/api/v1/branches/${ctx.branch_id}/delivery-slots?date=${date}`)).data?.data ?? [];
    const open = slots.find((s) => s.available > 0 && !s.is_full && !s.unavailable_reason);
    if (open) ctx.slot = { delivery_slot_id: open.id, delivery_date: open.date };
  }
  check('a delivery slot is open in the next days', !!ctx.slot, ctx.slot ? `${ctx.slot.delivery_date}` : 'none');
  const delivery = { address_id: ctx.address_id, fulfillment_type: 'delivery', no_alternate_phone: true, ...(ctx.slot ?? {}) };

  // 1. Cash on delivery, the whole way.
  const cod = await place(delivery, 'cod', 'cash order');
  if (cod) {
    const staffEvt = await eventFor('staff', /./, cod.number, cod.placedAt, 10000) ?? await eventFor('staff', /./, cod.id, cod.placedAt, 1000);
    check('cash order: the branch app hears the new order live', staffEvt, staffEvt ? `${staffEvt.event} after ${staffEvt.lag} ms` : 'nothing in 10 s');
    check('cash order: it is in the branch "New" list', await inQueue('new', cod.number));
    const ov = (await call('GET', `/api/v1/admin/dispatch/overview?branch_id=${B}`, { token: S })).data?.data;
    check('cash order: the branch home counts it', (ov?.new ?? 0) >= 1, `new=${ov?.new}`);
    await deliver(cod, 'cash order', total(cod));
  }

  // 2. Fawran, the money did not arrive: report -> "not received" -> switched to cash -> cancelled by the branch.
  const fa = await place(delivery, 'fawran', 'Fawran order A');
  if (fa) {
    check('Fawran A: waits for payment, not in the branch "New" list', !(await inQueue('new', fa.number)) && fa.status === 'pending_payment', fa.status);
    const ov = (await call('GET', `/api/v1/admin/dispatch/overview?branch_id=${B}`, { token: S })).data?.data;
    check('Fawran A: the branch home shows the orders waiting for payment', (ov?.awaiting_payment ?? -1) >= 1, ov && 'awaiting_payment' in ov ? `awaiting_payment=${ov.awaiting_payment}` : 'not on the live server yet (waiting for deploy)');
    const report = async (amount) => {
      const f = new FormData();
      for (const [k, v] of Object.entries({ sender_name: 'E2E Test', sender_account_hint: '4321', sender_bank: 'QNB', bank_reference: `E2E${Date.now() % 1e6}`, reported_amount: amount, sent_at: new Date(Date.now() - 120000).toISOString() })) f.append(k, v);
      f.append('receipt', jpegBlob(ctx.jpeg), 'transfer.jpg');
      return call('POST', `/api/v1/orders/${fa.id}/fawran-transfer`, { token: C, form: f });
    };
    // The customer reports a transfer of the wrong amount: accepted on purpose (the bank decides), shown to the branch with both amounts.
    const ok = await report('1.00');
    check('Fawran A: the customer reports the transfer with the receipt', [200, 201].includes(ok.status), `HTTP ${ok.status} ${ok.data?.code ?? ok.data?.message ?? ''}`);
    const twice = await report(total(fa));
    check('Fawran A: a second report while one waits is refused (409)', twice.status === 409, `HTTP ${twice.status} ${twice.data?.code ?? ''}`);
    const list = (await call('GET', `/api/v1/admin/fawran-transfers?branch_id=${B}`, { token: S })).data?.data ?? [];
    const tr = list.find((x) => JSON.stringify(x).includes(fa.number));
    if (check('Fawran A: the branch sees the report', tr, `${list.length} in the list`)) {
      const amt = (m) => String(m?.amount ?? m);
      check('Fawran A: the branch sees the reported amount differs from the order', amt(tr.reported_amount) !== amt(tr.expected_amount ?? tr.amount_due ?? tr.order?.grand_total), `reported ${amt(tr.reported_amount)} / expected ${amt(tr.expected_amount ?? tr.amount_due ?? tr.order?.grand_total)}`);
      const rj = await call('POST', `/api/v1/admin/fawran-transfers/${tr.id}/reject`, { token: S, json: { reason: 'not_received', note: 'E2E test' } });
      check('Fawran A: branch marks "not received"', rj.status === 200, `HTTP ${rj.status} ${rj.data?.code ?? ''}`);
      const sw = await call('POST', `/api/v1/admin/orders/${fa.id}/payment-method`, { token: S, json: { method: 'cod', note: 'Fawran transfer not received' } });
      check('Fawran A: branch switches it to cash on delivery', sw.status === 200, `HTTP ${sw.status} ${sw.data?.code ?? sw.data?.message ?? ''}`);
      await sleep(800);
      const after = await detail(fa.id);
      check('Fawran A: now cash, and in the branch "New" list', after?.payment_method === 'cod' && await inQueue('new', fa.number), `${after?.payment_method}/${after?.status}`);
    }
    const cx = await call('POST', `/api/v1/admin/orders/${fa.id}/cancel`, { token: S, json: { reason_code: 'other', reason: 'E2E live test order' } });
    check('Fawran A: the branch can cancel it', cx.status === 200, `HTTP ${cx.status} ${cx.data?.code ?? cx.data?.message ?? ''}`);
    const paid = await call('POST', `/api/v1/orders/${fa.id}/payments`, { token: C, json: { method: 'sadad' }, headers: { 'Idempotency-Key': crypto.randomUUID() } });
    check('SADAD: paying a cancelled order is refused cleanly', paid.status >= 400 && paid.status < 500 && paid.data?.code !== 'idempotency_key_required', `HTTP ${paid.status} ${paid.data?.code ?? ''}`);
  }

  // 3. Fawran, the money arrived: report -> confirmed by the branch -> delivered (nothing to collect).
  const fb = await place(delivery, 'fawran', 'Fawran order B');
  if (fb) {
    const f = new FormData();
    for (const [k, v] of Object.entries({ sender_name: 'E2E Test', sender_account_hint: '4321', sender_bank: 'QNB', bank_reference: `E2F${Date.now() % 1e6}`, reported_amount: total(fb), sent_at: new Date(Date.now() - 60000).toISOString() })) f.append(k, v);
    f.append('receipt', jpegBlob(ctx.jpeg), 'transfer.jpg');
    const rep = await call('POST', `/api/v1/orders/${fb.id}/fawran-transfer`, { token: C, form: f });
    check('Fawran B: transfer reported', [200, 201].includes(rep.status), `HTTP ${rep.status}`);
    const list = (await call('GET', `/api/v1/admin/fawran-transfers?branch_id=${B}`, { token: S })).data?.data ?? [];
    const tr = list.find((x) => JSON.stringify(x).includes(fb.number));
    if (tr) {
      const short = await call('POST', `/api/v1/admin/fawran-transfers/${tr.id}/verify`, { token: S, json: { received_amount: '0.50', confirm_checked_bank: true } });
      check('Fawran B: confirming less than the order is refused', short.status >= 400 && short.status < 500, `HTTP ${short.status} ${short.data?.code ?? ''}`);
      const v = await call('POST', `/api/v1/admin/fawran-transfers/${tr.id}/verify`, { token: S, json: { received_amount: total(fb), confirm_checked_bank: true, note: 'E2E test' } });
      check('Fawran B: branch confirms the money arrived', v.status === 200, `HTTP ${v.status} ${v.data?.code ?? ''}`);
      const twice = await call('POST', `/api/v1/admin/fawran-transfers/${tr.id}/verify`, { token: S, json: { received_amount: total(fb), confirm_checked_bank: true } });
      check('Fawran B: a second decision is refused (409)', twice.status === 409, `HTTP ${twice.status} ${twice.data?.code ?? ''}`);
      const sw = await call('POST', `/api/v1/admin/orders/${fb.id}/payment-method`, { token: S, json: { method: 'cod' } });
      check('Fawran B: a paid order cannot be switched to cash', sw.status === 409, `HTTP ${sw.status} ${sw.data?.code ?? ''}`);
      const paidNow = await detail(fb.id);
      check('Fawran B: paid and in the branch "New" list', paidNow?.payment_status === 'paid' && await inQueue('new', fb.number), `${paidNow?.status}/${paidNow?.payment_status}`);
      await deliver(fb, 'Fawran B', null);
    } else check('Fawran B: the branch sees the report', false);
  }

  // 4. Pickup, paid at the counter.
  const pk = await place({ fulfillment_type: 'pickup', branch_id: B }, 'pay_at_pickup', 'pickup order');
  if (pk) {
    const fid = partOf(await detail(pk.id));
    await step(fid, 'accepted');
    await step(fid, 'preparing');
    const rd = await call('POST', `/api/v1/admin/fulfillments/${fid}/pickup-ready`, { token: S });
    check('pickup: branch marks it ready for collection', rd.status === 200, `HTTP ${rd.status} ${rd.data?.code ?? ''}`);
    const pass = (await call('GET', `/api/v1/orders/${pk.id}/fulfillments/${fid}/pickup-pass`, { token: C })).data?.data;
    check('pickup: the customer has the QR pass and short code', pass?.manual_code, pass?.manual_code ? 'code present' : 'no code');
    const bad = await call('POST', '/api/v1/admin/pickup/verify', { token: S, json: { code: 'AAA-AAAA', branch_id: B } });
    check('pickup: a wrong code is refused', bad.status === 422, `HTTP ${bad.status}`);
    const ver = await call('POST', '/api/v1/admin/pickup/verify', { token: S, json: { code: pass?.manual_code, branch_id: B } });
    check('pickup: the counter accepts the right code', ver.status === 200 && ver.data?.data?.result === 'success', `HTTP ${ver.status} ${ver.data?.data?.result ?? ''}`);
    const resId = ver.data?.data?.reservation?.id ?? ver.data?.data?.reservation_id ?? ver.data?.data?.pickup?.id ?? (await detail(pk.id))?.fulfillments?.[0]?.pickup?.id;
    const money = { collection: { tender: 'cash', amount: total(pk) } };
    let ho = await call('POST', `/api/v1/admin/pickup/${resId}/handover`, { token: S, json: money });
    if (ho.status === 403) {
      // An account that hands over but takes no money must be told so in plain words, and a colleague who can take payment finishes it.
      check('pickup: an account without cash rights is told so clearly', ho.data?.code === 'pickup_collect_not_allowed', `HTTP ${ho.status} ${ho.data?.code ?? ''}`);
      if (ctx.cashier) ho = await call('POST', `/api/v1/admin/pickup/${resId}/handover`, { token: ctx.cashier.token, json: money });
    }
    check('pickup: handed over and paid at the counter', ho.status === 200, `HTTP ${ho.status} ${ho.data?.code ?? ho.data?.message ?? ''}`);
    const end = await detail(pk.id);
    check('pickup: the customer sees it collected and paid', ['completed', 'picked_up', 'delivered'].includes(end?.status) && end?.payment_status === 'paid', `${end?.status}/${end?.payment_status}`);
  }

  // Payment error paths that must never break anything.
  const sadadQuote = await call('POST', '/api/v1/checkout/quote', { token: C, json: { address_id: ctx.address_id, payment_method: 'sadad' } });
  check('SADAD: a quote with card payment answers cleanly', sadadQuote.status < 500, `HTTP ${sadadQuote.status} ${sadadQuote.data?.code ?? ''}`);
  const hook = await call('POST', '/webhooks/sadad', { form: new URLSearchParams({ ORDERID: 'E2E-FAKE', RESPCODE: '01', STATUS: 'TXN_SUCCESS', TXNAMOUNT: '1.00', checksumhash: 'forged' }), headers: { Accept: '*/*' } });
  check('SADAD: a forged payment notice is rejected without an error', hook.status < 500 && hook.status !== 0, `HTTP ${hook.status}`);
  const stale = await call('POST', '/api/v1/checkout/orders', { token: C, json: { address_id: ctx.address_id, payment_method: 'cod', quote_hash: 'x'.repeat(64) }, headers: { 'Idempotency-Key': crypto.randomUUID() } });
  check('checkout: an outdated quote is refused', stale.status >= 400 && stale.status < 500, `HTTP ${stale.status} ${stale.data?.code ?? ''}`);

  // Put things back.
  await clearCart();
  for (const i of keep) await call('POST', '/api/v1/cart/items', { token: C, json: i });
  if (!ctx.driverWasOnDuty) {
    const off = await call('PUT', '/api/v1/admin/dispatch/driver/duty', { token: D, json: { on_duty: false } });
    check('driver back off duty, as before', off.status === 200, `HTTP ${off.status}`);
  }
  await sleep(4000); // the queue sends pushes after the request
  for (const s of sockets) s?.close();

  const audit = notificationAudit({ customer: ctx.customer.id, staff: ctx.staff.id, driver: ctx.driver.id });
  const by = (rows, f) => rows.reduce((m, r) => ((m[f(r)] = (m[f(r)] ?? 0) + 1), m), {});
  log('in-app notifications:', JSON.stringify(by(audit.inbox, (r) => `${r.app}:${r.event}`)));
  log('delivery log:', JSON.stringify(by(audit.logs, (r) => `${r.app}:${r.channel}:${r.status}`)));
  log('phones:', JSON.stringify(audit.devices));
  for (const app of ['customer', 'staff']) check(`${app} app got in-app notifications`, audit.inbox.some((r) => r.app === app), `${audit.inbox.filter((r) => r.app === app).length}`);
  // The driver app has no inbox: a new job reaches it live (checked above) and by push, which is logged since the push log change.
  const drvPush = audit.logs.filter((r) => r.app === 'driver' && r.channel === 'push');
  check('driver: each new job was sent as a push (logged)', drvPush.length > 0, drvPush.map((r) => `${r.event}:${r.status}${r.error ? `(${r.error})` : ''}`).join(', ') || 'no push log (before the push log change is live)');
  check('every app has a phone that can receive push', ['customer', 'staff', 'driver'].every((a) => audit.devices.some((d) => d.app === a)), `phones: ${JSON.stringify(audit.devices)}`);
  const failedPush = audit.logs.filter((r) => r.channel === 'push' && !['sent', 'delivered', 'skipped'].includes(r.status));
  check('no push failed', failedPush.length === 0, failedPush.map((r) => `${r.app}:${r.event}:${r.error}`).join('; '));
  log('live events:', JSON.stringify(by(events, (e) => `${e.app}:${e.event}`)));
  ctx.audit = audit;
}

// The branch's order hours as a customer meets them (docs/api/BRANCH_ORDER_RULES.md): what the quote says now, in both languages, and that
// placing follows it. Places nothing while the branch refuses orders; the customer's cart is put back as it was.
async function hours(ctx) {
  const C = ctx.customer.token; const B = ctx.branch_id;
  const br = (await call('GET', `/api/v1/branches/${B}`, { headers: { 'Accept-Language': 'en' } })).data?.data;
  log('branch now:', JSON.stringify(br?.opening ?? null));
  const cart0 = (await call('GET', '/api/v1/cart', { token: C })).data?.data;
  const keep = (cart0?.items ?? []).map((i) => ({ variant_id: i.variant_id ?? i.variant?.id, quantity: i.quantity })).filter((i) => i.variant_id);
  const clearCart = async () => {
    const cur = (await call('GET', '/api/v1/cart', { token: C })).data?.data;
    for (const i of cur?.items ?? []) await call('DELETE', `/api/v1/cart/items/${i.id}`, { token: C });
  };
  await clearCart();
  for (const v of ctx.variants) {
    const r = await call('POST', '/api/v1/cart/items', { token: C, json: { variant_id: v, quantity: 1 } });
    if (r.status === 201 || r.status === 200) break;
  }
  const opts = { address_id: ctx.address_id, payment_method: 'cod' };
  let quote = null;
  for (const lang of ['en', 'ar']) {
    const q = await call('POST', '/api/v1/checkout/quote', { token: C, json: opts, headers: { 'Accept-Language': lang } });
    quote = q.data?.data;
    const rule = (quote?.errors ?? []).concat(quote?.warnings ?? []).find((e) => ['branch_closed_now', 'preorder_notice', 'branch_daily_limit'].includes(e.code));
    log(`quote (${lang}): HTTP ${q.status}, can place: ${quote?.can_place_order}, ${rule ? `${rule.code}: ${rule.message}` : 'no order-hours message'}`);
  }
  const closed = br?.opening && br.opening.is_open === false;
  check('the quote follows the branch hours (no order while closed, orders while open)', closed ? quote?.can_place_order === false : quote?.can_place_order !== false,
    `branch ${closed ? 'closed' : 'open'}, can place ${quote?.can_place_order}`);
  if (closed && quote?.quote_hash) {
    const r = await call('POST', '/api/v1/checkout/orders', { token: C, json: { ...opts, quote_hash: quote.quote_hash }, headers: { 'Idempotency-Key': crypto.randomUUID() } });
    check('placing an order while closed is refused (422) and creates nothing', r.status === 422, `HTTP ${r.status} ${r.data?.code ?? ''}`);
    if (r.status === 201 || r.status === 200) ctx.orders.push(r.data?.data?.order?.number);
  }
  await clearCart();
  for (const i of keep) await call('POST', '/api/v1/cart/items', { token: C, json: i });
}

async function speed() {
  const pub = ['/api/v1/health', '/api/v1/home', '/api/v1/categories', '/api/v1/products?per_page=20', '/api/v1/products/search?q=%D9%85', '/api/v1/branches', '/api/v1/delivery-zones', '/'];
  for (const p of pub) for (let i = 0; i < 12; i++) await call('GET', p, { label: `GET ${p.split('?')[0]}` });
  for (const p of ['/', '/mobile-web/', '/admin/login']) await call('GET', p, { headers: { Accept: 'text/html' }, label: `PAGE ${p}` });
  for (const [label, p, n] of [['20 people open the home at once', '/api/v1/home', 20], ['20 people list products at once', '/api/v1/products?per_page=20', 20]]) {
    const s = performance.now();
    const rs = await Promise.all(Array.from({ length: n }, () => call('GET', p, { label: `PARALLEL ${p.split('?')[0]}` })));
    const bad = rs.filter((r) => r.status !== 200).map((r) => r.status);
    check(label, bad.length === 0, `all answered in ${(performance.now() - s).toFixed(0)} ms${bad.length ? `, refused: ${bad.join(',')}` : ''}`);
  }
}

function report() {
  const groups = {};
  for (const t of timings) (groups[t.label] ??= []).push(t.ms);
  const pct = (a, p) => a.slice().sort((x, y) => x - y)[Math.min(a.length - 1, Math.floor(a.length * p))];
  console.log('\nResponse times (ms): endpoint | calls | median | p95 | max');
  for (const [k, a] of Object.entries(groups).sort()) console.log(`${k} | ${a.length} | ${pct(a, 0.5).toFixed(0)} | ${pct(a, 0.95).toFixed(0)} | ${Math.max(...a).toFixed(0)}`);
  const failed = results.filter((r) => !r.ok);
  console.log(`\nChecks: ${results.length - failed.length} passed, ${failed.length} failed`);
  for (const f of failed) console.log(`  FAIL ${f.name} - ${f.detail}`);
  return failed.length;
}

async function finish(ctx) {
  try {
    const errs = serverErrors().errors;
    check('no server errors logged during the test', errs.length === 0, errs.slice(0, 5).join(' | '));
  } catch (e) { log('could not read the server log:', e.message); }
  if (ctx?.minted) {
    try { log('test tokens deleted:', revokeTokens().deleted); } catch (e) { log('could not delete test tokens:', e.message); }
  }
  if (ctx?.orders?.length) log('test orders:', ctx.orders.join(', '));
  process.exitCode = report() > 0 ? 1 : 0;
}

const mode = process.argv[2] ?? 'flows';
const ctx = { orders: [] };
try {
  if (mode === 'speed') await speed();
  else if (mode === 'hours') {
    Object.assign(ctx, setup(), { minted: true });
    await hours(ctx);
  }
  else if (mode === 'cancel') {
    Object.assign(ctx, setup(), { minted: true });
    const ids = php(`echo 'E2E_JSON:', json_encode(DB::table('orders')->whereIn('number', json_decode('${JSON.stringify(process.argv.slice(3))}', true))->pluck('id', 'number'));`);
    for (const [n, id] of Object.entries(ids)) {
      const r = await call('POST', `/api/v1/admin/orders/${id}/cancel`, { token: ctx.staff.token, json: { reason_code: 'other', reason: 'E2E live test order' } });
      check(`test order ${n} cancelled`, r.status === 200, `HTTP ${r.status} ${r.data?.code ?? ''} ${r.data?.message ?? ''}`);
    }
  }
  else {
    if (!WHO.customer || !WHO.staff || !WHO.driver) throw new Error('set E2E_CUSTOMER, E2E_STAFF and E2E_DRIVER');
    Object.assign(ctx, setup(), { minted: true });
    log('variants to try:', ctx.variants.length, 'address:', ctx.address_id ? 'yes' : 'none');
    await flows(ctx);
  }
} catch (e) {
  check('the test ran to the end', false, e.message);
} finally {
  await finish(ctx);
}
