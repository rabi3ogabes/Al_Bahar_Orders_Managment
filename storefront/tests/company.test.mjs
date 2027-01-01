import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import {
  APPLICATION_STATES, applicationTone, applyFields, applyProblems, canInviteMore, canOrderForCompany, canRemoveMember, cleanPo, companyCheckoutFields, companyErrorText,
  companyPriceMap, companyView, docProblem, draftFrom, emptyDraft, isCompanyPrice, MAX_DOC_BYTES, MEMBER_ROLES, ON_ACCOUNT_REASONS, PO_MAX, qatarMobile, qatarMonth,
  regularLineTotal, SPEND_BANDS, statementMonths,
} from '../src/lib/company.ts';
import { companyAccountsEnabled, parseCachedConfig } from '../src/lib/appConfigCore.ts';
import { readPayTo, sharedSteps } from '../src/lib/fawran.ts';
import { payReason, paymentStatusKey } from '../src/lib/payReasons.ts';
import { translate } from '../src/lib/i18nCore.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// Company accounts (docs/api/COMPANY_ACCOUNTS.md): the pure rules behind the company page, the checkout choice and the company price.

const dicts = { en, ar };
const tr = (locale, key, vars) => translate(dicts, locale, key, vars);
const money = (amount, currency = 'QAR') => ({ amount, currency, formatted: `${currency} ${amount}` });
const company = (over = {}) => ({ id: 'c1', name: 'Gulf Hotels', name_en: 'Gulf Hotels', name_ar: null, cr_number: '123456', status: 'active', discount_percent: '10.00', role: 'admin', is_owner: true,
  can_manage_members: true, can_view_account: true, on_account: { enabled: true, terms_days: 30 }, contact_name: null, contact_phone: null, contact_email: null, address: null, ...over });
const application = (status, over = {}) => ({ id: 'a1', status, status_label: status, name_en: 'Gulf Hotels', name_ar: null, cr_number: '123456', contact_name: 'Sara', contact_phone: '+97455123456',
  contact_email: 'buy@example.qa', address_id: 'ad1', address: null, monthly_spend: '5k_20k', has_document: false, reason: null, can_edit: status === 'changes_requested', submitted_at: null, reviewed_at: null, ...over });
const home = (over = {}) => ({ enabled: true, application: null, company: null, invitations: [], spend_bands: [...SPEND_BANDS], ...over });
const read = (rel) => readFileSync(fileURLToPath(new URL(rel, import.meta.url)), 'utf8');

test('the page follows where the customer stands', () => {
  assert.equal(companyView(null), 'off');
  assert.equal(companyView(undefined), 'off');
  assert.equal(companyView(home({ enabled: false })), 'off');
  assert.equal(companyView(home()), 'apply');
  assert.equal(companyView(home({ application: application('submitted') })), 'review');
  assert.equal(companyView(home({ application: application('changes_requested') })), 'changes');
  assert.equal(companyView(home({ application: application('declined') })), 'declined');
  // Approved, then removed from the company (or left): they may apply again.
  assert.equal(companyView(home({ application: application('approved') })), 'apply');
  assert.equal(companyView(home({ company: company() })), 'member');
  assert.equal(companyView(home({ company: company({ status: 'suspended' }) })), 'suspended');
  assert.equal(canOrderForCompany(home({ company: company() })), true);
  assert.equal(canOrderForCompany(home({ company: company({ status: 'suspended' }) })), false);
  assert.equal(canOrderForCompany(home({ application: application('submitted') })), false);
});

test('every application status has a colour and words in both languages', () => {
  assert.deepEqual([...APPLICATION_STATES], ['submitted', 'changes_requested', 'approved', 'declined']);
  assert.equal(applicationTone('approved'), 'success');
  assert.equal(applicationTone('submitted'), 'brass');
  assert.equal(applicationTone('changes_requested'), 'warning');
  assert.equal(applicationTone('declined'), 'danger');
  assert.equal(applicationTone('something_new'), 'sand');
  for (const b of SPEND_BANDS) for (const l of ['en', 'ar']) assert.ok(dicts[l][`company.spend.${b}`]?.trim(), `${l} ${b}`);
  for (const r of MEMBER_ROLES) for (const l of ['en', 'ar']) { assert.ok(dicts[l][`company.role.${r}`]?.trim()); assert.ok(dicts[l][`company.role.${r}_text`]?.trim()); }
});

test('the application form says what is missing before anything is sent', () => {
  const p = applyProblems(emptyDraft());
  assert.deepEqual(Object.keys(p).sort(), ['address_id', 'contact_email', 'contact_name', 'contact_phone', 'cr_number', 'monthly_spend', 'name_en']);
  for (const key of Object.values(p)) for (const l of ['en', 'ar']) assert.ok(dicts[l][key]?.trim(), `${l} ${key}`);
  const good = { name_en: ' Gulf Hotels ', name_ar: '', cr_number: '١٢٣٤٥٦', contact_name: 'Sara', contact_phone: '٥٥١٢ ٣٤٥٦', contact_email: 'buy@example.qa', address_id: 'ad1', monthly_spend: '5k_20k' };
  assert.deepEqual(applyProblems(good), {});
  assert.equal(applyProblems({ ...good, cr_number: 'CR 12' }).cr_number, 'company.err.cr');
  assert.equal(applyProblems({ ...good, contact_phone: '4412 3456' }).contact_phone, 'company.err.phone');
  assert.equal(applyProblems({ ...good, contact_email: 'nobody' }).contact_email, 'company.err.email');
  assert.equal(applyProblems({ ...good, monthly_spend: 'lots' }).monthly_spend, 'company.err.spend');
  // What is sent: trimmed, Latin digits, the phone as +974…, no empty Arabic name.
  assert.deepEqual(applyFields(good), { name_en: 'Gulf Hotels', cr_number: '123456', contact_name: 'Sara', contact_phone: '+97455123456', contact_email: 'buy@example.qa', address_id: 'ad1', monthly_spend: '5k_20k' });
  assert.equal(applyFields({ ...good, name_ar: ' فنادق الخليج ' }).name_ar, 'فنادق الخليج');
});

test('an application sent back for changes opens with what was sent', () => {
  const d = draftFrom(application('changes_requested', { name_ar: 'فنادق الخليج' }), { contact_name: 'ignored' });
  assert.equal(d.name_ar, 'فنادق الخليج');
  assert.equal(d.contact_phone, '55123456');
  assert.equal(d.contact_name, 'Sara');
  assert.equal(draftFrom(null, { contact_name: 'Sara' }).contact_name, 'Sara');
});

test('the CR document: a photo or a PDF up to 5 MB', () => {
  assert.equal(docProblem(null), null);
  assert.equal(docProblem({ type: 'application/pdf', size: 1000 }), null);
  assert.equal(docProblem({ type: 'image/jpeg', size: MAX_DOC_BYTES }), null);
  assert.equal(docProblem({ type: 'image/gif', size: 10 }), 'company.err.doc_type');
  assert.equal(docProblem({ type: 'application/pdf', size: MAX_DOC_BYTES + 1 }), 'company.err.doc_size');
});

test('a Qatar mobile number, whatever way it is typed', () => {
  for (const v of ['55123456', '5512 3456', '+974 5512 3456', '0097455123456', '٥٥١٢٣٤٥٦']) assert.equal(qatarMobile(v), '+97455123456', v);
  for (const v of ['4412 3456', '551234', '', 'abc']) assert.equal(qatarMobile(v), null, v);
});

test('the checkout choice: nothing extra for a personal order, the company and a clean PO number otherwise', () => {
  assert.deepEqual(companyCheckoutFields(false, 'PO-1'), {});
  assert.deepEqual(companyCheckoutFields(true, ''), { for_company: true });
  assert.deepEqual(companyCheckoutFields(true, '   '), { for_company: true });
  assert.deepEqual(companyCheckoutFields(true, '  PO   2026\n17 '), { for_company: true, po_number: 'PO 2026 17' });
  assert.equal(cleanPo('x'.repeat(60)).length, PO_MAX);
});

test('a company price is shown with the normal price struck through, only when it is lower', () => {
  const price = (final, regular, source = 'company') => ({ regular: money(regular), final: money(final), sale: null, discount_percent: 0, sale_ends_at: null, source });
  assert.equal(isCompanyPrice(price('900.00', '1000.00')), true);
  assert.equal(isCompanyPrice(price('1000.00', '1000.00')), false);
  assert.equal(isCompanyPrice(price('900.00', '1000.00', 'sale')), false);
  assert.equal(isCompanyPrice(null), false);
  assert.equal(regularLineTotal({ unit_price: price('900.00', '1000.00'), quantity: 2 }, (v, c) => `${c} ${v.toFixed(2)}`), 'QAR 2000.00');
  const map = companyPriceMap([{ variant_id: 'v1', product_id: 'p1', regular: money('1000.00'), company: money('900.00'), percent_off: 10 }, null]);
  assert.deepEqual(Object.keys(map), ['v1']);
  assert.equal(map.v1.percent_off, 10);
  assert.deepEqual(companyPriceMap(undefined), {});
});

test('statement months are Qatar months, newest first', () => {
  // 23:30 on 31 December UTC is already 1 January in Doha.
  assert.equal(qatarMonth(Date.parse('2026-12-31T23:30:00Z')), '2027-01');
  assert.equal(qatarMonth(Date.parse('2026-12-31T20:00:00Z')), '2026-12');
  assert.deepEqual(statementMonths('2027-02', 4), ['2027-02', '2027-01', '2026-12', '2026-11']);
  assert.equal(statementMonths('2026-12').length, 12);
  assert.deepEqual(statementMonths('junk'), []);
});

test('who may remove whom, and room for one more invitation', () => {
  const admin = company();
  const buyer = company({ can_manage_members: false, role: 'buyer' });
  assert.equal(canRemoveMember({ is_owner: false, is_me: false }, admin), true);
  assert.equal(canRemoveMember({ is_owner: true, is_me: false }, admin), false);
  assert.equal(canRemoveMember({ is_owner: false, is_me: true }, admin), false);
  assert.equal(canRemoveMember({ is_owner: false, is_me: false }, buyer), false);
  assert.equal(canInviteMore({ members: [1, 2], invitations: [1], max_members: 4 }), true);
  assert.equal(canInviteMore({ members: [1, 2, 3], invitations: [1], max_members: 4 }), false);
  assert.equal(canInviteMore(null), false);
});

test('errors are plain sentences, never codes', () => {
  assert.deepEqual(companyErrorText({ status: 403, code: 'feature_disabled', message: 'x' }), { key: 'company.err.off' });
  assert.deepEqual(companyErrorText({ status: 429, code: 'too_many_requests' }), { key: 'company.err.busy' });
  assert.deepEqual(companyErrorText({ status: 409, code: 'company_application_open', message: 'You already have an application under review.' }), { text: 'You already have an application under review.' });
  assert.deepEqual(companyErrorText({ status: 500, code: 'server_error', message: 'SQLSTATE[23505]' }), { key: 'error.generic' });
  assert.deepEqual(companyErrorText({ status: 401, code: 'unauthenticated', message: 'Unauthenticated.' }), { key: 'error.generic' });
  assert.deepEqual(companyErrorText(null), { key: 'error.generic' });
});

test('paying on account: its option, its refusals and its badge read as sentences in both languages', () => {
  for (const l of ['en', 'ar']) {
    for (const r of ON_ACCOUNT_REASONS) {
      const { key, vars } = payReason({ code: 'on_account', reason: r }, money('1000.00'), (m) => m.formatted);
      assert.equal(key, `pay.reason.${r}`);
      assert.ok(dicts[l][key]?.trim(), `${l} ${key}`);
      assert.notEqual(tr(l, key, vars), tr(l, 'pay.reason.unavailable'), `${l} ${r} has its own sentence`);
    }
    assert.ok(tr(l, 'pay.on_account').trim());
    assert.match(tr(l, 'pay.on_account_text', { days: 30, available: 'QAR 4,000.00' }), /30.*QAR 4,000\.00|QAR 4,000\.00.*30/s);
  }
  // Settled from the monthly statement: never "Awaiting payment".
  assert.equal(paymentStatusKey({ payment_status: 'pending', payment_method: 'on_account' }), 'payment.on_account_pending');
  assert.equal(paymentStatusKey({ payment_status: 'paid', payment_method: 'on_account' }), 'payment.paid');
  assert.ok(en['payment.on_account_pending'] && ar['payment.on_account_pending']);
});

test('company words exist in both languages with the same {placeholders}', () => {
  const mine = (k) => k.startsWith('company.') || k === 'account.company' || k.startsWith('pay.on_account');
  const ph = (s) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');
  const enKeys = Object.keys(en).filter(mine).sort();
  assert.deepEqual(Object.keys(ar).filter(mine).sort(), enKeys);
  assert.ok(enKeys.length > 100);
  for (const k of enKeys) {
    assert.ok(en[k].trim() && ar[k].trim(), k);
    assert.equal(ph(ar[k]), ph(en[k]), k);
    assert.match(ar[k], /[\u0600-\u06FF]/, `${k}: the Arabic text is Arabic`);
  }
});

test('company accounts stay hidden until the owner switches them on', () => {
  assert.equal(companyAccountsEnabled({ company_accounts_enabled: true }), true);
  for (const c of [{}, null, undefined, { company_accounts_enabled: false }, { company_accounts_enabled: 'true' }]) assert.equal(companyAccountsEnabled(c), false);
  assert.deepEqual(parseCachedConfig(JSON.stringify({ alternate_phone_enabled: true, company_accounts_enabled: true })), { alternate_phone_enabled: true, company_accounts_enabled: true });
  assert.equal(parseCachedConfig(JSON.stringify({ company_accounts_enabled: 'yes' })).company_accounts_enabled, undefined);
});

test('the checkout offers paying on account and sends the company choice with the quote and the order', () => {
  const checkout = read('../src/pages/Checkout.tsx');
  assert.match(checkout, /const METHODS: readonly string\[\] = \[[^\]]*'on_account'[^\]]*\]/);
  assert.match(checkout, /\.\.\.company\.fields/);
  assert.match(checkout, /<CompanyChoice /);
  assert.match(checkout, /!company\.pending/, 'no order while the PO number is still on its way to the quote');
  const account = read('../src/pages/Account.tsx');
  assert.match(account, /'\/account\/company'/);
  assert.match(read('../src/App.tsx'), /path="company"/);
});

test('how to pay the account: the same ways, bank-app steps and copy buttons as an order; an older server\'s mobile number and IBAN as the list', () => {
  const howToPay = {
    alias_mobile: null, iban: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', account_name: 'Al Bahar Trading W.L.L.', bank_name: 'Doha Bank', account_type: 'corporate',
    methods: [
      { type: 'cr', label: 'CR number', value: '12345', copy: '12345', steps: ['Fawran', 'New beneficiary', 'Corporate', 'CR'] },
      { type: 'iban', label: 'IBAN', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG', steps: ['Fawran', 'New beneficiary', 'Corporate', 'IBAN'] },
    ],
  };
  const p = readPayTo(howToPay);
  assert.deepEqual(p.methods.map((m) => [m.type, m.label, m.copy]), [['cr', 'CR number', '12345'], ['iban', 'IBAN', 'QA58DOHB00001234567890ABCDEFG']]);
  assert.equal(sharedSteps(p.methods), null, 'a corporate account: each way has its own tab');
  const older = readPayTo({ alias_mobile: '+97455123456', iban: null, account_name: null, bank_name: null });
  assert.deepEqual(older.methods.map((m) => [m.type, m.value, m.copy]), [['mobile', '+974 5512 3456', '55123456']]);
  assert.equal(older.account_name, '', 'no account name: nothing to copy');
  assert.deepEqual(readPayTo({ alias_mobile: null, iban: null, account_name: 'X', bank_name: null }).methods, [], 'nothing to pay to: the page says so');
  const page = read('../src/pages/Company.tsx');
  assert.match(page, /readPayTo\(a\.how_to_pay\.fawran\)/);
  assert.match(page, /<PayToDetails payTo=\{payTo\} \/>/, 'the same list as the order panel');
  assert.match(page, /payTo\?\.methods\.length \?/, 'no way to pay: the "no details" sentence');
});
