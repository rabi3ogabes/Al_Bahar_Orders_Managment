import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { basisKey, DEFAULT_LOW_PREFS, dueKey, initialPicks, reminderIdFrom, reorderBody, reorderOutcome } from '../src/lib/runningLowCore.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const D = { en, ar };

const item = (over = {}) => ({
  product: { id: 'p1', slug: 'dish-soap', name: 'Dish soap' }, variant_id: 'v1', quantity: 2, last_ordered_on: '2027-01-01', due_on: '2027-01-15', days_left: 3,
  due_label: '', basis: 'learned', interval_days: 14, available: true, note: null, ...over,
});

test('the reminder id is read from the link only when it looks like one', () => {
  assert.equal(reminderIdFrom('?r=0b9a0c56-8f1e-4c4e-9a0a-3d2f7a1e5b10'), '0b9a0c56-8f1e-4c4e-9a0a-3d2f7a1e5b10');
  assert.equal(reminderIdFrom('?r=<script>'), null);
  assert.equal(reminderIdFrom(''), null);
});

test('everything that can be bought now starts ticked, the rest does not', () => {
  const picks = initialPicks([item(), item({ variant_id: 'v2', available: false }), item({ variant_id: null }), item({ variant_id: 'v3', quantity: 0 })]);
  assert.deepEqual(picks, { v1: 2, v3: 1 });
});

test('"Reorder these" sends the ticked rows only, capped, with the reminder for the stats', () => {
  assert.deepEqual(reorderBody({ v1: 2, v2: 0, v3: 150 }, null), { items: [{ variant_id: 'v1', quantity: 2 }, { variant_id: 'v3', quantity: 99 }] });
  const many = Object.fromEntries(Array.from({ length: 20 }, (_, i) => [`v${i}`, 1]));
  assert.equal(reorderBody(many, 'r1').items.length, 12);
  assert.equal(reorderBody({ v1: 1 }, 'r1').reminder_id, 'r1');
});

test('when it runs out reads naturally', () => {
  assert.deepEqual(dueKey(-2), ['low.overdue', {}]);
  assert.deepEqual(dueKey(0), ['low.due_today', {}]);
  assert.deepEqual(dueKey(1), ['low.due_tomorrow', {}]);
  assert.deepEqual(dueKey(5), ['low.due_in', { n: 5 }]);
  assert.equal(translate(D, 'en', ...dueKey(5)), 'Probably running out in 5 days');
  assert.equal(basisKey('learned'), 'low.basis.learned');
  assert.equal(basisKey('category'), 'low.basis.typical');
  assert.equal(basisKey('product'), 'low.basis.typical');
});

test('after reordering, the customer is told what was added and what was not', () => {
  assert.deepEqual(reorderOutcome({ added: 0, skipped: [{ variant_id: 'v1', name: 'Soap', reason: 'x' }] }).key, 'low.added_none');
  const some = reorderOutcome({ added: 2, skipped: [{ variant_id: 'v3', name: 'Bleach', reason: 'x' }, { variant_id: 'v4', name: 'Sponges', reason: 'x' }] }, '، ');
  assert.equal(some.key, 'low.added_some');
  assert.equal(some.vars.names, 'Bleach، Sponges');
  assert.equal(translate(D, 'en', some.key, some.vars), 'Added 2 to your bag. Not available right now: Bleach، Sponges');
  const all = reorderOutcome({ added: 3, skipped: [] });
  assert.equal(all.tone, 'success');
  assert.equal(translate(D, 'ar', all.key, all.vars).includes('3'), true);
});

test('reminders are on unless the customer turned them off', () => {
  assert.equal(DEFAULT_LOW_PREFS.all_muted, false);
  assert.deepEqual(DEFAULT_LOW_PREFS.muted_products, []);
});

test('every running-low string exists in both languages with the same placeholders, and none reads as furniture', () => {
  const keys = Object.keys(en).filter((k) => k.startsWith('low.'));
  assert.ok(keys.length > 25);
  const vars = (s) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');
  for (const k of keys) {
    assert.ok(typeof ar[k] === 'string' && ar[k].length > 0, `ar ${k}`);
    assert.equal(vars(ar[k]), vars(en[k]), `placeholders of ${k}`);
    assert.doesNotMatch(`${en[k]} ${ar[k]}`, /furniture|d[ée]cor|sofa|أثاث|ديكور|كنب/i, k);
  }
  assert.equal(en['low.title'], 'Running low?');
  assert.equal(ar['low.title'], 'قرب يخلص؟');
});

test('every running-low key the screen uses is defined', () => {
  const src = readFileSync(fileURLToPath(new URL('../src/pages/AccountRepeat.tsx', import.meta.url)), 'utf8');
  for (const [, k] of src.matchAll(/t\('(low\.[a-z_.]+)'/g)) assert.ok(en[k] && ar[k], k);
});
