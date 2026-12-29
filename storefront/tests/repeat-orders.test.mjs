import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import {
  bodyOf, canRepeatOrder, DEFAULT_REPEAT_CONFIG, formFromDraft, formFromPlan, formProblems, frequencyKey, payChoices, planActions, statusTone,
  tomorrowInQatar, upcomingDates,
} from '../src/lib/repeatOrdersCore.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const D = { en, ar };

const money = (a) => ({ amount: a, currency: 'QAR', formatted: `QAR ${a}` });
const line = (over = {}) => ({ variant_id: 'v1', product_id: 'p1', name: 'Dish soap', variant_name: null, sku: 'DS-1', image_url: null, quantity: 2, unit_price: money('10.00'), line_total: money('20.00'), available: true, ...over });
const preview = (methods) => ({ estimate: { subtotal: money('20.00'), repeat_saving: money('1.00'), other_discounts: money('0.00'), delivery_fee: money('0.00'), total: money('19.00'), discount_percent: 5 }, payment_methods: methods, unavailable: [], warnings: [], next_dates: [] });
const draft = (over = {}) => ({
  ...DEFAULT_REPEAT_CONFIG, enabled: true, discount_percent: 5, items: [line()], skipped: [], fulfillment_type: 'delivery', address_id: 'a1', branch_id: null,
  payment_method: 'cod', frequency_weeks: 2, start_date: '2027-01-10', slot_window: 'any', source: 'order', source_order_id: 'o1', addresses: [], pickup_branches: [],
  preview: preview([{ code: 'cod', available: true, reason: null }]), ...over,
});
const plan = (over = {}) => ({
  id: 'r1', status: 'active', status_label: 'Active', frequency_weeks: 4, frequency_label: 'Every 4 weeks', next_date: '2027-01-20', next_date_label: '', next_dates: [],
  fulfillment_type: 'pickup', slot_window: 'any', slot_window_label: 'Any time', address: null, branch: { id: 'b1', name: 'Doha' }, payment_method: 'pay_at_pickup',
  payment_method_label: 'Pay at pickup', discount_percent: 5, items: [line()], estimate: { items_total: money('20.00'), saving: money('1.00'), total_before_delivery: money('19.00'), last_total: null },
  paused_reason: null, attention: null, consecutive_failures: 0, last_order: null, can_edit: true, created_at: '2027-01-01T00:00:00Z', ...over,
});

test('the store offers nothing until the server says the feature is on', () => {
  assert.equal(DEFAULT_REPEAT_CONFIG.enabled, false);
  assert.equal(canRepeatOrder(DEFAULT_REPEAT_CONFIG, { status: 'delivered', items: [{ quantity: 1 }] }), false);
  const on = { ...DEFAULT_REPEAT_CONFIG, enabled: true };
  assert.equal(canRepeatOrder(on, { status: 'delivered', items: [{ quantity: 1 }] }), true);
  assert.equal(canRepeatOrder(on, { status: 'cancelled', items: [{ quantity: 1 }] }), false, 'a cancelled order is not offered');
  assert.equal(canRepeatOrder(on, { status: 'delivered', items: [] }), false);
  assert.equal(canRepeatOrder(on, null), false);
});

test('a draft and a plan fill the same sheet', () => {
  const f = formFromDraft(draft());
  assert.deepEqual(f.items, [{ variant_id: 'v1', quantity: 2, name: 'Dish soap', image_url: null, variant_name: null }]);
  assert.equal(f.source_order_id, 'o1');
  const g = formFromPlan(plan());
  assert.equal(g.start_date, '2027-01-20');
  assert.equal(g.branch_id, 'b1');
  assert.equal(g.address_id, null);
});

test('the sheet says what is missing, as locale keys that exist in both languages', () => {
  const ok = formFromDraft(draft());
  assert.deepEqual(formProblems(ok, '2027-01-02'), []);
  assert.deepEqual(formProblems({ ...ok, address_id: null }, '2027-01-02'), ['repeat.err.address']);
  assert.deepEqual(formProblems({ ...ok, fulfillment_type: 'pickup' }, '2027-01-02'), ['repeat.err.branch']);
  assert.deepEqual(formProblems({ ...ok, payment_method: null }, '2027-01-02'), ['repeat.err.payment']);
  assert.deepEqual(formProblems({ ...ok, items: [{ ...ok.items[0], quantity: 0 }] }, '2027-01-02'), ['repeat.err.no_items']);
  assert.deepEqual(formProblems({ ...ok, start_date: '2027-01-01' }, '2027-01-02'), ['repeat.err.date'], 'a first date before tomorrow is refused');
  assert.deepEqual(formProblems({ ...ok, start_date: '2027-01-01' }, '2027-01-02', '2027-01-01'), [], 'an untouched date while editing is kept');
  for (const k of ['repeat.err.address', 'repeat.err.branch', 'repeat.err.payment', 'repeat.err.no_items', 'repeat.err.date']) {
    assert.ok(en[k] && ar[k], k);
  }
});

test('creating sends the first date and the source order; editing sends the date only when it moved', () => {
  const f = formFromDraft(draft());
  const create = bodyOf(f);
  assert.equal(create.start_date, '2027-01-10');
  assert.equal(create.source_order_id, 'o1');
  assert.equal(create.branch_id, null, 'a delivery plan sends no branch');
  assert.deepEqual(create.items, [{ variant_id: 'v1', quantity: 2 }]);
  const p = formFromPlan(plan());
  const same = bodyOf(p, true, '2027-01-20');
  assert.equal('next_date' in same, false);
  assert.equal('start_date' in same, false);
  assert.equal(same.address_id, null, 'a pickup plan sends no address');
  assert.equal(same.slot_window, 'any', 'a time of day only applies to delivery');
  assert.equal(bodyOf({ ...p, start_date: '2027-02-01' }, true, '2027-01-20').next_date, '2027-02-01');
});

test('quantities are whole numbers within what the server accepts, and empty rows are dropped', () => {
  const f = formFromDraft(draft({ items: [line({ quantity: 2.6 }), line({ variant_id: 'v2', quantity: 0 }), line({ variant_id: 'v3', quantity: 5000 })] }));
  assert.deepEqual(bodyOf(f).items, [{ variant_id: 'v1', quantity: 3 }, { variant_id: 'v3', quantity: 999 }]);
});

test('only the payment methods the checkout offers are shown, Fawran included when listed', () => {
  assert.deepEqual(payChoices(null), []);
  const p = preview([{ code: 'sadad', available: true, reason: null }, { code: 'cod', available: false, reason: 'Over the limit' }, { code: 'fawran', available: true, reason: null }]);
  assert.deepEqual(payChoices(p).map((m) => m.code), ['sadad', 'fawran']);
  for (const code of ['sadad', 'cod', 'pay_at_pickup', 'fawran']) {
    assert.ok(en[`repeat.method.${code}`] && ar[`repeat.method.${code}`], code);
    assert.ok(en[`repeat.method_note.${code}`] && ar[`repeat.method_note.${code}`], code);
  }
});

test('the plan card offers the right actions for each state', () => {
  assert.deepEqual(planActions(plan()), ['edit', 'skip', 'pause', 'cancel']);
  assert.deepEqual(planActions(plan({ status: 'paused' })), ['edit', 'resume', 'cancel']);
  assert.deepEqual(planActions(plan({ status: 'cancelled', can_edit: false })), []);
  assert.deepEqual(planActions(plan({ can_edit: false })), ['skip', 'pause', 'cancel']);
  assert.equal(statusTone('active'), 'success');
  assert.equal(statusTone('paused'), 'warning');
});

test('dates: tomorrow in Qatar and the next few deliveries', () => {
  assert.equal(tomorrowInQatar(new Date('2027-01-01T20:59:00Z')), '2027-01-02');
  assert.equal(tomorrowInQatar(new Date('2027-01-01T21:00:00Z')), '2027-01-03', 'after midnight in Doha, tomorrow moves on');
  assert.deepEqual(upcomingDates('2027-01-10', 2), ['2027-01-10', '2027-01-24', '2027-02-07']);
  assert.deepEqual(upcomingDates('2027-12-27', 1, 2), ['2027-12-27', '2028-01-03'], 'across the year end');
  assert.deepEqual(upcomingDates('', 2), []);
});

test('frequencies read naturally in both languages', () => {
  const [k1, v1] = frequencyKey(1);
  const [k4, v4] = frequencyKey(4);
  assert.equal(translate(D, 'en', k1, v1), 'Every week');
  assert.equal(translate(D, 'en', k4, v4), 'Every 4 weeks');
  assert.match(translate(D, 'ar', k4, v4), /4/);
  assert.notEqual(translate(D, 'ar', k1, v1), k1);
});

test('every repeat-order string exists in both languages with the same placeholders', () => {
  const keys = Object.keys(en).filter((k) => k.startsWith('repeat.'));
  assert.ok(keys.length > 60);
  const vars = (s) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');
  for (const k of keys) {
    assert.ok(typeof ar[k] === 'string' && ar[k].length > 0, `ar ${k}`);
    assert.equal(vars(ar[k]), vars(en[k]), `placeholders of ${k}`);
  }
});

test('every repeat-order key the screens use is defined', () => {
  const files = ['../src/components/RepeatOrderSheet.tsx', '../src/pages/AccountRepeat.tsx'];
  for (const f of files) {
    const src = readFileSync(fileURLToPath(new URL(f, import.meta.url)), 'utf8');
    for (const [, k] of src.matchAll(/t\('((?:repeat)\.[a-z_.]+)'/g)) assert.ok(en[k] && ar[k], `${k} in ${f}`);
  }
});
