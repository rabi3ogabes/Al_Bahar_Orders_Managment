import test from 'node:test';
import assert from 'node:assert/strict';
import { EMPTY_FORM, asksDriver, canSubmit, cardMode, productsToReview, ratingPayload, tagsFor, toggleTag } from '../src/lib/ratingsCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const tag = (key, positive) => ({ key, label: key, positive });
const card = (over = {}) => ({
  state: 'open', type: 'delivery', expires_at: null, driver: { first_name: 'Ali' }, given: null, products: [],
  tags: { order: [tag('on_time', true), tag('well_packed', true), tag('late', false), tag('damaged', false)], driver: [tag('friendly', true), tag('rude', false)] }, ...over,
});

test('the card shows the form while open, a thank-you once rated, and nothing otherwise', () => {
  assert.equal(cardMode(card()), 'form');
  assert.equal(cardMode(card({ state: 'rated', given: { rating: 5, tags: [], comment: null, driver_rating: null, driver_tags: [], driver_comment: null, created_at: '' } })), 'thanks');
  assert.equal(cardMode(card({ state: 'waiting' })), 'hidden', 'not before the order arrived');
  assert.equal(cardMode(card({ state: 'closed' })), 'hidden');
  assert.equal(cardMode(null), 'hidden', 'ratings switched off');
});

test('the driver is rated for deliveries brought by our driver only', () => {
  assert.equal(asksDriver(card()), true);
  assert.equal(asksDriver(card({ type: 'pickup', driver: null })), false);
  assert.equal(asksDriver(card({ driver: null })), false);
});

test('the words under the stars follow the mood, and a chosen word stays', () => {
  const all = card().tags.order;
  assert.deepEqual(tagsFor(all, 0).map((t) => t.key), []);
  assert.deepEqual(tagsFor(all, 5).map((t) => t.key), ['on_time', 'well_packed']);
  assert.deepEqual(tagsFor(all, 1).map((t) => t.key), ['late', 'damaged']);
  assert.equal(tagsFor(all, 3).length, 4);
  assert.deepEqual(tagsFor(all, 1, ['on_time']).map((t) => t.key), ['on_time', 'late', 'damaged']);
  assert.deepEqual(toggleTag(['a'], 'b'), ['a', 'b']);
  assert.deepEqual(toggleTag(['a', 'b'], 'a'), ['b']);
});

test('only a whole number of stars from 1 to 5 can be sent', () => {
  assert.equal(canSubmit({ rating: 0 }), false);
  assert.equal(canSubmit({ rating: 4 }), true);
  assert.equal(canSubmit({ rating: 6 }), false);
});

test('the request carries only what was given, trimmed, and the driver part only when asked', () => {
  const f = { ...EMPTY_FORM, rating: 2, tags: ['late', 'made_up'], comment: '  It came late  ', driverRating: 4, driverTags: ['friendly'], driverComment: ' ' };
  assert.deepEqual(ratingPayload(f, card()), { rating: 2, tags: ['late'], comment: 'It came late', driver_rating: 4, driver_tags: ['friendly'] });
  assert.deepEqual(ratingPayload(f, card({ type: 'pickup', driver: null })), { rating: 2, tags: ['late'], comment: 'It came late' });
  assert.deepEqual(ratingPayload({ ...EMPTY_FORM, rating: 5 }, card()), { rating: 5 }, 'no driver stars: nothing about the driver');
  assert.equal(ratingPayload({ ...EMPTY_FORM, rating: 5, comment: 'x'.repeat(1200) }, card()).comment.length, 1000);
});

test('the products still to review are listed after rating', () => {
  assert.deepEqual(productsToReview(card({ products: [{ product_id: 'p1', reviewed: true }, { product_id: 'p2', reviewed: false }] })).map((p) => p.product_id), ['p2']);
  assert.deepEqual(productsToReview(null), []);
});

test('every rating sentence exists in both languages, and the Arabic is not English', () => {
  const keys = Object.keys(en).filter((k) => k.startsWith('rate.'));
  assert.ok(keys.length >= 15);
  for (const k of keys) {
    assert.ok(ar[k], `ar is missing ${k}`);
    assert.notEqual(ar[k], en[k], `${k} is not translated`);
  }
});
