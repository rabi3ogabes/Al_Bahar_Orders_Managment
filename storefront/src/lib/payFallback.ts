/**
 * After a card (SADAD) payment did not go through, the order page offers two more ways out under "Pay now":
 *  - pay on delivery / at the showroom instead (`POST orders/{id}/payment-method`), when the server says the order may (`offline_switch.method`);
 *  - share a payment link, to pay from another device or let someone else pay (`POST orders/{id}/payment-link`), when `can_share_payment_link`.
 * Both are only for an order still waiting for its card payment. Pure helpers here (no React, no DOM) so they are tested on their own.
 */

export type OfflineMethod = 'cod' | 'pay_at_pickup';
export type SwitchOutcome = 'switched' | 'already_switched' | 'paid';
/** `method` null: not offered, `reason` says why (never shown proactively; the button is simply not there). */
export interface OfflineSwitch { method: OfflineMethod | null; reason: string | null }
export interface PayLink { url: string; expires_at: string }

interface Awaiting {
  status: string
  payment_due_at?: string | null
  offline_switch?: OfflineSwitch | null
  can_share_payment_link?: boolean
}

/** Still waiting for its card payment, and the payment window (when there is one) has not closed on this device's clock. */
const stillDue = (o: Awaiting, now: number) => o.status === 'pending_payment' && (!o.payment_due_at || Date.parse(o.payment_due_at) > now);

/** The way to pay instead that this order offers right now, or null (no button). */
export function offlineMethod(o: Awaiting, now: number): OfflineMethod | null {
  if (!stillDue(o, now)) return null;
  const m = o.offline_switch?.method;
  return m === 'cod' || m === 'pay_at_pickup' ? m : null;
}

/** Whether "Share a payment link" is offered. */
export const canSharePayLink = (o: Awaiting, now: number): boolean => stillDue(o, now) && o.can_share_payment_link === true;

/** What the order was waiting for before the switch: a card payment (SADAD), or a Fawran bank transfer (docs/api/FAWRAN.md). */
export type SwitchFrom = 'card' | 'fawran';

/**
 * The sentences of the switch for one method: the button, the question, its consequence ({amount}), the confirm verb and the success toast.
 * Leaving Fawran, the consequence says not to send a transfer (instead of "any unfinished card payment will be cancelled").
 */
export function switchCopy(m: OfflineMethod, from: SwitchFrom = 'card') {
  const k = `order.pay_instead.${m}`;
  return { action: k, title: `${k}.title`, body: from === 'fawran' ? `${k}.body_fawran` : `${k}.body`, confirm: `${k}.confirm`, done: `${k}.done` };
}

/** The toast after the server answered: `paid` means the order had been paid after all (SADAD took the card, or the transfer was confirmed), so nothing was switched. */
export const switchToastKey = (outcome: SwitchOutcome, m: OfflineMethod, from: SwitchFrom = 'card'): string =>
  (outcome === 'paid' ? (from === 'fawran' ? 'order.pay_instead.paid_fawran' : 'order.pay_instead.paid') : switchCopy(m, from).done);

/**
 * One Idempotency-Key per intent: the same intent sent again (a double tap, a retry after a lost answer) keeps its key, a new intent gets a
 * new one, and once the server has answered the intent is done.
 */
export function intentKeys(make: () => string) {
  let cur = { intent: '', key: '' };
  return {
    for(intent: string): string { if (cur.intent !== intent || !cur.key) cur = { intent, key: make() }; return cur.key; },
    done(): void { cur = { intent: '', key: '' }; },
  };
}

/** Keeps a left-to-right piece (an amount, a time) whole inside a sentence in either direction (Unicode first-strong isolate). */
export const isolate = (s: string): string => `\u2068${s}\u2069`;

const qatarDay = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Qatar', year: 'numeric', month: '2-digit', day: '2-digit' });
export const sameQatarDay = (a: number, b: number): boolean => qatarDay.format(a) === qatarDay.format(b);

/** How to write the link's deadline, in Qatar time: the time alone when it is today, else the date and the time. */
export function deadlineFormat(iso: string, now: number): Intl.DateTimeFormatOptions {
  return sameQatarDay(Date.parse(iso), now) ? { timeStyle: 'short', timeZone: 'Asia/Qatar' } : { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Qatar' };
}

/** A link fetched earlier can be handed out again (without asking the server) while it has at least a minute left. */
export const linkFresh = (link: PayLink | null, now: number, marginMs = 60_000): link is PayLink => !!link && Date.parse(link.expires_at) - marginMs > now;

export interface ShareDeps {
  share?: (data: { title: string; url: string }) => Promise<void>
  canShare?: (data: { title: string; url: string }) => boolean
  writeText?: (text: string) => Promise<void>
  /** A last try for browsers without the clipboard API (a hidden field and the copy command). */
  legacyCopy?: (text: string) => boolean
}
export type ShareResult = 'shared' | 'cancelled' | 'copied' | 'failed';

/**
 * Hands the link over: the phone's share sheet when there is one, else the clipboard. Closing the share sheet is not a failure. A share the
 * browser refuses (no recent tap after waiting for the server) falls back to copying. Never logs the link.
 */
export async function deliverLink(url: string, title: string, d: ShareDeps): Promise<ShareResult> {
  const data = { title, url };
  if (d.share && (!d.canShare || d.canShare(data))) {
    try { await d.share(data); return 'shared'; } catch (e) {
      if ((e as { name?: string } | null)?.name === 'AbortError') return 'cancelled';
    }
  }
  if (d.writeText) {
    try { await d.writeText(url); return 'copied'; } catch { /* try the next way */ }
  }
  try { if (d.legacyCopy?.(url)) return 'copied'; } catch { /* nothing left */ }
  return 'failed';
}
