import type { Money } from './types';

/**
 * The Al Bahar wallet and the "invite friends" progress (docs/api/WALLET.md, docs/api/REFERRALS.md). Pure functions only, so they run in
 * plain node tests (tests/wallet.test.mjs). Every field is optional: an older server, or a wallet switched off in the dashboard, simply
 * leaves the wallet out and the store behaves as it always did.
 */

/** `GET /me/wallet`. `enabled: false` (and nothing else) while the wallet is switched off. */
export interface WalletSummary {
  enabled: boolean
  balance?: Money
  lifetime_credited?: Money
  /** Days a credit stays usable; null = never expires. */
  expiry_days?: number | null
  next_expiry_at?: string | null
  entries?: WalletEntry[]
}
export interface WalletEntry {
  id: number; direction: 'credit' | 'debit'; source: string; title?: string | null; amount: Money; balance_after: Money
  order_id?: string | null; order_number?: string | null; created_at: string; expires_at?: string | null
}

/** The quote's `wallet` block (only while the wallet is on). */
export interface QuoteWallet { enabled: boolean; balance: Money; use: boolean; applied: Money; covers_total: boolean; amount_due: Money }

const cents = (m?: Money | null): number => (m && typeof m.amount === 'string' ? Math.round(parseFloat(m.amount) * 100) || 0 : 0);

export interface WalletAtCheckout {
  /** Show the "Use my wallet balance" choice: the wallet is on and holds money. */
  offer: boolean
  /** The balance (always present when `offer`). */
  balance: Money | null
  /** What the wallet pays of this order (zero when not used). */
  applied: Money | null
  /** What is left for the chosen way to pay. */
  due: Money | null
  /** The wallet pays everything: nothing is left to pay at the door, by card or by transfer. */
  coversAll: boolean
}

/** What the checkout shows about the wallet for this quote. */
export function walletAtCheckout(q: { wallet?: QuoteWallet | null; totals?: { wallet_applied?: Money | null; amount_due?: Money | null; grand_total?: Money } } | null | undefined): WalletAtCheckout {
  const w = q?.wallet;
  if (!w || !w.enabled || cents(w.balance) <= 0) return { offer: false, balance: null, applied: null, due: null, coversAll: false };
  const applied = q?.totals?.wallet_applied ?? w.applied;
  return {
    offer: true,
    balance: w.balance,
    applied: cents(applied) > 0 ? applied : null,
    due: q?.totals?.amount_due ?? w.amount_due ?? q?.totals?.grand_total ?? null,
    coversAll: !!w.covers_total && cents(applied) > 0,
  };
}

/** The words of one wallet line: the store's own sentence for a known source, else what the server sent, else a plain "Wallet". */
export const WALLET_SOURCES = ['refund', 'order_payment', 'order_payment_reversal', 'referral_reward', 'goodwill', 'correction', 'expiry', 'fawran_overpayment'] as const;
export function walletEntryKey(source: string): string | null {
  return (WALLET_SOURCES as readonly string[]).includes(source) ? `wallet.source.${source}` : null;
}

/* ───────────────────────── invite friends ───────────────────────── */

/** `GET /me/referral` (the fields the invite page reads). */
export interface ReferralSummary {
  enabled: boolean; code?: string | null; share_url?: string; share_message?: string
  referrer_reward?: { type: string; text: string | null; amount?: Money | null } | null
  friend_reward?: { type: string; text: string | null; amount?: Money | null } | null
  min_order?: Money | null; validity_days?: number; max_rewards?: number | null
  referred_count?: number; pending_count?: number; ordered_count?: number; rewarded_count?: number
  earned_total?: Money | null; pending_total?: Money | null
  /** Days after delivery before a reward is paid (the return window). */
  return_window_days?: number
  /** Where a money reward goes: the wallet, reward points, a coupon. */
  reward_to?: 'wallet' | 'points' | 'coupon' | 'none' | string
  /** The customer's own welcome coupon, when they joined with a friend's code. */
  welcome_coupon?: string | null
  friends?: InvitedFriend[]
}
export interface InvitedFriend {
  name: string; status: 'pending' | 'ordered' | 'rewarded' | 'closed'; joined_at: string | null; rewarded_at?: string | null; reward_expected_at?: string | null
  reward?: { type: 'coupon'; code: string } | { type: 'balance'; amount: Money; to?: 'wallet' | 'points' } | null
}

/** The three counts of the progress strip: joined (all), placed their first order, rewarded. Falls back to counting the list. */
export function inviteProgress(r: ReferralSummary | null | undefined): { invited: number; ordered: number; rewarded: number } {
  const friends = r?.friends ?? [];
  const count = (s: InvitedFriend['status']) => friends.filter((f) => f.status === s).length;
  return {
    invited: r?.referred_count ?? friends.length,
    ordered: r?.ordered_count ?? count('ordered'),
    rewarded: r?.rewarded_count ?? count('rewarded'),
  };
}

/** Links that open the customer's own apps with the invitation ready to send. */
export function inviteShareLinks(message: string): { whatsapp: string; sms: string } {
  const text = encodeURIComponent(message);
  return { whatsapp: `https://wa.me/?text=${text}`, sms: `sms:?&body=${text}` };
}

/** The key of a friend's status line (the words are in the locales). */
export const friendStatusKey = (f: Pick<InvitedFriend, 'status'>): string => `invite.status.${['pending', 'ordered', 'rewarded'].includes(f.status) ? f.status : 'closed'}`;

/**
 * The key for a sentence with a number of days, so Arabic reads naturally: one day, two days, 3 to 10 days (أيام) and 11 or more (يوماً)
 * each have their own sentence. `base` is the key of the 3-to-10 sentence; the others add `_one`, `_two` or `_many`.
 */
export function daysKey(base: string, days: number): string {
  const n = Math.max(0, Math.floor(days));
  if (n === 1) return `${base}_one`;
  if (n === 2) return `${base}_two`;
  return n >= 3 && n <= 10 ? base : `${base}_many`;
}
