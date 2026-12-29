import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { consentBody, consentErrorKey, showAccountSwitch, showCheckoutOffer } from '../src/lib/whatsappUpdatesCore.ts';
import { parseCachedConfig, whatsappUpdatesEnabled } from '../src/lib/appConfigCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// "Order updates on WhatsApp" (docs/api/WHATSAPP_UPDATES.md): off by default, nothing shows until the server says on.

const status = (o = {}) => ({ available: true, opted_in: false, opted_in_at: null, source: null, phone: '+974 •••• 4567', needs_phone: false, ...o });

test('the feature is off unless the server says exactly true', () => {
  assert.equal(whatsappUpdatesEnabled({ whatsapp_updates_enabled: true }), true);
  for (const c of [{}, null, undefined, { whatsapp_updates_enabled: false }, { whatsapp_updates_enabled: 'true' }, { whatsapp_updates_enabled: 1 }]) {
    assert.equal(whatsappUpdatesEnabled(c), false, JSON.stringify(c));
  }
  assert.equal(parseCachedConfig(JSON.stringify({ whatsapp_updates_enabled: true })).whatsapp_updates_enabled, true);
  assert.equal(parseCachedConfig(JSON.stringify({ whatsapp_updates_enabled: 'yes' })).whatsapp_updates_enabled, undefined);
});

test('the account switch shows while offered, and stays for a customer who said yes so they can say no', () => {
  assert.equal(showAccountSwitch(status()), true);
  assert.equal(showAccountSwitch(status({ available: false })), false);
  assert.equal(showAccountSwitch(status({ available: false, opted_in: true })), true);
  assert.equal(showAccountSwitch(undefined), false);
});

test('the checkout offer: only when on, offered, not yet answered yes, and with a mobile number', () => {
  assert.equal(showCheckoutOffer(true, status()), true);
  assert.equal(showCheckoutOffer(false, status()), false);
  assert.equal(showCheckoutOffer(true, status({ opted_in: true })), false);
  assert.equal(showCheckoutOffer(true, status({ needs_phone: true })), false);
  assert.equal(showCheckoutOffer(true, status({ available: false })), false);
  assert.equal(showCheckoutOffer(true, null), false);
});

test('the answer is sent with where it was given, and every server error has kind words in both languages', () => {
  assert.deepEqual(consentBody(true, 'store_checkout'), { opted_in: true, source: 'store_checkout' });
  assert.deepEqual(consentBody(false, 'store_account'), { opted_in: false, source: 'store_account' });
  for (const code of ['whatsapp_updates_unavailable', 'whatsapp_updates_no_phone', 'validation_failed', undefined]) {
    const k = consentErrorKey(code);
    assert.ok(en[k] && ar[k], `${code} → ${k}`);
  }
  assert.notEqual(consentErrorKey('whatsapp_updates_no_phone'), consentErrorKey('anything'));
  for (const k of Object.keys(en).filter((x) => x.startsWith('wa_updates.'))) assert.ok(ar[k], k);
});

const SRC = join(fileURLToPath(new URL('..', import.meta.url)), 'src');
test('the store asks only behind the switch: the account card and the checkout offer read it, and checkout never waits for the answer', () => {
  const ui = readFileSync(join(SRC, 'components/WhatsAppUpdates.tsx'), 'utf8');
  assert.match(ui, /useWhatsAppUpdatesEnabled\(\)/);
  assert.match(ui, /enabled: enabled && !!user/);
  assert.match(ui, /source: 'store_account'/);
  assert.match(ui, /source: 'store_checkout'/);
  const checkout = readFileSync(join(SRC, 'pages/Checkout.tsx'), 'utf8');
  assert.match(checkout, /<WhatsAppCheckoutOffer/);
  assert.doesNotMatch(checkout, /canPlace[^\n]*whatsapp/i, 'placing the order does not depend on the WhatsApp answer');
  assert.match(readFileSync(join(SRC, 'pages/Account.tsx'), 'utf8'), /<WhatsAppUpdatesCard \/>/);
});
