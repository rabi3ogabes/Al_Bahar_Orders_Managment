import test from 'node:test';
import assert from 'node:assert/strict';
import { canSharePayLink, deadlineFormat, deliverLink, intentKeys, isolate, linkFresh, offlineMethod, sameQatarDay, switchCopy, switchToastKey } from '../src/lib/payFallback.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const dicts = { en, ar };
const NOW = Date.parse('2026-12-27T10:00:00+03:00');
const order = (over = {}) => ({ status: 'pending_payment', payment_due_at: '2026-12-27T10:30:00+03:00', offline_switch: { method: 'cod', reason: null }, can_share_payment_link: true, ...over });

test('the switch is offered only for an order still waiting for its card payment, with the method the server named', () => {
  assert.equal(offlineMethod(order(), NOW), 'cod');
  assert.equal(offlineMethod(order({ offline_switch: { method: 'pay_at_pickup', reason: null } }), NOW), 'pay_at_pickup');
  for (const reason of ['not_awaiting_payment', 'auction_order', 'delivery_only', 'not_offered_in_area', 'outside_cod_limits', 'not_offered_at_branch']) {
    assert.equal(offlineMethod(order({ offline_switch: { method: null, reason } }), NOW), null, reason);
  }
  assert.equal(offlineMethod(order({ status: 'confirmed' }), NOW), null, 'no longer awaiting payment');
  assert.equal(offlineMethod(order({ offline_switch: undefined }), NOW), null, 'an older server');
  assert.equal(offlineMethod(order({ offline_switch: { method: 'something_new', reason: null } }), NOW), null, 'a method this store does not know');
  assert.equal(offlineMethod(order({ payment_due_at: '2026-12-27T09:59:00+03:00' }), NOW), null, 'the payment window has closed');
  assert.equal(offlineMethod(order({ payment_due_at: null }), NOW), 'cod', 'no window: the server decides');
});

test('the payment link is offered only while the order waits for its card payment and the server allows it', () => {
  assert.equal(canSharePayLink(order(), NOW), true);
  assert.equal(canSharePayLink(order({ can_share_payment_link: false }), NOW), false);
  assert.equal(canSharePayLink(order({ can_share_payment_link: undefined }), NOW), false, 'an older server');
  assert.equal(canSharePayLink(order({ status: 'cancelled' }), NOW), false);
  assert.equal(canSharePayLink(order({ payment_due_at: '2026-12-27T09:00:00+03:00' }), NOW), false);
});

test('every sentence exists in both languages, with its slot and without a raw key', () => {
  const keys = ['order.pay_instead.confirming', 'order.pay_instead.paid', 'order.pay_link.share', 'order.pay_link.share_title', 'order.pay_link.until', 'order.pay_link.note', 'order.pay_link.copied', 'order.pay_link.ready', 'order.pay_link.field'];
  for (const m of ['cod', 'pay_at_pickup']) keys.push(...Object.values(switchCopy(m)));
  for (const k of keys) {
    assert.ok(en[k], `en ${k}`);
    assert.ok(ar[k], `ar ${k}`);
    assert.match(ar[k], /[\u0600-\u06FF]/, `ar ${k} is Arabic`);
    const slots = (s) => (s.match(/\{[a-z_]+\}/g) ?? []).sort().join();
    assert.equal(slots(ar[k]), slots(en[k]), `same slots for ${k}`);
  }
  assert.equal(translate(dicts, 'en', switchCopy('cod').title), 'Pay on delivery instead?');
  assert.equal(translate(dicts, 'ar', switchCopy('cod').title), 'الدفع عند الاستلام بدلًا من ذلك؟');
  assert.equal(translate(dicts, 'en', switchCopy('cod').confirm), 'Confirm pay on delivery');
  const body = translate(dicts, 'en', switchCopy('cod').body, { amount: 'QAR 4,250.00' });
  assert.equal(body, 'Your order will be confirmed now and you’ll pay QAR 4,250.00 in cash or card to the driver on delivery. Any unfinished card payment will be cancelled.');
  assert.match(translate(dicts, 'en', switchCopy('pay_at_pickup').body, { amount: 'QAR 1.00' }), /at the showroom when you collect it/);
  assert.match(translate(dicts, 'ar', switchCopy('pay_at_pickup').body, { amount: 'QAR 1.00' }), /QAR 1\.00/);
});

test('the toast says what happened: switched (or already switched) by the method, or the card had been paid after all', () => {
  assert.equal(switchToastKey('switched', 'cod'), 'order.pay_instead.cod.done');
  assert.equal(switchToastKey('already_switched', 'cod'), 'order.pay_instead.cod.done');
  assert.equal(switchToastKey('switched', 'pay_at_pickup'), 'order.pay_instead.pay_at_pickup.done');
  assert.equal(switchToastKey('paid', 'cod'), 'order.pay_instead.paid');
  assert.equal(translate(dicts, 'en', switchToastKey('switched', 'cod')), 'Your order is confirmed. Pay on delivery.');
  assert.equal(translate(dicts, 'en', switchToastKey('paid', 'pay_at_pickup')), 'Your card payment went through. Nothing more to pay.');
});

test('one Idempotency-Key per intent: kept on a retry or double tap, new for a new intent and after the answer', () => {
  let n = 0;
  const keys = intentKeys(() => `key-${String(++n).padStart(16, '0')}`);
  const first = keys.for('o1:cod');
  assert.equal(keys.for('o1:cod'), first, 'double tap / retry');
  assert.match(first, /^[A-Za-z0-9\-_]{16,128}$/, 'the shape the server accepts');
  const other = keys.for('o1:pay_at_pickup');
  assert.notEqual(other, first, 'another intent');
  keys.done();
  assert.notEqual(keys.for('o1:pay_at_pickup'), other, 'answered: the next tap is a new request');
});

test('the link deadline is written in Qatar time: the time alone today, with the date otherwise', () => {
  assert.equal(sameQatarDay(Date.parse('2026-12-27T23:30:00+03:00'), NOW), true);
  assert.equal(sameQatarDay(Date.parse('2026-12-27T21:30:00Z'), NOW), false, '00:30 the next day in Doha');
  assert.deepEqual(deadlineFormat('2026-12-27T10:30:00+03:00', NOW), { timeStyle: 'short', timeZone: 'Asia/Qatar' });
  assert.deepEqual(deadlineFormat('2026-12-28T09:00:00+03:00', NOW), { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Qatar' });
  const s = translate(dicts, 'en', 'order.pay_link.until', { time: isolate('10:30') });
  assert.equal(s, 'Anyone with this link can pay this order until \u206810:30\u2069.');
});

test('a link already in hand is reused while it has a minute left', () => {
  assert.equal(linkFresh(null, NOW), false);
  assert.equal(linkFresh({ url: 'u', expires_at: '2026-12-27T10:30:00+03:00' }, NOW), true);
  assert.equal(linkFresh({ url: 'u', expires_at: '2026-12-27T10:00:30+03:00' }, NOW), false, 'under a minute left');
});

test('the link goes to the share sheet, else the clipboard; closing the sheet is not a failure', async () => {
  const calls = [];
  const url = 'https://example.test/pay/o1?signature=x';
  assert.equal(await deliverLink(url, 'Payment for order A-1', { share: async (d) => { calls.push(['share', d]); } }), 'shared');
  assert.deepEqual(calls[0], ['share', { title: 'Payment for order A-1', url }]);

  const abort = Object.assign(new Error('closed'), { name: 'AbortError' });
  assert.equal(await deliverLink(url, 't', { share: async () => { throw abort; }, writeText: async () => assert.fail('must not copy') }), 'cancelled');

  const refused = Object.assign(new Error('no gesture'), { name: 'NotAllowedError' });
  let copied = '';
  assert.equal(await deliverLink(url, 't', { share: async () => { throw refused; }, writeText: async (s) => { copied = s; } }), 'copied', 'share refused: copy instead');
  assert.equal(copied, url);

  assert.equal(await deliverLink(url, 't', { share: async () => assert.fail('canShare said no'), canShare: () => false, writeText: async () => {} }), 'copied');
  assert.equal(await deliverLink(url, 't', { writeText: async () => { throw new Error('denied'); }, legacyCopy: () => true }), 'copied', 'the old copy command');
  assert.equal(await deliverLink(url, 't', { writeText: async () => { throw new Error('denied'); }, legacyCopy: () => { throw new Error('x'); } }), 'failed');
  assert.equal(await deliverLink(url, 't', {}), 'failed');
});
