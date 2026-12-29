import type { Money } from './types';

/**
 * Why a payment method is not offered, as a kind sentence. The server names the reason (`payment_methods[].reason`); this turns it into
 * the key of a sentence and the numbers that go in it. Every reason the quote can send is here (see QuoteService::paymentMethods), plus the
 * older `exceeds_cod_limit`; a reason from a newer server falls back to "Not available for this order." and never shows its code.
 */
export interface PayOption {
  code: 'sadad' | 'cod' | 'pay_at_pickup' | 'fawran' | 'on_account'
  available: boolean
  reason: string | null
  /** When the reason is a limit: the strictest lowest / highest basket total the method accepts (cash on delivery: Money; Fawran: Money or a bare amount). */
  limits?: { min?: Money | string | number | null; max?: Money | string | number | null } | null
}

/** Fawran (docs/api/FAWRAN.md) answers `outside_limits` when the basket is below `min_order` or above `max_order`. */
/** COD trust rules (docs/api/COD_TRUST.md): `cod_restricted` (cash on delivery paused after refused deliveries) and `cod_first_order_limit` (a first order above the set amount). */
export const PAY_REASONS = ['temporarily_unavailable', 'delivery_only', 'pickup_only', 'not_offered_in_area', 'not_offered_at_branch', 'outside_cod_limits', 'exceeds_cod_limit', 'outside_limits', 'cod_restricted', 'cod_first_order_limit'] as const;

export interface PayReasonText { key: string; vars: Record<string, string> }

/**
 * The sentence for an unavailable option. `total` is the basket total the limits were checked against (the grand total of the quote).
 * `fmt` formats a Money in the page's language.
 */
/** A limit as Money, whether the server sent the usual object or a bare amount ("50.00", 50). `formatted` is empty for a bare amount: `fmt` writes it. */
function asMoney(v: Money | string | number | null | undefined, currency: string): Money | null {
  if (v === null || v === undefined || v === '') return null;
  if (typeof v === 'object') return typeof v.amount === 'string' && !Number.isNaN(parseFloat(v.amount)) ? v : null;
  const n = typeof v === 'number' ? v : parseFloat(v);
  return Number.isFinite(n) ? { amount: n.toFixed(2), currency, formatted: '' } : null;
}

export function payReason(opt: Pick<PayOption, 'reason' | 'limits'> & { code?: string }, total: Money | null | undefined, fmt: (m: Money) => string): PayReasonText {
  const reason = opt.reason ?? 'unavailable';
  const fawran = opt.code === 'fawran';
  if (reason === 'outside_cod_limits' || reason === 'exceeds_cod_limit' || (fawran && reason === 'outside_limits')) {
    const prefix = fawran ? 'pay.reason.fawran' : 'pay.reason.cod';
    const amount = total ? parseFloat(total.amount) : NaN;
    const max = asMoney(opt.limits?.max, total?.currency ?? 'QAR');
    const min = asMoney(opt.limits?.min, total?.currency ?? 'QAR');
    if (total && max && amount > parseFloat(max.amount)) return { key: `${prefix}_max`, vars: { max: fmt(max), total: fmt(total) } };
    if (total && min && amount < parseFloat(min.amount)) return { key: `${prefix}_min`, vars: { min: fmt(min), total: fmt(total) } };
    return { key: fawran ? 'pay.reason.fawran_limits' : 'pay.reason.outside_cod_limits', vars: {} };
  }
  if (reason === 'cod_first_order_limit') {
    const max = asMoney(opt.limits?.max, total?.currency ?? 'QAR');
    return max ? { key: 'pay.reason.cod_first_order_max', vars: { max: fmt(max) } } : { key: 'pay.reason.cod_first_order_limit', vars: {} };
  }
  return { key: `pay.reason.${reason}`, vars: {} };
}

/** True when the customer has nothing to pay with: the quote is there and every method is switched off. */
export const nothingToPayWith = (methods: Pick<PayOption, 'available'>[] | undefined): boolean => !!methods && methods.length > 0 && methods.every((m) => !m.available);

/** A Fawran order's badge by `fawran.state` (docs/api/FAWRAN.md, "Words"). */
const FAWRAN_BADGE: Record<string, string> = {
  awaiting_transfer: 'payment.fawran_pending', awaiting_verification: 'payment.fawran_processing', rejected: 'payment.fawran_rejected', verified: 'payment.paid', expired: 'payment.expired',
};
/** Without the `fawran` block (the orders list): the same words from the payment status. */
const FAWRAN_BY_STATUS: Record<string, string> = { pending: 'payment.fawran_pending', processing: 'payment.fawran_processing', failed: 'payment.fawran_rejected' };

/** The key of an order's payment badge. A cash-on-delivery or pay-at-pickup order still to be paid says how it will be paid ("Pay on delivery"),
 * not "Awaiting payment", which reads like a missed online payment. A Fawran order says where its transfer stands ("Waiting for your transfer",
 * "Awaiting verification", "Transfer not confirmed"). Wording only: the status itself is the server's. */
export const paymentStatusKey = (o: { payment_status: string; payment_method?: string | null; fawran?: unknown }): string => {
  if (o.payment_status === 'pending' && o.payment_method === 'cod') return 'payment.cod_pending';
  if (o.payment_status === 'pending' && o.payment_method === 'pay_at_pickup') return 'payment.pickup_pending';
  // A company order on account is settled from the company's monthly statement: never "Awaiting payment" (nothing is late or missed).
  if (o.payment_status === 'pending' && o.payment_method === 'on_account') return 'payment.on_account_pending';
  // Paid, refunded, cancelled...: the same words as any order. Only the waiting and the refused transfer have Fawran's own.
  if (o.payment_method === 'fawran' && ['pending', 'processing', 'failed'].includes(o.payment_status)) {
    const state = o.fawran && typeof o.fawran === 'object' ? (o.fawran as { state?: unknown }).state : undefined;
    return (typeof state === 'string' && FAWRAN_BADGE[state]) || FAWRAN_BY_STATUS[o.payment_status];
  }
  return `payment.${o.payment_status}`;
};
