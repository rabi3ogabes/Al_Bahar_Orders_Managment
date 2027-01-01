import test, { after, before } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

// Where to send a Fawran transfer (components/FawranPayTo.tsx), rendered in English and Arabic: every way to reach the account with its copy
// button, and the steps in the bank app once (individual account) or under each way (corporate). The page is compiled by Vite (no browser);
// the copy button itself is clicked in tests/e2e/fawran.e2e.mjs.

const root = fileURLToPath(new URL('..', import.meta.url));
let vite;
let PayToDetails;
let I18nProvider;
let readPayTo;

before(async () => {
  vite = await createServer({
    root, configFile: false, logLevel: 'error', appType: 'custom',
    server: { middlewareMode: true, hmr: false, ws: false }, optimizeDeps: { noDiscovery: true, include: [] }, esbuild: { jsx: 'automatic' },
  });
  ({ PayToDetails } = await vite.ssrLoadModule('/src/components/FawranPayTo.tsx'));
  ({ I18nProvider } = await vite.ssrLoadModule('/src/lib/i18n.tsx'));
  ({ readPayTo } = await vite.ssrLoadModule('/src/lib/fawran.ts'));
});
after(() => vite?.close());

/** The markup of the list for this `pay_to`, in that language (the page's `?lang=` picks it, as in the store). */
function render(payTo, lang = 'en') {
  globalThis.location = { search: `?lang=${lang}`, href: `http://store.test/?lang=${lang}`, pathname: '/' };
  return renderToStaticMarkup(createElement(I18nProvider, null, createElement(PayToDetails, { payTo: readPayTo(payTo) })));
}
/** The element with this test id, from its opening tag to its matching closing tag. */
function part(html, testId) {
  const start = html.indexOf(`data-testid="${testId}"`);
  if (start < 0) return null;
  const open = html.lastIndexOf('<', start);
  const tag = /^<(\w+)/.exec(html.slice(open))[1];
  let depth = 0;
  const re = new RegExp(`<(/?)${tag}\\b[^>]*>`, 'g');
  re.lastIndex = open;
  for (let m = re.exec(html); m; m = re.exec(html)) {
    depth += m[1] ? -1 : 1;
    if (!depth) return html.slice(open, re.lastIndex);
  }
  return null;
}
const text = (html) => html.replace(/<[^>]+>/g, ' ').replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
const count = (html, needle) => html.split(needle).length - 1;

const IBAN = { type: 'iban', value: 'QA58 DOHB 0000 1234 5678 90AB CDEF G', copy: 'QA58DOHB00001234567890ABCDEFG' };
const corporate = (lang = 'en') => ({
  alias_mobile: null, iban: IBAN.value, account_name: 'Al Bahar Trading W.L.L.', bank_name: 'Doha Bank', account_type: 'corporate',
  methods: lang === 'ar'
    ? [{ type: 'cr', label: 'رقم السجل التجاري (CR)', value: '12345', copy: '12345', steps: ['فوران', 'مستفيد جديد', 'شركة', 'CR'] },
      { ...IBAN, label: 'رقم الآيبان', steps: ['فوران', 'مستفيد جديد', 'شركة', 'IBAN'] }]
    : [{ type: 'cr', label: 'CR number', value: '12345', copy: '12345', steps: ['Fawran', 'New beneficiary', 'Corporate', 'CR'] },
      { ...IBAN, label: 'IBAN', steps: ['Fawran', 'New beneficiary', 'Corporate', 'IBAN'] }],
});
const STEPS = ['Fawran', 'New beneficiary', 'Individual', 'Mobile number/IBAN/Alias'];
const individual = () => ({
  alias_mobile: '+974 5555 1234', iban: IBAN.value, account_name: 'Al Bahar Home & Living', bank_name: 'Doha Bank', account_type: 'individual',
  methods: [
    { type: 'mobile', label: 'Fawran mobile number', value: '+974 5555 1234', copy: '55551234', steps: STEPS },
    { type: 'alias', label: 'Fawran alias', value: 'ALBAHAR', copy: 'ALBAHAR', steps: STEPS },
    { ...IBAN, label: 'IBAN', steps: STEPS },
  ],
});

test('a corporate account: the CR row with its copy button and its own steps, then the IBAN with its own', () => {
  const html = render(corporate());
  const cr = part(html, 'fawran-method-cr');
  assert.ok(cr, 'the CR row');
  assert.match(text(cr), /^CR number 12345 Copy/);
  assert.match(cr, /aria-label="Copy: CR number"/);
  assert.match(cr, /<bdi dir="ltr">12345<\/bdi>/, 'the number reads left to right');
  assert.equal(text(part(cr, 'fawran-steps-cr')), 'In your bank app: Fawran New beneficiary Corporate CR');
  assert.equal(count(part(cr, 'fawran-steps-cr'), '<li'), 4, 'one step each');
  assert.equal(count(part(cr, 'fawran-steps-cr'), 'lucide-chevron-right'), 3, 'a chevron between the steps, pointing the reading way');
  const iban = part(html, 'fawran-method-iban');
  assert.match(iban, /font-mono/, 'the IBAN in the fixed-width font');
  assert.equal(text(part(iban, 'fawran-steps-iban')), 'In your bank app: Fawran New beneficiary Corporate IBAN');
  assert.equal(part(html, 'fawran-steps'), null, 'no shared steps line');
  assert.equal(part(html, 'fawran-method-mobile'), null, 'a corporate account has no mobile number');
  assert.match(text(html), /^Use any one of these, whichever your bank app offers\./, 'two ways: the customer may use either');
  assert.ok(html.indexOf('fawran-method-cr') < html.indexOf('fawran-method-iban'), 'in the server\'s order');
  assert.match(text(html), /Account name Al Bahar Trading W\.L\.L\. Copy.*Bank Doha Bank/, 'account name and bank as before');
});

test('the corporate steps in Arabic: the server\'s words, each isolated, the chevrons pointing left', () => {
  const html = render(corporate('ar'), 'ar');
  const steps = part(html, 'fawran-steps-cr');
  assert.equal(text(steps), 'في تطبيق البنك: فوران مستفيد جديد شركة CR');
  assert.equal(count(steps, '<bdi>'), 4, 'each step in its own <bdi>');
  assert.equal(count(steps, 'lucide-chevron-left'), 3);
  assert.equal(count(steps, 'lucide-chevron-right'), 0);
  assert.match(text(part(html, 'fawran-method-cr')), /^رقم السجل التجاري \(CR\) 12345 نسخ/);
  assert.match(text(html), /^استخدموا أيًّا منها/);
});

test('an individual account: every way shares the steps, so they are shown once, under the list', () => {
  const html = render(individual());
  for (const t of ['mobile', 'alias', 'iban']) assert.ok(part(html, `fawran-method-${t}`), t);
  assert.equal(count(html, 'data-testid="fawran-steps"'), 1, 'once');
  assert.equal(count(html, 'data-testid="fawran-steps-'), 0, 'not under each way');
  assert.equal(text(part(html, 'fawran-steps')), 'In your bank app: Fawran New beneficiary Individual Mobile number/IBAN/Alias');
  assert.ok(html.indexOf('data-testid="fawran-steps"') > html.indexOf('Doha Bank'), 'under the list');
  assert.match(text(part(html, 'fawran-method-mobile')), /^Fawran mobile number \+974 5555 1234 Copy/);
  assert.match(text(part(html, 'fawran-method-alias')), /^Fawran alias ALBAHAR Copy/);
});

test('an older server (no methods): the mobile number and the IBAN with the store\'s words, no steps; one way needs no "any one"', () => {
  const legacy = { alias_mobile: '+97455123456', iban: IBAN.value, account_name: 'Al Bahar', bank_name: null };
  const html = render(legacy);
  assert.match(text(part(html, 'fawran-method-mobile')), /^Fawran mobile number \+974 5512 3456 Copy/);
  assert.match(text(part(html, 'fawran-method-iban')), /^IBAN QA58 DOHB 0000 1234 5678 90AB CDEF G Copy/);
  assert.equal(count(html, 'fawran-steps'), 0);
  assert.match(text(html), /^Use any one of these/);
  const ar = render(legacy, 'ar');
  assert.match(text(part(ar, 'fawran-method-mobile')), /^رقم الجوال المسجّل في فوران/);
  const one = render({ ...legacy, iban: null });
  assert.doesNotMatch(text(one), /any one/);
  assert.equal(count(one, 'data-testid="fawran-method-'), 1);
  // A way the server sent without a label gets the store's words for it.
  const bare = render({ ...corporate(), methods: [{ type: 'er', value: '9988', copy: '9988', steps: [] }] });
  assert.match(text(part(bare, 'fawran-method-er')), /^ER number 9988 Copy/);
});
