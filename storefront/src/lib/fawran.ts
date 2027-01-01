import type { Money } from './types';

/**
 * Fawran bank transfer (فوران), docs/api/FAWRAN.md. The customer sends the order total from their bank app to the store's Fawran account (its
 * mobile number, alias or IBAN; for a corporate account its CR, ER or CL number or IBAN), tells us they did (`POST orders/{id}/fawran-transfer`), and a person at the branch confirms it with the bank. The order page shows
 * one panel driven by `order.fawran.state`. Pure helpers only (no React, no DOM, no runtime imports) so they are tested on their own
 * (tests/fawran.test.mjs).
 */

export const FAWRAN_STATES = ['awaiting_transfer', 'awaiting_verification', 'verified', 'rejected', 'expired'] as const;
export type FawranState = (typeof FAWRAN_STATES)[number];
export const REJECT_REASONS = ['not_received', 'wrong_amount', 'wrong_reference', 'unreadable_receipt', 'other'] as const;

/**
 * The ways the bank app reaches the store's account, in the server's order. An individual account: the mobile number, the alias or the IBAN
 * (one field in the bank app's "New Fawran beneficiary" screen); a corporate one: the CR, ER or CL number or the IBAN (four tabs).
 */
export const PAY_METHOD_TYPES = ['mobile', 'alias', 'iban', 'cr', 'er', 'cl'] as const;
export type FawranPayMethodType = (typeof PAY_METHOD_TYPES)[number];
export interface FawranPayMethod {
  /** One of `PAY_METHOD_TYPES`, or a newer one this store does not know (shown with the server's label). */
  type: string
  /** The server's words, already in the customer's language; null: use the store's own (`payMethodLabelKey`). */
  label: string | null
  /** What is shown (left to right); `copy` is what the copy button puts on the clipboard. */
  value: string; copy: string
  /** Where to type it in the bank app ("Fawran", "New beneficiary", "Corporate", "CR"), in the customer's language; empty when not known. */
  steps: string[]
}
export interface FawranPayTo {
  alias_mobile: string | null; iban: string | null; account_name: string; bank_name: string | null
  /** null from an older server. */
  account_type: 'individual' | 'corporate' | null
  /** Never empty while there is a mobile number or an IBAN: an older server's two fields become the list. */
  methods: FawranPayMethod[]
}
export interface FawranReport {
  submitted_at: string; status: 'submitted' | 'verified' | 'rejected' | string
  reject_reason?: string | null; reject_reason_label?: string | null; review_note?: string | null
  /** What the customer reported. An older server leaves these out: the page then shows what this browser sent (see `serverReported`). */
  reported_amount?: Money | string | null; sender_name?: string | null; sender_account_hint?: string | null; sender_bank?: string | null
  bank_reference?: string | null; sent_at?: string | null; has_receipt?: boolean | null
}
export interface FawranInfo {
  state: FawranState; amount: Money; reference: string; pay_to: FawranPayTo
  report_due_at: string | null; require_receipt: boolean; can_report: boolean
  last_report: FawranReport | null; can_switch_to: string[]
  /** The server's clock when it wrote this answer (ISO-8601), to correct the device clock for the countdown; null from an older server. */
  server_now: string | null
}

/** Arabic-Indic and Persian digits become 0-9 (the same conversion as `latinDigits` in format.ts, kept here so this file has no imports). */
const latin = (v: string) => v.replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x660)).replace(/[\u06f0-\u06f9]/g, (c) => String(c.charCodeAt(0) - 0x6f0));
const isObj = (v: unknown): v is Record<string, unknown> => !!v && typeof v === 'object' && !Array.isArray(v);
const str = (v: unknown): string | null => (typeof v === 'string' && v.trim() ? v : null);

interface OrderLike { payment_method?: string | null; payment_status?: string | null; status?: string | null; fawran?: unknown }

/**
 * Where a Fawran order stands, or null for any other order. The server's `fawran.state` is the word; an order without the block (the orders
 * list, an older server) or with a state this store does not know reads it from the payment status.
 */
export function fawranStateOf(o: OrderLike): FawranState | null {
  if (o.payment_method !== 'fawran') return null;
  const s = isObj(o.fawran) ? o.fawran.state : undefined;
  if ((FAWRAN_STATES as readonly unknown[]).includes(s)) return s as FawranState;
  if (o.status === 'cancelled' || o.payment_status === 'expired' || o.payment_status === 'cancelled') return 'expired';
  switch (o.payment_status) {
    case 'paid': case 'partially_refunded': case 'refunded': return 'verified';
    case 'processing': return 'awaiting_verification';
    case 'failed': return 'rejected';
    default: return 'awaiting_transfer';
  }
}

/** The `fawran` block of an order, checked field by field (a missing piece becomes a safe empty value), or null when it is not there. */
export function readFawran(o: OrderLike): FawranInfo | null {
  const state = fawranStateOf(o);
  const raw = o.fawran;
  if (!state || !isObj(raw)) return null;
  const amount = isObj(raw.amount) && typeof raw.amount.amount === 'string' ? (raw.amount as unknown as Money) : null;
  if (!amount) return null;
  const r = isObj(raw.last_report) ? (raw.last_report as unknown as FawranReport) : null;
  return {
    state, amount, reference: str(raw.reference) ?? '',
    pay_to: readPayTo(raw.pay_to),
    report_due_at: str(raw.report_due_at), require_receipt: raw.require_receipt !== false, can_report: raw.can_report === true,
    last_report: r && str(r.submitted_at) ? r : null,
    can_switch_to: Array.isArray(raw.can_switch_to) ? raw.can_switch_to.filter((x): x is string => typeof x === 'string') : [],
    server_now: str(raw.server_now) && !Number.isNaN(Date.parse(raw.server_now as string)) ? (raw.server_now as string) : null,
  };
}

const REPORTED_KEYS = ['reported_amount', 'sender_name', 'sender_account_hint', 'sender_bank', 'bank_reference', 'sent_at', 'has_receipt'] as const;
/**
 * Whether the server says what was reported (any of those fields present, even empty). Then its words are the truth and what this browser
 * remembers sending is not used: the last report may have come from another device.
 */
export const serverReported = (r: FawranReport | null | undefined): boolean => !!r && REPORTED_KEYS.some((k) => k in r);

/* ───────────── the server's clock ───────────── */

/**
 * How far the device clock is behind the server's (ms; negative when it is ahead): `server_now` minus the device time when that answer was
 * read. Added to `Date.now()` it gives the server's time, so the countdown ends when the server's deadline does even on a phone whose clock
 * is wrong. 0 (the device clock as it is) when the server sent no time or either moment cannot be read.
 */
export function clockOffset(serverNow: string | null | undefined, readAtMs: number): number {
  const server = serverNow ? Date.parse(serverNow) : NaN;
  if (Number.isNaN(server) || !Number.isFinite(readAtMs) || readAtMs <= 0) return 0;
  return server - readAtMs;
}

/**
 * The device moment an answer was read: the earliest known of when this page first saw it and when the data cache last stored it (a live
 * update stores the order again later, with the same `server_now`; a copy read in advance is first seen later). Each is at or after the real
 * moment, so the earlier is the closer. null when neither is known.
 */
export function readMoment(firstSeenMs: number | null | undefined, storedMs: number | null | undefined): number | null {
  const ok = [firstSeenMs, storedMs].filter((x): x is number => typeof x === 'number' && Number.isFinite(x) && x > 0);
  return ok.length ? Math.min(...ok) : null;
}

/* ───────────── what the customer copies ───────────── */

/** An IBAN as one block of letters and digits (what a bank app accepts when pasted). */
export const compactIban = (s: string): string => latin(s).replace(/[^0-9A-Za-z]/g, '').toUpperCase();
/** An IBAN in groups of four, the way it is printed on a bank card: "QA58 DOHB 0000 1234 5678 90AB CDEF G". */
export const groupIban = (s: string): string => compactIban(s).replace(/(.{4})(?=.)/g, '$1 ');
/** A Qatar IBAN: QA, 2 check digits, a 4-letter bank code and 21 letters or digits (29 in all). */
export const isQatarIban = (s: string): boolean => /^QA\d{2}[A-Z]{4}[A-Z0-9]{21}$/.test(compactIban(s));

/**
 * The store's Fawran mobile number: shown with the country code in two groups of four ("+974 5512 3456"), copied as the 8 local digits that a
 * Qatar bank app asks for. A number that is not a Qatar mobile is shown as the server sent it and copied as its digits.
 */
export function fawranMobile(s: string): { display: string; copy: string } {
  let d = latin(s).replace(/[^\d+]/g, '');
  if (d.startsWith('+')) d = d.slice(1); else if (d.startsWith('00')) d = d.slice(2);
  if (d.startsWith('974') && d.length === 11) d = d.slice(3);
  if (/^\d{8}$/.test(d)) return { display: `+974 ${d.slice(0, 4)} ${d.slice(4)}`, copy: d };
  return { display: s.trim(), copy: d };
}

/* ───────────── where to send it ───────────── */

/** The store's own label of a way, for a server that sends none (the mobile number and the IBAN keep the words the store always used). */
export const payMethodLabelKey = (type: FawranPayMethodType): string =>
  type === 'mobile' ? 'fawran.mobile' : type === 'iban' ? 'fawran.iban' : `fawran.method.${type}`;
const isMethodType = (v: string): v is FawranPayMethodType => (PAY_METHOD_TYPES as readonly string[]).includes(v);
/** A non-empty text, trimmed; a number is taken as its digits (a CR number sent as a number). */
const text = (v: unknown): string | null => (typeof v === 'number' && Number.isFinite(v) ? String(v) : str(v)?.trim() ?? null);

/** What the copy button copies when the server does not say: the 8 local digits of a mobile number, an IBAN as one block, anything else as shown. */
function copyOf(type: string, value: string): string {
  const c = type === 'mobile' ? fawranMobile(value).copy : type === 'iban' ? compactIban(value) : value;
  return c || value;
}

/** One entry of `methods`, or null when it cannot be shown (no value, or a newer kind of way with no words for it). */
function readMethod(m: unknown): FawranPayMethod | null {
  if (!isObj(m)) return null;
  const type = text(m.type)?.toLowerCase();
  const value = text(m.value);
  const label = text(m.label);
  if (!type || !value || (!label && !isMethodType(type))) return null;
  const steps = Array.isArray(m.steps) ? m.steps.map(text).filter((s): s is string => !!s) : [];
  return { type, label, value, copy: text(m.copy) ?? copyOf(type, value), steps };
}

/** An older server's two fields as the list: the mobile number, then the IBAN, shown and copied as the store always did, with no steps. */
export function legacyMethods(aliasMobile: string | null, iban: string | null): FawranPayMethod[] {
  const out: FawranPayMethod[] = [];
  if (aliasMobile) { const m = fawranMobile(aliasMobile); out.push({ type: 'mobile', label: null, value: m.display, copy: m.copy, steps: [] }); }
  if (iban) out.push({ type: 'iban', label: null, value: groupIban(iban), copy: compactIban(iban), steps: [] });
  return out;
}

/**
 * A `pay_to` (an order's `fawran` block, or the company account's "how to pay"), checked field by field. `methods` is the server's list in its
 * order; without one that can be shown (an older server) it is built from `alias_mobile` and `iban`.
 */
export function readPayTo(raw: unknown): FawranPayTo {
  const p = isObj(raw) ? raw : {};
  const alias_mobile = str(p.alias_mobile), iban = str(p.iban);
  const listed = Array.isArray(p.methods) ? p.methods.map(readMethod).filter((m): m is FawranPayMethod => !!m) : [];
  return {
    alias_mobile, iban, account_name: str(p.account_name) ?? '', bank_name: str(p.bank_name),
    account_type: p.account_type === 'individual' || p.account_type === 'corporate' ? p.account_type : null,
    methods: listed.length ? listed : legacyMethods(alias_mobile, iban),
  };
}

/**
 * The bank-app steps shown once under the list, when every way has the same ones (an individual account: one field takes them all). null: each
 * way shows its own under its row (a corporate account: one tab each), and a way without steps shows none.
 */
export function sharedSteps(methods: FawranPayMethod[]): string[] | null {
  const first = methods[0]?.steps ?? [];
  if (!first.length) return null;
  return methods.every((m) => m.steps.length === first.length && m.steps.every((s, i) => s === first[i])) ? first : null;
}

/* ───────────── the report form ───────────── */

/** What the field keeps while typing: digits only (Arabic digits become 0-9), never more than four. */
export const hintDigits = (v: string): string => latin(v).replace(/\D/g, '').slice(0, 4);
/** Exactly the last four digits of the sending mobile or IBAN, nothing else. */
export const isAccountHint = (v: string): boolean => /^\d{4}$/.test(latin(v).trim());

/**
 * An amount as typed ("39", "39.5", "1,250.00", Arabic digits, "39,50" with a comma as the decimal point) as "39.00", or null when it is not an
 * amount of money above zero with at most two decimals.
 */
export function parseAmount(text: string): string | null {
  let s = latin(text).trim().replace(/[\s\u00a0\u066c]/g, '').replace(/\u066b/g, '.');
  if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) s = s.replace(/,/g, '');
  else if (/^\d+,\d{1,2}$/.test(s)) s = s.replace(',', '.');
  if (!/^\d+(\.\d{1,2})?$/.test(s)) return null;
  const n = Number(s);
  return n > 0 && Number.isFinite(n) ? n.toFixed(2) : null;
}
const cents = (v: string) => Math.round(parseFloat(v) * 100);
/** The amount typed is not the order total (a soft warning: the customer may have sent a different amount, and says so). */
export const amountDiffers = (typed: string, expected: string): boolean => { const a = parseAmount(typed); return !!a && cents(a) !== cents(expected); };

export const RECEIPT_MIMES = ['image/jpeg', 'image/png', 'image/webp'] as const;
export const MAX_RECEIPT_BYTES = 8 * 1024 * 1024;
/** Why this receipt cannot be sent (the key of the sentence), or null. */
export function receiptProblem(file: { type: string; size: number } | null, required: boolean): string | null {
  if (!file) return required ? 'fawran.err.receipt_required' : null;
  if (!(RECEIPT_MIMES as readonly string[]).includes(file.type)) return 'fawran.err.receipt_type';
  if (file.size > MAX_RECEIPT_BYTES) return 'fawran.err.receipt_size';
  return null;
}

/** Qatar keeps one offset all year (+03:00): the time typed in the form is read as Qatar time, like every time the store shows. */
const QATAR_OFFSET_MS = 3 * 3_600_000;
/** "YYYY-MM-DDTHH:mm" in Qatar time, for the `max` of the time field (nothing later than now can be chosen). */
export const qatarLocalInput = (nowMs: number): string => new Date(nowMs + QATAR_OFFSET_MS).toISOString().slice(0, 16);
/** The time field's value as ISO-8601 in Qatar time, or null when it is empty or not a time. */
export function sentAtIso(local: string): string | null {
  const m = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(?::\d{2})?$/.exec(local.trim());
  if (!m) return null;
  const iso = `${m[1]}T${m[2]}:00+03:00`;
  return Number.isNaN(Date.parse(iso)) ? null : iso;
}

export interface ReportDraft {
  sender_name: string; sender_account_hint: string; sender_bank: string; bank_reference: string; reported_amount: string; sent_at: string
  receipt: { type: string; size: number } | null
}
export type ReportField = keyof ReportDraft;
export const REPORT_FIELDS: ReportField[] = ['sender_name', 'sender_account_hint', 'reported_amount', 'sender_bank', 'bank_reference', 'sent_at', 'receipt'];
export const MAX_SENDER_NAME = 120;
export const MAX_SENDER_BANK = 60;
export const MAX_BANK_REFERENCE = 64;

/** What is wrong with the form before it is sent, field by field (keys of sentences). Empty when it can go. Mirrors the server's rules. */
export function draftProblems(d: ReportDraft, opts: { requireReceipt: boolean; nowMs: number }): Partial<Record<ReportField, string>> {
  const p: Partial<Record<ReportField, string>> = {};
  const name = d.sender_name.trim();
  if (name.length < 2 || name.length > MAX_SENDER_NAME) p.sender_name = 'fawran.err.name';
  if (!isAccountHint(d.sender_account_hint)) p.sender_account_hint = 'fawran.err.hint4';
  if (!parseAmount(d.reported_amount)) p.reported_amount = 'fawran.err.amount';
  if (d.sender_bank.trim().length > MAX_SENDER_BANK) p.sender_bank = 'fawran.err.bank';
  const ref = d.bank_reference.trim();
  if (ref && !new RegExp(`^[A-Za-z0-9-]{1,${MAX_BANK_REFERENCE}}$`).test(latin(ref))) p.bank_reference = 'fawran.err.reference';
  if (d.sent_at.trim()) {
    const iso = sentAtIso(d.sent_at);
    if (!iso) p.sent_at = 'fawran.err.sent_at';
    // A minute of grace for a phone clock that runs a little fast.
    else if (Date.parse(iso) > opts.nowMs + 60_000) p.sent_at = 'fawran.err.sent_at_future';
  }
  const r = receiptProblem(d.receipt, opts.requireReceipt);
  if (r) p.receipt = r;
  return p;
}

/** The text parts of the multipart request, in order (the receipt file is added by the page). Optional fields that are empty are left out. */
export function reportParts(d: ReportDraft): [string, string][] {
  const out: [string, string][] = [['sender_name', d.sender_name.trim()], ['sender_account_hint', latin(d.sender_account_hint).trim()]];
  if (d.sender_bank.trim()) out.push(['sender_bank', d.sender_bank.trim()]);
  if (d.bank_reference.trim()) out.push(['bank_reference', latin(d.bank_reference).trim()]);
  out.push(['reported_amount', parseAmount(d.reported_amount) ?? d.reported_amount.trim()]);
  const at = sentAtIso(d.sent_at);
  if (at) out.push(['sent_at', at]);
  return out;
}

/** The server's validation messages put on the field they belong to (`receipt`, `receipt.0`...). Messages are already in the customer's language. */
export function serverFieldErrors(errors: Record<string, string[] | string> | null | undefined): Partial<Record<ReportField, string>> {
  const out: Partial<Record<ReportField, string>> = {};
  for (const [k, v] of Object.entries(errors ?? {})) {
    const field = REPORT_FIELDS.find((f) => k === f || k.startsWith(`${f}.`));
    const msg = Array.isArray(v) ? v[0] : v;
    if (field && typeof msg === 'string' && msg && !out[field]) out[field] = msg;
  }
  return out;
}

export interface ReportFailure { key: string; /** Read the order again: it moved on (under review, paid, cancelled). */ refresh: boolean; /** Close the form: sending again cannot help. */ close: boolean }
/** What to tell the customer when the report was not accepted, in plain words. */
export function reportFailure(status: number, code: string): ReportFailure {
  if (status === 0 || code === 'network_error') return { key: 'fawran.err.network', refresh: false, close: false };
  if (code === 'fawran_report_window_passed') return { key: 'fawran.err.window_passed', refresh: true, close: true };
  if (code === 'fawran_report_not_allowed' || status === 409) return { key: 'fawran.err.not_allowed', refresh: true, close: true };
  if (status === 413) return { key: 'fawran.err.receipt_size', refresh: false, close: false };
  if (status === 422) return { key: 'fawran.err.check_fields', refresh: false, close: false };
  if (status === 429) return { key: 'fawran.err.busy', refresh: false, close: false };
  if (status === 403 || status === 404) return { key: 'fawran.err.not_allowed', refresh: true, close: true };
  return { key: 'fawran.err.generic', refresh: false, close: false };
}

/* ───────────── the time left ───────────── */

export interface FawranClock {
  /** none: no deadline; over: it has passed; short: under an hour (minutes and seconds tick); long: an hour or more (the deadline is shown). */
  kind: 'none' | 'over' | 'short' | 'long'
  remainingMs: number
  /** "27:41" under an hour, "23:12:05" otherwise (seconds rounded up: 00:00 shows only once it is over). */
  text: string
  /** Five minutes or less to go. */
  urgent: boolean
  /** Whole minutes left (rounded up), for a sentence a screen reader hears. */
  minutes: number
  /** Share of the window still left (1 → 0) when the start of the window is known, else null. */
  progress: number | null
}
const pad2 = (n: number) => String(n).padStart(2, '0');
export function fawranClock(due: string | null | undefined, nowMs: number, startedAt?: string | null): FawranClock {
  const end = due ? Date.parse(due) : NaN;
  if (Number.isNaN(end)) return { kind: 'none', remainingMs: 0, text: '', urgent: false, minutes: 0, progress: null };
  const remainingMs = Math.max(0, end - nowMs);
  const secs = Math.ceil(remainingMs / 1000);
  const h = Math.floor(secs / 3600), m = Math.floor((secs % 3600) / 60), s = secs % 60;
  const start = startedAt ? Date.parse(startedAt) : NaN;
  const progress = !Number.isNaN(start) && end > start ? Math.min(1, Math.max(0, remainingMs / (end - start))) : null;
  return {
    kind: remainingMs <= 0 ? 'over' : secs >= 3600 ? 'long' : 'short', remainingMs,
    text: h > 0 ? `${h}:${pad2(m)}:${pad2(s)}` : `${pad2(m)}:${pad2(s)}`,
    urgent: remainingMs > 0 && remainingMs <= 5 * 60_000, minutes: Math.ceil(remainingMs / 60_000), progress,
  };
}

/* ───────────── the words of each state ───────────── */

export interface StateView { title: string; text: string; tone: 'brass' | 'warning' | 'success' | 'danger' | 'muted'; announce: string }
/** The heading, the sentence under it, the colour and what a screen reader hears when the panel changes to this state. */
export function stateView(state: FawranState): StateView {
  const k = `fawran.${{ awaiting_transfer: 'send', awaiting_verification: 'verify', verified: 'done', rejected: 'rejected', expired: 'expired' }[state]}`;
  const tone = ({ awaiting_transfer: 'brass', awaiting_verification: 'warning', verified: 'success', rejected: 'danger', expired: 'muted' } as const)[state];
  return { title: `${k}.title`, text: `${k}.text`, tone, announce: `${k}.title` };
}

/** What to do after this kind of rejection (a reason from a newer server reads as "other"). */
export const rejectHintKey = (reason: string | null | undefined): string => `fawran.rejected.hint.${reason && (REJECT_REASONS as readonly string[]).includes(reason) ? reason : 'other'}`;

/**
 * The way to pay instead that a Fawran order offers right now (`fawran.can_switch_to`, the same switch as after a failed card payment), or null.
 * Never while a transfer waits for its check (the customer may have paid), nor once the order stopped waiting for its payment or its time ran out.
 * With both offered, the one that fits how the order is received.
 */
export function fawranSwitchMethod(o: OrderLike & { payment_due_at?: string | null; fulfillment_type?: string | null }, nowMs: number): 'cod' | 'pay_at_pickup' | null {
  const info = readFawran(o);
  if (!info || o.status !== 'pending_payment' || (info.state !== 'awaiting_transfer' && info.state !== 'rejected')) return null;
  const due = info.report_due_at ?? o.payment_due_at ?? null;
  if (due && Date.parse(due) <= nowMs) return null;
  const ok = info.can_switch_to.filter((m): m is 'cod' | 'pay_at_pickup' => m === 'cod' || m === 'pay_at_pickup');
  const fits = o.fulfillment_type === 'pickup' ? 'pay_at_pickup' : 'cod';
  return ok.includes(fits) ? fits : ok[0] ?? null;
}

/** Banks in Qatar, offered as suggestions in the "bank" field (anything else can still be typed). Proper names, not translations of words. */
export const QATAR_BANKS: { en: string; ar: string }[] = [
  { en: 'QNB', ar: 'بنك قطر الوطني (QNB)' },
  { en: 'Qatar Islamic Bank (QIB)', ar: 'مصرف قطر الإسلامي' },
  { en: 'Commercial Bank', ar: 'البنك التجاري' },
  { en: 'Doha Bank', ar: 'بنك الدوحة' },
  { en: 'Masraf Al Rayan', ar: 'مصرف الريان' },
  { en: 'QIIB', ar: 'بنك قطر الدولي الإسلامي' },
  { en: 'Dukhan Bank', ar: 'بنك دخان' },
  { en: 'Ahli Bank', ar: 'البنك الأهلي' },
  { en: 'Lesha Bank', ar: 'بنك لشا' },
  { en: 'HSBC', ar: 'HSBC' },
  { en: 'Standard Chartered', ar: 'ستاندرد تشارترد' },
];
