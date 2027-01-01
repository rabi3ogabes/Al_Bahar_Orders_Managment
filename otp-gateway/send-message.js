// Added by Al Bahar (not part of upstream OpenWA-OTP).
//
// Upstream only sends codes it makes up itself. Al Bahar already creates, hashes, expires and checks its own codes, so it
// needs a gateway that delivers a ready text: POST /api/v1/apps/<slug>/send-message  {"phone": "97455123456", "message": "..."}
import crypto from 'node:crypto';
import { addLog, recordAppStat } from './store.js';
import { PROVIDER, sendWhatsAppMessage } from './whatsapp.js';

const REPEAT_WINDOW_MS = 60_000;
const recent = new Map(); // sha256(app, phone, text) -> { at, promise }; the text itself (it holds a code) is never kept or logged

setInterval(() => {
  const old = Date.now() - REPEAT_WINDOW_MS;
  for (const [key, entry] of recent) if (entry.at < old) recent.delete(key);
}, 60_000).unref();

export async function sendMessageHandler(req, res) {
  const app = req.targetApp;
  const phone = typeof req.body?.phone === 'string' ? req.body.phone.replace(/\D/g, '') : '';
  const text = typeof req.body?.message === 'string' ? req.body.message.trim() : '';

  if (phone.length < 8 || phone.length > 15) {
    return res.status(400).json({ ok: false, success: false, error: 'phone must be a full number with its country code.' });
  }
  if (!text || text.length > 2000) {
    return res.status(400).json({ ok: false, success: false, error: 'message must be 1 to 2000 characters.' });
  }
  if (PROVIDER === 'meta') {
    return res.status(400).json({ ok: false, success: false, error: 'The Meta provider only sends approved templates.' });
  }

  // Al Bahar retries once when an answer is slow. The same text to the same number joins the first send instead of going out twice.
  const key = crypto.createHash('sha256').update(JSON.stringify([app.id, phone, text])).digest('hex');
  let entry = recent.get(key);
  if (!entry || Date.now() - entry.at > REPEAT_WINDOW_MS) {
    entry = { at: Date.now(), promise: deliver(app, phone, text) };
    recent.set(key, entry);
    entry.promise.catch(() => recent.delete(key)); // a failed send may be tried again
  }

  try {
    const result = await entry.promise;
    return res.json({ ok: true, success: true, id: result.id });
  } catch (err) {
    // 503, not 502: Cloudflare replaces the body of a 502, which would hide the reason from Al Bahar's admin.
    const status = err?.status && err.status !== 502 ? err.status : 503;
    return res.status(status).json({ ok: false, success: false, error: err?.message || 'Failed to send.' });
  }
}

async function deliver(app, phone, text) {
  const log = { appId: app.id, appName: app.name, phone };
  try {
    const result = await sendWhatsAppMessage({ to: phone, text });
    recordAppStat(app.id, 'sent');
    addLog({ ...log, senderLabel: result.senderLabel || '', event: 'message_sent', status: 'ok', detail: 'Text from the app' });
    return result;
  } catch (err) {
    recordAppStat(app.id, 'failed');
    addLog({ ...log, event: 'send_failed', status: 'err', detail: err?.message || 'Send error' });
    throw err;
  }
}
