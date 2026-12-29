import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { spellPickupCode } from '../src/lib/pickupCode.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// The short code under the pickup QR (docs/api/API_CONTRACT.md, GET /orders/{id}/fulfillments/{fid}/pickup-pass, `manual_code`):
// what the customer gives the counter when the QR cannot be scanned.

const read = (path) => readFileSync(fileURLToPath(new URL(`../${path}`, import.meta.url)), 'utf8');

test('a screen reader says the code one character at a time', () => {
  assert.equal(spellPickupCode('K7M-4QX'), 'K 7 M 4 Q X');
  assert.equal(spellPickupCode('K7M 4QX'), 'K 7 M 4 Q X');
  assert.equal(spellPickupCode(''), '');
});

test('the line under the code tells the customer to give it to the staff member, in both languages', () => {
  assert.equal(ar['order.pickup_code_hint'], 'إن تعذّر المسح، أعطِ الموظف هذا الرمز.');
  assert.match(en['order.pickup_code_hint'], /can't be scanned.*staff member this code/);
  for (const d of [en, ar]) assert.match(d['order.pickup_code_label'], /\{code\}/);
});

test('the pass shows the code under the QR: large, monospaced, left to right, never translated, read out character by character', () => {
  const src = read('src/components/OrderParts.tsx');
  const pass = src.slice(src.indexOf('export function PickupPass'), src.indexOf('/** The order and its timeline.'));
  assert.match(pass, /manual_code\?: string \| null/, 'an older server without the code still shows the QR');
  const qr = pass.indexOf('role="img"');
  const code = pass.indexOf('{code}</p>');
  assert.ok(qr > 0 && code > qr, 'the code comes right under the QR');
  const line = pass.slice(pass.lastIndexOf('<p', code), code);
  for (const want of ['dir="ltr"', 'translate="no"', 'font-mono', 'text-3xl', 'aria-hidden="true"']) assert.ok(line.includes(want), want);
  assert.match(pass, /sr-only">\{t\('order\.pickup_code_label', \{ code: spellPickupCode\(code\) \}\)\}/);
  assert.match(pass, /t\('order\.pickup_code_hint'\)/);
});
