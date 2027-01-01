import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import {
  amountDiffers, clockOffset, compactIban, draftProblems, FAWRAN_STATES, fawranClock, fawranMobile, fawranStateOf, fawranSwitchMethod, groupIban, hintDigits,
  isAccountHint, isQatarIban, legacyMethods, MAX_RECEIPT_BYTES, PAY_METHOD_TYPES, parseAmount, payMethodLabelKey, qatarLocalInput, readFawran, readPayTo, receiptProblem,
  REJECT_REASONS, rejectHintKey, reportFailure, readMoment, reportParts, sentAtIso, serverFieldErrors, serverReported, sharedSteps, stateView,
} from '../src/lib/fawran.ts';
import { PAY_REASONS, payReason, paymentStatusKey } from '../src/lib/payReasons.ts';
import { switchCopy, switchToastKey } from '../src/lib/payFallback.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// Fawran bank transfer (docs/api/FAWRAN.md): the pure rules behind the checkout option, the order page panel and the report form.

const dicts = { en, ar };
const tr = (locale, key, vars) => translate(dicts, locale, key, vars);
const NOW = Date.parse('2026-12-29T10:00:00+03:00');
const money = (amount, currency = 'QAR') => ({ amount, currency, formatted: `${currency} ${amount}` });
// The order detail of the contract, section "Order detail".
const block = (over = {}) => ({
  state: 'awaiting_transfer', amount: money('39.00'), reference: 'AB100024',
  pay_to: { alias_mobile: '+97455123456', iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Home & Living', bank_name: 'Doha Bank' },
  report_due_at: '2026-12-29T10:30:00+03:00', require_receipt: true, can_report: true, last_report: null, can_switch_to: ['cod', 'pay_at_pickup'], ...over,
});
const order = (over = {}, fawran = {}) => ({
  id: 'o1', number: 'AB100024', status: 'pending_payment', payment_status: 'pending', payment_method: 'fawran', fulfillment_type: 'delivery',
  placed_at: '2026-12-29T10:00:00+03:00', payment_due_at: '2026-12-29T10:30:00+03:00', fawran: block(fawran), ...over,
});
const draft = (over = {}) => ({
  sender_name: 'Mariam Al-Kuwari', sender_account_hint: '4821', sender_bank: '', bank_reference: '', reported_amount: '39.00', sent_at: '',
  receipt: { type: 'image/jpeg', size: 400_000 }, ...over,
});

/* ───────────── IBAN and mobile ───────────── */

test('an IBAN is shown in groups of four and copied as one block', () => {
  assert.equal(groupIban('QA58DOHB00001234567890ABCDEFG'), 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
  assert.equal(groupIban('qa58 dohb 0000 1234 5678 90ab cdef g'), 'QA58 DOHB 0000 1234 5678 90AB CDEF G', 'lower case and spaces');
  assert.equal(groupIban('QA58-DOHB-0000-1234-5678-90AB-CDEF-G'), 'QA58 DOHB 0000 1234 5678 90AB CDEF G', 'dashes');
  assert.equal(compactIban('QA58 DOHB 0000 1234 5678 90AB CDEF G'), 'QA58DOHB00001234567890ABCDEFG');
  assert.equal(compactIban('QA٥٨ DOHB'), 'QA58DOHB', 'Arabic digits');
  assert.equal(groupIban('QA58'), 'QA58', 'no trailing space');
  assert.equal(groupIban(''), '');
});

test('a Qatar IBAN has 29 characters: QA, two check digits, a bank code of four letters and 21 letters or digits', () => {
  assert.equal(isQatarIban('QA58 DOHB 0000 1234 5678 90AB CDEF G'), true);
  assert.equal(isQatarIban('QA58DOHB00001234567890ABCDEFG'), true);
  assert.equal(isQatarIban('QA58DOHB00001234567890ABCDEF'), false, 'one short');
  assert.equal(isQatarIban('AE070331234567890123456'), false, 'another country');
  assert.equal(isQatarIban('QA5812340000123456789012345678'), false, 'bank code must be letters');
});

test('the Fawran mobile is shown with the country code and copied as the 8 local digits', () => {
  for (const raw of ['+97455123456', '0097455123456', '97455123456', '55123456', '+974 5512 3456', '٥٥١٢٣٤٥٦']) {
    assert.deepEqual(fawranMobile(raw), { display: '+974 5512 3456', copy: '55123456' }, raw);
  }
  assert.deepEqual(fawranMobile('+44 20 7946 0000'), { display: '+44 20 7946 0000', copy: '442079460000' }, 'not a Qatar number: shown as sent');
});

/* ───────────── the ways to reach the account ───────────── */

// `pay_to.methods` as the server sends it (docs/api/FAWRAN.md): labels and steps already in the customer's language, in the server's order.
const STEPS_IND_EN = ['Fawran', 'New beneficiary', 'Individual', 'Mobile number/IBAN/Alias'];
const STEPS_IND_AR = ['فوران', 'مستفيد جديد', 'فرد', 'رقم الجوال/الآيبان/الاسم المستعار'];
const corp = (tab) => ['Fawran', 'New beneficiary', 'Corporate', tab];
const individualPayTo = (over = {}) => ({
  alias_mobile: '+974 5555 1234', iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Home & Living', bank_name: 'Doha Bank', account_type: 'individual',
  methods: [
    { type: 'mobile', label: 'Fawran mobile number', value: '+974 5555 1234', copy: '55551234', steps: STEPS_IND_EN },
    { type: 'alias', label: 'Fawran alias', value: 'ALBAHAR', copy: 'ALBAHAR', steps: STEPS_IND_EN },
    { type: 'iban', label: 'IBAN', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: STEPS_IND_EN },
  ], ...over,
});
const corporatePayTo = (over = {}) => ({
  alias_mobile: null, iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Trading W.L.L.', bank_name: 'Doha Bank', account_type: 'corporate',
  methods: [
    { type: 'cr', label: 'CR number', value: '12345', copy: '12345', steps: corp('CR') },
    { type: 'iban', label: 'IBAN', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: corp('IBAN') },
  ], ...over,
});

test('the ways to reach the account are read in the server\'s order, with its labels, values, what to copy and the steps', () => {
  const p = readPayTo(corporatePayTo());
  assert.equal(p.account_type, 'corporate');
  assert.equal(p.alias_mobile, null, 'a corporate account has no mobile number');
  assert.deepEqual(p.methods, [
    { type: 'cr', label: 'CR number', value: '12345', copy: '12345', steps: ['Fawran', 'New beneficiary', 'Corporate', 'CR'] },
    { type: 'iban', label: 'IBAN', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: ['Fawran', 'New beneficiary', 'Corporate', 'IBAN'] },
  ]);
  const ind = readPayTo(individualPayTo());
  assert.equal(ind.account_type, 'individual');
  assert.deepEqual(ind.methods.map((m) => [m.type, m.copy]), [['mobile', '55551234'], ['alias', 'ALBAHAR'], ['iban', 'QA58DOHB00001234567890ABCDEFG']]);
  // Arabic labels and steps are kept as the server wrote them.
  const ar1 = readPayTo(corporatePayTo({ methods: [{ type: 'cr', label: 'رقم السجل التجاري (CR)', value: '12345', copy: '12345', steps: ['فوران', 'مستفيد جديد', 'شركة', 'CR'] }] }));
  assert.deepEqual(ar1.methods[0], { type: 'cr', label: 'رقم السجل التجاري (CR)', value: '12345', copy: '12345', steps: ['فوران', 'مستفيد جديد', 'شركة', 'CR'] });
  // The order's block goes through the same reading.
  assert.deepEqual(readFawran(order({}, { pay_to: corporatePayTo() })).pay_to, p);
  for (const t of ['mobile', 'alias', 'iban', 'cr', 'er', 'cl']) assert.ok(PAY_METHOD_TYPES.includes(t), t);
});

test('each way is checked on its own: one that cannot be shown is left out, a missing piece is filled in', () => {
  const p = readPayTo(corporatePayTo({
    account_type: 'something_new',
    methods: [
      null, 'cr', 42, [],
      { type: 'er', label: 'ER number', value: '', copy: 'x', steps: [] }, // nothing to show
      { type: 'cr', label: '  ', value: 12345, steps: 'Fawran > CR' }, // no label: the store's; a number; steps that are not a list
      { type: 'CL', value: ' 55/2020 ', copy: '   ', steps: ['Fawran', '', 7, null, ' CL '] }, // upper case type, nothing to copy: the value
      { type: 'mobile', value: '+974 5555 1234', steps: [] }, // nothing to copy: the 8 local digits
      { type: 'iban', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G' }, // nothing to copy: one block
      { type: 'wallet', label: 'Wallet ID', value: 'W-77', copy: 'W77', steps: [] }, // a newer way, with the server's words
      { type: 'wallet2', value: 'W-78' }, // a newer way with no words for it
    ],
  }));
  assert.equal(p.account_type, null, 'an account type this store does not know');
  assert.deepEqual(p.methods, [
    { type: 'cr', label: null, value: '12345', copy: '12345', steps: [] },
    { type: 'cl', label: null, value: '55/2020', copy: '55/2020', steps: ['Fawran', '7', 'CL'] },
    { type: 'mobile', label: null, value: '+974 5555 1234', copy: '55551234', steps: [] },
    { type: 'iban', label: null, value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: [] },
    { type: 'wallet', label: 'Wallet ID', value: 'W-77', copy: 'W77', steps: [] },
  ]);
});

test('an older server sends no methods: the list is the mobile number and the IBAN, shown and copied as before, with no steps', () => {
  const legacy = { alias_mobile: '+97455123456', iban: 'qa58dohb00001234567890abcdefg', account_name: 'Al Bahar', bank_name: 'Doha Bank' };
  const want = [
    { type: 'mobile', label: null, value: '+974 5512 3456', copy: '55123456', steps: [] },
    { type: 'iban', label: null, value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: [] },
  ];
  const p = readPayTo(legacy);
  assert.deepEqual(p, { ...legacy, account_type: null, methods: want });
  assert.deepEqual(readPayTo({ ...legacy, methods: null }).methods, want, 'null');
  assert.deepEqual(readPayTo({ ...legacy, methods: [] }).methods, want, 'an empty list');
  assert.deepEqual(readPayTo({ ...legacy, methods: [{ type: 'cr' }, { value: 'x' }] }).methods, want, 'nothing in the list can be shown');
  assert.deepEqual(readPayTo({ ...legacy, iban: null }).methods, want.slice(0, 1), 'mobile only');
  assert.deepEqual(readPayTo({ ...legacy, alias_mobile: null }).methods, want.slice(1), 'IBAN only');
  assert.deepEqual(legacyMethods(null, null), []);
  assert.deepEqual(readPayTo(undefined), { alias_mobile: null, iban: null, account_name: '', bank_name: null, account_type: null, methods: [] });
  // The order block of an older server (the contract's sample) reads the same way.
  assert.deepEqual(readFawran(order()).pay_to.methods.map((m) => [m.type, m.value, m.copy]), [['mobile', '+974 5512 3456', '55123456'], ['iban', 'QA58 DOHB 0000 1234 5678 90AB CDEF G', 'QA58DOHB00001234567890ABCDEFG']]);
  // The store's own words for a way without a label: the mobile number and the IBAN keep theirs, in both languages.
  assert.equal(payMethodLabelKey('mobile'), 'fawran.mobile');
  assert.equal(payMethodLabelKey('iban'), 'fawran.iban');
  for (const t of PAY_METHOD_TYPES) for (const d of [en, ar]) assert.ok(d[payMethodLabelKey(t)]?.trim(), `${t} ${payMethodLabelKey(t)}`);
  assert.equal(en[payMethodLabelKey('cr')], 'CR number');
  assert.equal(ar[payMethodLabelKey('cr')], 'رقم السجل التجاري (CR)');
});

test('the bank-app steps: once under the list when every way shares them (individual), else under each way (corporate)', () => {
  assert.deepEqual(sharedSteps(readPayTo(individualPayTo()).methods), STEPS_IND_EN);
  assert.deepEqual(sharedSteps(readPayTo(individualPayTo({ methods: individualPayTo().methods.map((m) => ({ ...m, steps: STEPS_IND_AR })) })).methods), STEPS_IND_AR);
  assert.equal(sharedSteps(readPayTo(corporatePayTo()).methods), null);
  assert.deepEqual(sharedSteps(readPayTo(corporatePayTo({ methods: corporatePayTo().methods.slice(0, 1) })).methods), corp('CR'), 'one way: its steps once');
  assert.equal(sharedSteps(readPayTo({ alias_mobile: '55123456', iban: 'QA58DOHB00001234567890ABCDEFG' }).methods), null, 'an older server: no steps');
  assert.equal(sharedSteps([]), null);
  const mixed = readPayTo(corporatePayTo({ methods: [{ ...corporatePayTo().methods[0], steps: [] }, corporatePayTo().methods[1]] })).methods;
  assert.equal(sharedSteps(mixed), null, 'some ways without steps: each shows its own');
  const sameLength = readPayTo(corporatePayTo({ methods: [corporatePayTo().methods[0], { ...corporatePayTo().methods[1], steps: corp('ER') }] })).methods;
  assert.equal(sharedSteps(sameLength), null, 'the same number of steps is not the same steps');
  for (const k of ['fawran.any_one', 'fawran.steps_label']) for (const d of [en, ar]) assert.ok(d[k]?.trim(), k);
  assert.equal(tr('ar', 'fawran.steps_label'), 'في تطبيق البنك:');
});

/* ───────────── the report form ───────────── */

test('the last 4 digits: exactly four digits, Arabic digits accepted, nothing else kept while typing', () => {
  for (const ok of ['1234', '0000', '١٢٣٤', ' 4821 ']) assert.equal(isAccountHint(ok), true, ok);
  for (const bad of ['123', '12345', 'abcd', '12 4', '', '12-4', 'QA12']) assert.equal(isAccountHint(bad), false, bad);
  assert.equal(hintDigits('12a3456'), '1234');
  assert.equal(hintDigits('٤٨٢١'), '4821');
  assert.equal(hintDigits('48 21'), '4821');
  assert.equal(hintDigits('x'), '');
});

test('an amount is read the way people type it, and refused when it is not money above zero', () => {
  const cases = { '39': '39.00', '39.5': '39.50', '39.00': '39.00', '1,250.00': '1250.00', '1,250': '1250.00', '39,50': '39.50', '٣٩٫٥٠': '39.50', ' 39 ': '39.00', '١٬٢٥٠': '1250.00' };
  for (const [typed, want] of Object.entries(cases)) assert.equal(parseAmount(typed), want, typed);
  for (const bad of ['0', '0.00', '-5', 'abc', '', '39.555', '39..5', 'QAR 39', '1e3']) assert.equal(parseAmount(bad), null, bad);
});

test('a different amount is a soft warning, not an error', () => {
  assert.equal(amountDiffers('39', '39.00'), false);
  assert.equal(amountDiffers('39.00', '39.00'), false);
  assert.equal(amountDiffers('40', '39.00'), true);
  assert.equal(amountDiffers('38.99', '39.00'), true);
  assert.equal(amountDiffers('', '39.00'), false, 'nothing typed yet: no warning');
  assert.equal(amountDiffers('abc', '39.00'), false, 'not an amount: the field error says so instead');
});

test('the receipt: JPEG, PNG or WebP up to 8 MB, required only when the server says so', () => {
  assert.equal(MAX_RECEIPT_BYTES, 8 * 1024 * 1024);
  assert.equal(receiptProblem(null, true), 'fawran.err.receipt_required');
  assert.equal(receiptProblem(null, false), null);
  for (const type of ['image/jpeg', 'image/png', 'image/webp']) assert.equal(receiptProblem({ type, size: 1000 }, true), null, type);
  for (const type of ['application/pdf', 'image/heic', 'image/gif', '']) assert.equal(receiptProblem({ type, size: 1000 }, true), 'fawran.err.receipt_type', type);
  assert.equal(receiptProblem({ type: 'image/png', size: MAX_RECEIPT_BYTES }, true), null, 'exactly 8 MB');
  assert.equal(receiptProblem({ type: 'image/png', size: MAX_RECEIPT_BYTES + 1 }, false), 'fawran.err.receipt_size');
});

test('the time sent is Qatar time and cannot be in the future', () => {
  assert.equal(sentAtIso('2026-12-29T09:41'), '2026-12-29T09:41:00+03:00');
  assert.equal(sentAtIso('2026-12-29T09:41:30'), '2026-12-29T09:41:00+03:00');
  assert.equal(sentAtIso(''), null);
  assert.equal(sentAtIso('yesterday'), null);
  assert.equal(qatarLocalInput(NOW), '2026-12-29T10:00', 'the latest time the field offers');
  assert.equal(qatarLocalInput(Date.parse('2026-12-29T22:30:00Z')), '2026-12-30T01:30', 'past midnight in Qatar');
});

test('the form is checked before it is sent, field by field, with the server rules', () => {
  const ok = { requireReceipt: true, nowMs: NOW };
  assert.deepEqual(draftProblems(draft(), ok), {});
  assert.deepEqual(draftProblems(draft({ receipt: null }), { ...ok, requireReceipt: false }), {}, 'receipt optional');
  assert.deepEqual(draftProblems(draft({ sender_name: 'M' }), ok), { sender_name: 'fawran.err.name' });
  assert.deepEqual(draftProblems(draft({ sender_name: 'x'.repeat(121) }), ok), { sender_name: 'fawran.err.name' });
  assert.deepEqual(draftProblems(draft({ sender_account_hint: '482' }), ok), { sender_account_hint: 'fawran.err.hint4' });
  assert.deepEqual(draftProblems(draft({ reported_amount: '' }), ok), { reported_amount: 'fawran.err.amount' });
  assert.deepEqual(draftProblems(draft({ bank_reference: 'FT 2612/29' }), ok), { bank_reference: 'fawran.err.reference' });
  assert.deepEqual(draftProblems(draft({ bank_reference: 'FT2612-29ABC' }), ok), {});
  assert.deepEqual(draftProblems(draft({ bank_reference: 'A'.repeat(65) }), ok), { bank_reference: 'fawran.err.reference' });
  assert.deepEqual(draftProblems(draft({ sender_bank: 'x'.repeat(61) }), ok), { sender_bank: 'fawran.err.bank' });
  assert.deepEqual(draftProblems(draft({ sent_at: '2026-12-29T09:55' }), ok), {});
  assert.deepEqual(draftProblems(draft({ sent_at: '2026-12-29T10:00' }), ok), {}, 'now');
  assert.deepEqual(draftProblems(draft({ sent_at: '2026-12-29T10:30' }), ok), { sent_at: 'fawran.err.sent_at_future' });
  assert.deepEqual(draftProblems(draft({ receipt: null }), ok), { receipt: 'fawran.err.receipt_required' });
  assert.deepEqual(Object.keys(draftProblems(draft({ sender_name: '', sender_account_hint: '', reported_amount: 'x', receipt: null }), ok)),
    ['sender_name', 'sender_account_hint', 'reported_amount', 'receipt']);
});

test('the request carries the contract fields; empty optional ones are left out, the amount and time normalised', () => {
  assert.deepEqual(reportParts(draft({ reported_amount: '39' })), [['sender_name', 'Mariam Al-Kuwari'], ['sender_account_hint', '4821'], ['reported_amount', '39.00']]);
  assert.deepEqual(new Map(reportParts(draft({ sender_bank: ' QNB ', bank_reference: 'FT2612', sent_at: '2026-12-29T09:41', sender_account_hint: '٤٨٢١' }))), new Map([
    ['sender_name', 'Mariam Al-Kuwari'], ['sender_account_hint', '4821'], ['sender_bank', 'QNB'], ['bank_reference', 'FT2612'], ['reported_amount', '39.00'], ['sent_at', '2026-12-29T09:41:00+03:00'],
  ]));
});

test('the server\'s validation messages go to their field', () => {
  assert.deepEqual(serverFieldErrors({ sender_account_hint: ['Enter 4 digits.'], 'receipt.0': ['Too large.'], other: ['x'] }), { sender_account_hint: 'Enter 4 digits.', receipt: 'Too large.' });
  assert.deepEqual(serverFieldErrors({ receipt: 'One message' }), { receipt: 'One message' });
  assert.deepEqual(serverFieldErrors(undefined), {});
});

test('a refused report is explained in plain words; the order is read again when it moved on', () => {
  assert.deepEqual(reportFailure(409, 'fawran_report_not_allowed'), { key: 'fawran.err.not_allowed', refresh: true, close: true });
  assert.deepEqual(reportFailure(409, 'fawran_report_window_passed'), { key: 'fawran.err.window_passed', refresh: true, close: true });
  assert.deepEqual(reportFailure(422, 'validation_failed'), { key: 'fawran.err.check_fields', refresh: false, close: false });
  assert.deepEqual(reportFailure(429, 'too_many_requests'), { key: 'fawran.err.busy', refresh: false, close: false });
  assert.deepEqual(reportFailure(0, 'network_error'), { key: 'fawran.err.network', refresh: false, close: false });
  assert.deepEqual(reportFailure(413, 'error'), { key: 'fawran.err.receipt_size', refresh: false, close: false });
  assert.deepEqual(reportFailure(500, 'server_error'), { key: 'fawran.err.generic', refresh: false, close: false });
  assert.deepEqual(reportFailure(503, 'session_refresh_unavailable'), { key: 'fawran.err.generic', refresh: false, close: false });
});

/* ───────────── the clock ───────────── */

test('the time left: minutes and seconds under an hour, hours beyond, amber for the last five minutes', () => {
  const due = '2026-12-29T10:30:00+03:00';
  const at = (s) => fawranClock(due, Date.parse('2026-12-29T10:30:00+03:00') - s * 1000, '2026-12-29T10:00:00+03:00');
  assert.deepEqual([at(30 * 60).kind, at(30 * 60).text, at(30 * 60).urgent, at(30 * 60).progress], ['short', '30:00', false, 1]);
  assert.deepEqual([at(27 * 60 + 41).text, at(27 * 60 + 41).minutes], ['27:41', 28]);
  assert.deepEqual([at(5 * 60).text, at(5 * 60).urgent], ['05:00', true]);
  assert.deepEqual([at(5 * 60 + 1).urgent], [false]);
  assert.equal(at(0.4).text, '00:01', 'seconds round up: 00:00 shows only once it is over');
  assert.equal(at(15 * 60).progress, 0.5);
  const over = at(-3);
  assert.deepEqual([over.kind, over.remainingMs, over.urgent, over.progress], ['over', 0, false, 0]);
  const long = fawranClock('2026-12-30T10:00:00+03:00', NOW + 5_000);
  assert.deepEqual([long.kind, long.text, long.progress], ['long', '23:59:55', null]);
  assert.equal(fawranClock(null, NOW).kind, 'none');
  assert.equal(fawranClock('not a time', NOW).kind, 'none');
});

/* ───────────── the states ───────────── */

test('the state comes from the server\'s fawran block, else from the payment status', () => {
  for (const s of FAWRAN_STATES) assert.equal(fawranStateOf(order({}, { state: s })), s, s);
  assert.equal(fawranStateOf(order({ payment_method: 'cod' })), null, 'not a Fawran order');
  const bare = (payment_status, status = 'pending_payment') => fawranStateOf({ payment_method: 'fawran', payment_status, status });
  assert.equal(bare('pending'), 'awaiting_transfer');
  assert.equal(bare('processing'), 'awaiting_verification');
  assert.equal(bare('paid', 'confirmed'), 'verified');
  assert.equal(bare('refunded', 'cancelled'), 'expired', 'a cancelled order reads as over');
  assert.equal(bare('failed'), 'rejected');
  assert.equal(bare('expired', 'cancelled'), 'expired');
  assert.equal(fawranStateOf(order({ payment_status: 'processing' }, { state: 'something_new' })), 'awaiting_verification', 'a state this store does not know');
});

test('the block is read field by field; anything missing becomes a safe empty value', () => {
  const info = readFawran(order());
  assert.equal(info.state, 'awaiting_transfer');
  assert.equal(info.reference, 'AB100024');
  assert.equal(info.require_receipt, true);
  assert.equal(info.can_report, true);
  assert.deepEqual(info.can_switch_to, ['cod', 'pay_at_pickup']);
  const thin = readFawran(order({}, { pay_to: { account_name: 'Al Bahar' }, can_switch_to: undefined, last_report: { status: 'submitted' }, require_receipt: undefined, can_report: undefined }));
  assert.deepEqual(thin.pay_to, { alias_mobile: null, iban: null, account_name: 'Al Bahar', bank_name: null, account_type: null, methods: [] });
  assert.deepEqual(thin.can_switch_to, []);
  assert.equal(thin.last_report, null, 'a report without a time is not shown');
  assert.equal(thin.require_receipt, true, 'when in doubt the receipt is asked for');
  assert.equal(thin.can_report, false, 'when in doubt the form stays closed');
  assert.equal(readFawran(order({ fawran: null })), null);
  assert.equal(readFawran(order({}, { amount: null })), null, 'no amount, no details to show');
  assert.equal(readFawran({ payment_method: 'sadad', fawran: block() }), null);
  assert.equal(info.server_now, null, 'an older server sends no clock');
  assert.equal(readFawran(order({}, { server_now: '2026-12-29T10:00:05+03:00' })).server_now, '2026-12-29T10:00:05+03:00');
  assert.equal(readFawran(order({}, { server_now: 'soon' })).server_now, null, 'a time that cannot be read is ignored');
});

test('the server\'s clock corrects the device clock for the countdown; without it the device clock is used', () => {
  const read = Date.parse('2026-12-29T09:50:00+03:00'); // this phone is 10 minutes slow
  const server = '2026-12-29T10:00:00+03:00';
  assert.equal(clockOffset(server, read), 10 * 60_000);
  assert.equal(clockOffset('2026-12-29T09:45:00+03:00', read), -5 * 60_000, 'a fast phone gives a negative correction');
  assert.equal(clockOffset(null, read), 0);
  assert.equal(clockOffset(undefined, read), 0);
  assert.equal(clockOffset('not a time', read), 0);
  assert.equal(clockOffset(server, NaN), 0);
  assert.equal(clockOffset(server, 0), 0, 'an unknown read moment changes nothing');
  // The deadline is 30 minutes after the server's 10:00. A minute later on the slow phone (09:51) the countdown still shows 29:00, not 39:00.
  const due = '2026-12-29T10:30:00+03:00';
  const offset = clockOffset(server, read);
  const later = read + 60_000;
  assert.equal(fawranClock(due, later + offset).text, '29:00');
  assert.equal(fawranClock(due, later).text, '39:00', 'what the uncorrected device clock would say');
  // A fast phone would think the time was up; the correction keeps the order open until the server's deadline.
  const fast = clockOffset(server, Date.parse('2026-12-29T10:45:00+03:00'));
  assert.equal(fawranClock(due, Date.parse('2026-12-29T10:45:00+03:00') + fast).kind, 'short');
  assert.equal(fawranClock(due, Date.parse('2026-12-29T10:45:00+03:00')).kind, 'over');
  // The same correction for the other checks that read the clock.
  const o = order({}, { server_now: server });
  assert.equal(fawranSwitchMethod(o, Date.parse('2026-12-29T10:45:00+03:00') + fast), 'cod');
  // 10:00 Qatar time is in the past for the server (10:01) though after the slow phone's 09:51.
  assert.deepEqual(draftProblems(draft({ sent_at: '2026-12-29T10:00' }), { requireReceipt: true, nowMs: later + offset }), {}, 'a real time after the slow phone\'s clock is not "in the future"');
  assert.equal(draftProblems(draft({ sent_at: '2026-12-29T10:00' }), { requireReceipt: true, nowMs: later }).sent_at, 'fawran.err.sent_at_future', 'what the uncorrected clock would say');
});

test('the moment an answer was read: the earliest of first seen and stored, whichever is known', () => {
  assert.equal(readMoment(1000, 5000), 1000, 'a live update stores the same answer again later');
  assert.equal(readMoment(5000, 1000), 1000, 'an answer read in advance is first seen later');
  assert.equal(readMoment(null, 2000), 2000);
  assert.equal(readMoment(3000, 0), 3000, 'React Query says 0 when it never stored the data');
  assert.equal(readMoment(undefined, NaN), null);
});

test('what was reported: the server\'s record when it gives one, else what this browser remembers sending', () => {
  assert.equal(serverReported(null), false);
  assert.equal(serverReported({ submitted_at: 'x', status: 'submitted' }), false, 'an older server: use the memory');
  assert.equal(serverReported({ submitted_at: 'x', status: 'submitted', sender_bank: null }), true, 'an empty field is still the server saying');
  assert.equal(serverReported({ submitted_at: 'x', status: 'submitted', reported_amount: money('39.00'), has_receipt: true }), true);
});

test('every state has its title, sentence and colour, in both languages', () => {
  const tones = { awaiting_transfer: 'brass', awaiting_verification: 'warning', verified: 'success', rejected: 'danger', expired: 'muted' };
  for (const s of FAWRAN_STATES) {
    const v = stateView(s);
    assert.equal(v.tone, tones[s], s);
    for (const k of [v.title, v.text, v.announce]) for (const d of [en, ar]) assert.ok(d[k]?.trim(), `${s}: ${k}`);
  }
  assert.equal(en[stateView('awaiting_verification').title], 'We’ve received your transfer details');
  assert.equal(ar[stateView('awaiting_transfer').title], 'تفضّلوا بإرسال التحويل لتأكيد طلبكم');
});

test('every reason a transfer is refused has a label and a next step; an unknown one reads as "other"', () => {
  for (const r of REJECT_REASONS) {
    assert.equal(rejectHintKey(r), `fawran.rejected.hint.${r}`);
    for (const d of [en, ar]) { assert.ok(d[`fawran.reason.${r}`]?.trim(), r); assert.ok(d[`fawran.rejected.hint.${r}`]?.trim(), r); }
  }
  assert.equal(rejectHintKey('a_new_reason'), 'fawran.rejected.hint.other');
  assert.equal(rejectHintKey(null), 'fawran.rejected.hint.other');
  assert.match(tr('en', 'fawran.rejected.hint.wrong_amount', { amount: 'QAR 39.00' }), /QAR 39\.00/);
});

test('paying another way: only while nothing is paid or under review, and the way that fits how the order is received', () => {
  assert.equal(fawranSwitchMethod(order(), NOW), 'cod');
  assert.equal(fawranSwitchMethod(order({ fulfillment_type: 'pickup' }), NOW), 'pay_at_pickup');
  assert.equal(fawranSwitchMethod(order({}, { state: 'rejected', report_due_at: '2026-12-30T10:00:00+03:00' }), NOW), 'cod');
  assert.equal(fawranSwitchMethod(order({}, { can_switch_to: ['pay_at_pickup'] }), NOW), 'pay_at_pickup', 'only what the server offers');
  assert.equal(fawranSwitchMethod(order({}, { can_switch_to: [] }), NOW), null);
  assert.equal(fawranSwitchMethod(order({}, { can_switch_to: ['sadad'] }), NOW), null, 'not a way this switch knows');
  assert.equal(fawranSwitchMethod(order({ payment_status: 'processing' }, { state: 'awaiting_verification' }), NOW), null, 'the customer may have paid');
  assert.equal(fawranSwitchMethod(order({ status: 'confirmed', payment_status: 'paid' }, { state: 'verified' }), NOW), null);
  assert.equal(fawranSwitchMethod(order({}, { report_due_at: '2026-12-29T09:59:00+03:00' }), NOW), null, 'the time is up');
  assert.equal(fawranSwitchMethod(order({ fawran: null }), NOW), null, 'no block');
});

test('the switch away from Fawran says not to send a transfer, and "paid" means the transfer was confirmed', () => {
  for (const m of ['cod', 'pay_at_pickup']) {
    const c = switchCopy(m, 'fawran');
    assert.equal(c.body, `order.pay_instead.${m}.body_fawran`);
    assert.equal(switchCopy(m).body, `order.pay_instead.${m}.body`, 'card payments keep their sentence');
    for (const k of Object.values(c)) for (const d of [en, ar]) assert.ok(d[k]?.trim(), k);
    assert.match(tr('en', c.body, { amount: 'QAR 39.00' }), /don’t send a Fawran transfer/);
    assert.equal(switchToastKey('paid', m, 'fawran'), 'order.pay_instead.paid_fawran');
    assert.equal(switchToastKey('paid', m), 'order.pay_instead.paid');
    assert.equal(switchToastKey('switched', m, 'fawran'), `order.pay_instead.${m}.done`);
  }
});

/* ───────────── the words of the contract ───────────── */

test('payment badges use the words of the contract for a Fawran order, in both languages', () => {
  const words = {
    'payment.fawran_pending': ['Waiting for your transfer', 'بانتظار تحويلك'],
    'payment.fawran_processing': ['Awaiting verification', 'بانتظار التحقق'],
    'payment.fawran_rejected': ['Transfer not confirmed', 'لم يتم تأكيد التحويل'],
    'payment.paid': ['Paid', 'مدفوع'],
    'pay.fawran': ['Fawran bank transfer', 'تحويل فوران'],
  };
  for (const [k, [e, a]] of Object.entries(words)) { assert.equal(en[k], e, k); assert.equal(ar[k], a, k); }
  const key = (payment_status, state) => paymentStatusKey({ payment_method: 'fawran', payment_status, ...(state ? { fawran: { state } } : {}) });
  assert.equal(key('pending', 'awaiting_transfer'), 'payment.fawran_pending');
  assert.equal(key('processing', 'awaiting_verification'), 'payment.fawran_processing');
  assert.equal(key('failed', 'rejected'), 'payment.fawran_rejected');
  assert.equal(key('paid', 'verified'), 'payment.paid');
  assert.equal(key('pending'), 'payment.fawran_pending', 'the orders list has no block');
  assert.equal(key('processing'), 'payment.fawran_processing');
  assert.equal(key('failed'), 'payment.fawran_rejected');
  assert.equal(key('expired'), 'payment.expired');
  assert.equal(key('refunded'), 'payment.refunded');
  assert.equal(paymentStatusKey({ payment_method: 'sadad', payment_status: 'pending' }), 'payment.pending', 'other methods unchanged');
  assert.equal(paymentStatusKey({ payment_method: 'cod', payment_status: 'pending' }), 'payment.cod_pending');
});

test('Fawran outside its limits says the limit next to the basket total; Money or a bare amount', () => {
  const total = money('2500.00');
  const fmt = (m) => m.formatted || `QAR ${m.amount}`;
  assert.deepEqual(payReason({ code: 'fawran', reason: 'outside_limits', limits: { max: money('2000.00') } }, total, fmt), { key: 'pay.reason.fawran_max', vars: { max: 'QAR 2000.00', total: 'QAR 2500.00' } });
  assert.deepEqual(payReason({ code: 'fawran', reason: 'outside_limits', limits: { min: '50', max: '2000' } }, money('20.00'), fmt), { key: 'pay.reason.fawran_min', vars: { min: 'QAR 50.00', total: 'QAR 20.00' } });
  assert.deepEqual(payReason({ code: 'fawran', reason: 'outside_limits', limits: { min: 50, max: 2000 } }, total, fmt).key, 'pay.reason.fawran_max', 'numbers');
  assert.deepEqual(payReason({ code: 'fawran', reason: 'outside_limits' }, total, fmt), { key: 'pay.reason.fawran_limits', vars: {} }, 'no limits sent');
  assert.deepEqual(payReason({ code: 'fawran', reason: 'temporarily_unavailable' }, total, fmt), { key: 'pay.reason.temporarily_unavailable', vars: {} });
  assert.deepEqual(payReason({ code: 'cod', reason: 'outside_cod_limits', limits: { max: money('1000.00') } }, total, fmt).key, 'pay.reason.cod_max', 'cash on delivery unchanged');
  assert.ok(PAY_REASONS.includes('outside_limits'));
  for (const k of ['pay.reason.fawran_max', 'pay.reason.fawran_min', 'pay.reason.fawran_limits', 'pay.reason.outside_limits', 'pay.fawran_text', 'checkout.fawran_next']) {
    for (const d of [en, ar]) assert.ok(d[k]?.trim(), k);
  }
  assert.equal(tr('ar', 'pay.reason.fawran_max', { max: 'X', total: 'Y' }), 'التحويل عبر فوران متاح للطلبات حتى X، وقيمة سلّتكم Y.');
});

test('every Fawran sentence exists in English and Arabic, with the same placeholders, and Arabic is Arabic', () => {
  const placeholders = (s) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');
  const keys = Object.keys(en).filter((k) => k.startsWith('fawran.') || /fawran/.test(k));
  assert.ok(keys.length > 100, `${keys.length} keys`);
  for (const k of keys) {
    assert.ok(en[k]?.trim(), `en ${k}`);
    assert.ok(ar[k]?.trim(), `ar ${k}`);
    assert.equal(placeholders(ar[k]), placeholders(en[k]), k);
    if (!/^(fawran\.(iban|copy_label|copied_sr|form\.for|verify\.from_value))$/.test(k)) assert.match(ar[k], /[\u0600-\u06ff]/, `ar ${k} is Arabic`);
  }
});

test('every key the Fawran screens use is written in both languages', () => {
  const src = ['src/components/Fawran.tsx', 'src/components/FawranPayTo.tsx', 'src/pages/Checkout.tsx']
    .map((f) => readFileSync(fileURLToPath(new URL(`../${f}`, import.meta.url)), 'utf8')).join('\n');
  const used = new Set([...src.matchAll(/'((?:fawran|pay|checkout|payment)\.[a-z0-9_.]+[a-z0-9_])'/g)].map((m) => m[1]));
  // Keys built at run time are checked above (states, reasons, hints); these are the literal ones.
  for (const k of used) {
    if (k.endsWith('.') || ['fawran.reason', 'fawran.err', 'fawran.rejected.hint'].includes(k)) continue;
    assert.ok(k in en, `en ${k}`);
    assert.ok(k in ar, `ar ${k}`);
  }
  assert.ok(used.has('fawran.sent_cta') && used.has('fawran.form.submit') && used.has('checkout.fawran_next'));
});
