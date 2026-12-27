// Where a sign-in code went (WhatsApp or a text message) and what the code screen offers (docs/api/API_CONTRACT.md,
// POST /auth/otp/request). Pure, so it is tested alone; AuthFlow.tsx only draws what these say.

export type OtpChannel = 'whatsapp' | 'sms';

/** `POST /auth/otp/request` → `data`. Older servers name no channel. */
export interface OtpSent { resend_in: number; expires_in: number; debug_code?: string; channel?: string; can_use_sms?: boolean }

/** WhatsApp, or SMS for anything else (an older server says nothing: SMS). */
export const otpChannel = (sent: Pick<OtpSent, 'channel'> | null | undefined): OtpChannel => sent?.channel === 'whatsapp' ? 'whatsapp' : 'sms';

/** The request body: the SMS choice only when the customer asked for it, otherwise the server picks. */
export const otpRequestBody = (phone: string, purpose: 'login' | 'password_reset', channel?: 'sms') =>
  channel ? { phone, purpose, channel } : { phone, purpose };

/** "Didn't get it? Send by SMS": after a code on WhatsApp, when SMS is set up, once the resend timer ends (WhatsApp gets a fair chance first). */
export const offerSms = (channel: OtpChannel, canUseSms: boolean, wait: number) => channel === 'whatsapp' && canUseSms && wait <= 0;

/** WhatsApp could not deliver the code and SMS is set up (`502 otp_send_failed` with `context.can_use_sms`): SMS can be asked for at once. */
export const smsAfterFailure = (code: string | undefined, body: unknown) =>
  code === 'otp_send_failed' && (body as { context?: { can_use_sms?: unknown } } | null)?.context?.can_use_sms === true;

/** The copy of the code screen, by where the code went. */
export const channelCopy = (channel: OtpChannel) => channel === 'whatsapp'
  ? { sent: 'auth.code_sent_whatsapp', badge: 'auth.via_whatsapp' }
  : { sent: 'auth.code_sent', badge: 'auth.via_sms' };
