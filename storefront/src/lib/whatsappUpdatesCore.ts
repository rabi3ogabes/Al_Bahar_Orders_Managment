// "Order updates on WhatsApp" (docs/api/WHATSAPP_UPDATES.md). Pure (no imports) so it runs in plain node tests (tests/whatsapp-updates.test.mjs).

export type WhatsAppSource = 'store_account' | 'store_checkout' | 'app_account' | 'app_checkout';

/** GET/PUT /me/whatsapp-updates. */
export interface WhatsAppUpdatesStatus { available: boolean; opted_in: boolean; opted_in_at: string | null; source: WhatsAppSource | null; phone: string | null; needs_phone: boolean }

/** The account switch shows while the store offers the updates, or while the customer is still opted in (so they can always say no). */
export const showAccountSwitch = (s: WhatsAppUpdatesStatus | null | undefined): boolean => !!s && (s.available || s.opted_in);

/** The one-tap offer at checkout: only while offered, to a signed-in customer who has not said yes yet and has a mobile number. */
export const showCheckoutOffer = (enabled: boolean, s: WhatsAppUpdatesStatus | null | undefined): boolean => enabled && !!s && s.available && !s.opted_in && !s.needs_phone;

/** The request body: the answer and where it was given. */
export const consentBody = (on: boolean, source: WhatsAppSource) => ({ opted_in: on, source });

/** The error codes the server answers with, mapped to a message key. */
export function consentErrorKey(code: string | undefined): string {
  switch (code) {
    case 'whatsapp_updates_unavailable': return 'wa_updates.err_unavailable';
    case 'whatsapp_updates_no_phone': return 'wa_updates.err_no_phone';
    default: return 'wa_updates.err_generic';
  }
}
