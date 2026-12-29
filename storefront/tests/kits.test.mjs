import test from 'node:test';
import assert from 'node:assert/strict';
import { cartCount, groupOrderItems, kitPath, kitState, maxKits, savingLabel } from '../src/lib/kitsCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const money = (amount) => ({ amount, currency: 'QAR', formatted: `QAR ${amount}` });
const kit = (over = {}) => ({ id: 'k1', slug: 'kitchen-starter', available: true, available_quantity: 4, limit: { per_customer: null, left: null }, saving: money('150.00'), saving_percent: 10, ...over });

test('a kit links by its slug, or by its id when it has none', () => {
  assert.equal(kitPath(kit()), '/kits/kitchen-starter');
  assert.equal(kitPath(kit({ slug: '' })), '/kits/k1');
});

test('the saving shows as a percent when it is one, as money otherwise, and not at all when there is none', () => {
  assert.deepEqual(savingLabel(kit()), { kind: 'percent', value: 10 });
  assert.deepEqual(savingLabel(kit({ saving_percent: 0.4 })), { kind: 'money', value: 'QAR 150.00' });
  assert.equal(savingLabel(kit({ saving: money('0.00'), saving_percent: 0 })), null);
});

test('the add button knows sold out from the customer\'s own limit, counting what is already in the cart', () => {
  assert.equal(kitState(kit()), 'available');
  assert.equal(kitState(kit({ available: false, available_quantity: 0 })), 'sold_out');
  assert.equal(kitState(kit(), 4), 'sold_out', 'every kit the branch can make is in the cart');
  assert.equal(kitState(kit({ limit: { per_customer: 2, left: 1 } }), 1), 'limit_reached');
  assert.equal(kitState(kit({ limit: { per_customer: 2, left: 0 } })), 'limit_reached');
  assert.equal(maxKits(kit({ limit: { per_customer: 3, left: 2 } })), 2);
  assert.equal(maxKits(kit(), 3), 1);
  assert.equal(maxKits(kit(), 9), 0);
});

test('an order reads with each kit\'s products together under its name, where the kit first stood', () => {
  const k = (bundle) => ({ bundle_id: bundle, kit_id: 'k1', name: 'Kitchen starter', kits: 1, per_kit: 1, saving: money('50.00') });
  const items = [{ id: 'a' }, { id: 'b', kit: k('B1') }, { id: 'c' }, { id: 'd', kit: k('B1') }, { id: 'e', kit: k('B2') }];
  const rows = groupOrderItems(items, [{ bundle_id: 'B1', kit_id: 'k1', name: 'باقة المطبخ', kits: 2, item_ids: ['b', 'd'], saving: money('150.00'), total: money('1350.00') }]);
  assert.deepEqual(rows.map((r) => (r.kind === 'kit' ? `kit:${r.bundleId}:${r.items.map((i) => i.id).join('')}` : r.item.id)), ['a', 'kit:B1:bd', 'c', 'kit:B2:e']);
  assert.equal(rows[1].name, 'باقة المطبخ', 'the order\'s own list names the kit');
  assert.equal(rows[1].kits, 2);
  assert.equal(rows[1].saving.amount, '150.00');
  assert.equal(rows[3].saving, null, 'no saving known: none shown');
});

test('the cart badge counts a kit as one piece, like the server', () => {
  assert.equal(cartCount(3, [{ quantity: 2 }]), 5);
  assert.equal(cartCount(3, undefined), 3);
});

test('every kit sentence exists in both languages, and the Arabic is not English', () => {
  const keys = Object.keys(en).filter((k) => k.startsWith('kits.'));
  assert.ok(keys.length >= 20);
  for (const k of keys) {
    assert.ok(ar[k], `ar is missing ${k}`);
    if (!/^[×{}\sn]+$/.test(en[k])) assert.notEqual(ar[k], en[k], `${k} is not translated`);
  }
  assert.ok(!/furniture|sofa|decor/i.test(keys.map((k) => en[k]).join(' ')), 'home essentials wording only');
});
