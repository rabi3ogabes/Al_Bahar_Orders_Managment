import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { channelCopy, offerSms, otpChannel, otpRequestBody, smsAfterFailure } from '../src/lib/otpChannel.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// Sign-in codes on WhatsApp with SMS as the backup (docs/api/API_CONTRACT.md, POST /auth/otp/request): what the code window says and offers.

const read = (path) => readFileSync(fileURLToPath(new URL(`../${path}`, import.meta.url)), 'utf8');

test('the code went on WhatsApp only when the server says so; an older server means SMS', () => {
  assert.equal(otpChannel({ channel: 'whatsapp' }), 'whatsapp');
  assert.equal(otpChannel({ channel: 'sms' }), 'sms');
  assert.equal(otpChannel({}), 'sms');
  assert.equal(otpChannel(null), 'sms');
  assert.equal(otpChannel({ channel: 'telegram' }), 'sms');
});

test('the request asks for SMS only when the customer chose it', () => {
  assert.deepEqual(otpRequestBody('+97455123456', 'login'), { phone: '+97455123456', purpose: 'login' });
  assert.deepEqual(otpRequestBody('+97455123456', 'password_reset', 'sms'), { phone: '+97455123456', purpose: 'password_reset', channel: 'sms' });
});

test('"Send by SMS" waits for the timer after a WhatsApp code, and only when SMS is set up', () => {
  assert.equal(offerSms('whatsapp', true, 30), false, 'WhatsApp gets a fair chance first');
  assert.equal(offerSms('whatsapp', true, 0), true);
  assert.equal(offerSms('whatsapp', false, 0), false, 'no SMS to fall back on');
  assert.equal(offerSms('sms', true, 0), false, 'already by SMS');
});

test('a failed send offers SMS at once only when the server says SMS is ready', () => {
  assert.equal(smsAfterFailure('otp_send_failed', { context: { can_use_sms: true } }), true);
  assert.equal(smsAfterFailure('otp_send_failed', { context: {} }), false);
  assert.equal(smsAfterFailure('otp_send_failed', null), false);
  assert.equal(smsAfterFailure('otp_send_failed', { context: { can_use_sms: 'yes' } }), false);
  assert.equal(smsAfterFailure('sms_failed', { context: { can_use_sms: true } }), false);
});

test('every word the code window uses exists in both languages, with the phone where it belongs', () => {
  const keys = ['auth.code_sent_whatsapp', 'auth.via_whatsapp', 'auth.via_sms', 'auth.send_by_sms', 'auth.send_by_sms_instead', 'auth.code_sent_sms', 'auth.send_failed',
    ...Object.values(channelCopy('whatsapp')), ...Object.values(channelCopy('sms'))];
  for (const d of [en, ar]) for (const k of keys) assert.ok(d[k]?.trim(), k);
  for (const d of [en, ar]) assert.match(d['auth.code_sent_whatsapp'], /\{phone\}/);
  assert.match(en['auth.via_whatsapp'], /WhatsApp/);
  assert.match(ar['auth.via_whatsapp'], /واتساب/);
});

test('while the owner paused code messages, both code steps name the default code instead of saying one was sent', () => {
  for (const d of [en, ar]) assert.match(d['auth.default_code'], /\{code\}/);
  const src = read('src/components/AuthFlow.tsx');
  assert.equal((src.match(/\{defaultCode \? <Alert tone="info">\{t\('auth\.default_code', \{ code: defaultCode \}\)\}<\/Alert> : <>/g) ?? []).length, 2);
  assert.match(src, /setDefaultCode\(r\.debug_code \?\? ''\)/, 'a later real code clears it');
});

test('the sign-in wording no longer promises a text message before the code is sent', () => {
  for (const k of ['auth.phone_hint', 'auth.use_code', 'auth.reset_hint']) assert.doesNotMatch(en[k], /\btext\b|SMS/i, k);
  for (const k of ['auth.phone_hint', 'auth.use_code', 'auth.reset_hint']) assert.doesNotMatch(ar[k], /نصية|الرسالة/, k);
});

test('the window shows where the code went and offers SMS on both code steps and after a failure', () => {
  const src = read('src/components/AuthFlow.tsx');
  assert.equal((src.match(/<ChannelNote channel=\{channel\} \/>/g) ?? []).length, 2, 'the sign-in code and the reset code');
  assert.equal((src.match(/offerSms\(channel, canUseSms, wait\)/g) ?? []).length, 2);
  assert.match(src, /sendCode\('login', 'sms'\)/);
  assert.match(src, /sendCode\('password_reset', 'sms'\)/);
  assert.match(src, /t\('auth\.send_by_sms_instead'\)/);
  assert.match(src, /err\.code === 'otp_send_failed' \? t\('auth\.send_failed'\)/);
  assert.match(src, /text-\[#25D366\]/, 'the WhatsApp mark is WhatsApp green');
  assert.match(src, /aria-hidden="true"/);
  assert.match(read('src/lib/auth.tsx'), /otpRequestBody\(phone, purpose, channel\)/);
});
