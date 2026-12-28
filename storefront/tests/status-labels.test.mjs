import test from 'node:test';
import assert from 'node:assert/strict';
import { translate } from '../src/lib/i18nCore.ts';
import { paymentStatusKey } from '../src/lib/payReasons.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const dicts = { en, ar };
const say = (locale, key) => translate(dicts, locale, key);
const notGeneric = (locale, key) => assert.notEqual(say(locale, key), say(locale, 'error.generic'), `${locale} ${key} must not read "Something went wrong"`);

test('every payment state the server sends has its own badge in both languages', () => {
  // backend/app/Enums/PaymentStatus (cases), as order resources send them.
  for (const s of ['pending', 'processing', 'authorized', 'paid', 'failed', 'cancelled', 'expired', 'partially_refunded', 'refunded']) {
    for (const locale of ['en', 'ar']) notGeneric(locale, `payment.${s}`);
    assert.match(ar[`payment.${s}`], /[\u0600-\u06FF]/, `ar payment.${s} is Arabic`);
  }
});

test('a cash or pay-at-pickup order still to be paid says how it will be paid, not "Awaiting payment"', () => {
  assert.equal(paymentStatusKey({ payment_status: 'pending', payment_method: 'cod' }), 'payment.cod_pending');
  assert.equal(paymentStatusKey({ payment_status: 'pending', payment_method: 'pay_at_pickup' }), 'payment.pickup_pending');
  assert.equal(paymentStatusKey({ payment_status: 'pending', payment_method: 'sadad' }), 'payment.pending');
  assert.equal(paymentStatusKey({ payment_status: 'paid', payment_method: 'cod' }), 'payment.paid');
  assert.equal(paymentStatusKey({ payment_status: 'cancelled', payment_method: 'sadad' }), 'payment.cancelled');
  for (const k of ['payment.cod_pending', 'payment.pickup_pending']) { assert.ok(en[k]); assert.ok(ar[k]); }
});

test('cart line problems and loyalty entries always read as a plain sentence', () => {
  // CartService issue codes, and LoyaltyService entry types.
  for (const issue of ['inactive', 'unavailable_in_branch', 'insufficient_stock', 'out_of_stock', 'unavailable']) for (const l of ['en', 'ar']) notGeneric(l, `cart.issue.${issue}`);
  for (const type of ['earn', 'redeem', 'adjust', 'expire', 'referral', 'reverse']) for (const l of ['en', 'ar']) notGeneric(l, `loyalty.type.${type}`);
  // A code a newer server starts to send falls back to the nearest plain sentence of its family.
  assert.equal(say('ar', 'cart.issue.some_new_reason'), ar['cart.issue.unavailable']);
  assert.equal(say('en', 'loyalty.type.some_new_type'), en['loyalty.type.adjust']);
});

test('both dictionaries hold the same keys in the same order', () => {
  assert.deepEqual(Object.keys(ar), Object.keys(en));
});

test('confirm buttons are verbs and confirm titles are questions', () => {
  for (const k of ['order.cancel_confirm']) {
    assert.doesNotMatch(en[k], /^(yes|ok)\b/i, `en ${k}`);
    assert.doesNotMatch(ar[k], /^نعم/, `ar ${k}`);
  }
  for (const k of ['return.claim.cancel_q', 'order.cancel_title']) {
    assert.match(en[k], /\?$/, `en ${k}`);
    assert.match(ar[k], /؟$/, `ar ${k}`);
  }
});
