import test from 'node:test';
import assert from 'node:assert/strict';
import { daysKey, friendStatusKey, inviteProgress, inviteShareLinks, walletAtCheckout, walletEntryKey, WALLET_SOURCES } from '../src/lib/wallet.ts';
import { payReason, PAY_REASONS } from '../src/lib/payReasons.ts';
import { parseCachedConfig, referralsEnabled, walletEnabled } from '../src/lib/appConfigCore.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

const qar = (n) => ({ amount: n.toFixed(2), currency: 'QAR', formatted: `QAR ${n.toFixed(2)}` });
const dicts = { en, ar };

// The Al Bahar wallet at checkout (docs/api/WALLET.md).

test('the wallet is offered only while it is on and holds money', () => {
  assert.equal(walletAtCheckout(null).offer, false);
  assert.equal(walletAtCheckout({ totals: { grand_total: qar(100) } }).offer, false); // an older server, or the wallet off
  const empty = { wallet: { enabled: true, balance: qar(0), use: false, applied: qar(0), covers_total: false, amount_due: qar(100) }, totals: { grand_total: qar(100) } };
  assert.equal(walletAtCheckout(empty).offer, false);
});

test('a balance that covers part of the order leaves the rest to pay', () => {
  const q = { wallet: { enabled: true, balance: qar(40), use: true, applied: qar(40), covers_total: false, amount_due: qar(60) }, totals: { grand_total: qar(100), wallet_applied: qar(40), amount_due: qar(60) } };
  const w = walletAtCheckout(q);
  assert.equal(w.offer, true);
  assert.equal(w.applied.amount, '40.00');
  assert.equal(w.due.amount, '60.00');
  assert.equal(w.coversAll, false);
});

test('a balance that covers everything says so; not using it shows no amount', () => {
  const all = { wallet: { enabled: true, balance: qar(500), use: true, applied: qar(100), covers_total: true, amount_due: qar(0) }, totals: { grand_total: qar(100), wallet_applied: qar(100), amount_due: qar(0) } };
  assert.equal(walletAtCheckout(all).coversAll, true);
  const off = { wallet: { enabled: true, balance: qar(500), use: false, applied: qar(0), covers_total: false, amount_due: qar(100) }, totals: { grand_total: qar(100), wallet_applied: qar(0), amount_due: qar(100) } };
  const w = walletAtCheckout(off);
  assert.equal(w.offer, true);
  assert.equal(w.applied, null);
  assert.equal(w.coversAll, false);
});

test('every wallet line has words in both languages; an unknown source falls back to the server', () => {
  for (const s of WALLET_SOURCES) {
    const key = walletEntryKey(s);
    assert.ok(en[key] && ar[key], key);
  }
  assert.equal(walletEntryKey('something_new'), null);
});

test('the wallet and invite pages appear only when the dashboard turns them on', () => {
  assert.equal(walletEnabled({ wallet_enabled: true }), true);
  for (const v of [{}, null, undefined, { wallet_enabled: 'true' }, { wallet_enabled: false }]) assert.equal(walletEnabled(v), false);
  assert.equal(referralsEnabled({ referrals_enabled: true }), true);
  assert.equal(referralsEnabled({}), false);
  assert.deepEqual(parseCachedConfig(JSON.stringify({ alternate_phone_enabled: true, wallet_enabled: true, referrals_enabled: false })), { alternate_phone_enabled: true, wallet_enabled: true, referrals_enabled: false });
  assert.deepEqual(parseCachedConfig(JSON.stringify({ alternate_phone_enabled: false, wallet_enabled: 'yes' })), { alternate_phone_enabled: false });
});

// COD trust rules (docs/api/COD_TRUST.md): a kind sentence, never the reason code.

test('a paused cash on delivery suggests card, Fawran or pickup, in both languages', () => {
  assert.ok(PAY_REASONS.includes('cod_restricted') && PAY_REASONS.includes('cod_first_order_limit'));
  const r = payReason({ reason: 'cod_restricted' }, qar(300), (m) => m.formatted);
  assert.equal(r.key, 'pay.reason.cod_restricted');
  assert.match(translate(dicts, 'en', r.key, r.vars), /card.*Fawran.*branch/);
  assert.match(translate(dicts, 'ar', r.key, r.vars), /فوران/);
});

test('a first order above the limit names the limit', () => {
  const r = payReason({ reason: 'cod_first_order_limit', limits: { max: qar(500), min: null } }, qar(900), (m) => m.formatted);
  assert.equal(r.key, 'pay.reason.cod_first_order_max');
  assert.match(translate(dicts, 'en', r.key, r.vars), /QAR 500\.00/);
  assert.equal(payReason({ reason: 'cod_first_order_limit' }, qar(900), (m) => m.formatted).key, 'pay.reason.cod_first_order_limit');
});

// Invite friends (docs/api/REFERRALS.md).

test('the progress strip counts joined, ordered and rewarded friends', () => {
  assert.deepEqual(inviteProgress({ enabled: true, referred_count: 5, ordered_count: 2, rewarded_count: 1 }), { invited: 5, ordered: 2, rewarded: 1 });
  // An older server without the counts: the list is counted.
  const friends = [{ status: 'pending' }, { status: 'ordered' }, { status: 'rewarded' }, { status: 'rewarded' }];
  assert.deepEqual(inviteProgress({ enabled: true, friends }), { invited: 4, ordered: 1, rewarded: 2 });
  assert.deepEqual(inviteProgress(null), { invited: 0, ordered: 0, rewarded: 0 });
});

test('share links carry the whole invitation, safely encoded', () => {
  const l = inviteShareLinks('Use my code ABC & get 10% — https://albahar.qa/?ref=ABC');
  assert.ok(l.whatsapp.startsWith('https://wa.me/?text='));
  assert.ok(!l.whatsapp.includes(' ') && !l.whatsapp.slice(20).includes('&'));
  assert.ok(l.sms.startsWith('sms:?&body='));
  assert.equal(decodeURIComponent(l.sms.slice('sms:?&body='.length)), 'Use my code ABC & get 10% — https://albahar.qa/?ref=ABC');
});

test('friend statuses and day counts read naturally in Arabic', () => {
  for (const s of ['pending', 'ordered', 'rewarded', 'closed', 'whatever']) {
    const k = friendStatusKey({ status: s });
    assert.ok(en[k] && ar[k], k);
  }
  assert.equal(daysKey('invite.how_3', 1), 'invite.how_3_one');
  assert.equal(daysKey('invite.how_3', 2), 'invite.how_3_two');
  assert.equal(daysKey('invite.how_3', 7), 'invite.how_3');
  assert.equal(daysKey('invite.how_3', 14), 'invite.how_3_many');
  assert.match(translate(dicts, 'ar', daysKey('invite.how_3', 7), { days: 7 }), /7 أيام/);
  assert.match(translate(dicts, 'ar', daysKey('invite.how_3', 14), { days: 14 }), /14 يوماً/);
  assert.match(translate(dicts, 'ar', daysKey('wallet.expiry', 365), { days: 365 }), /365 يوماً/);
});
