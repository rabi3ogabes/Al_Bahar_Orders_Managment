import type { Money, Price } from './types';
import type { FawranPayMethod } from './fawran';

/**
 * Company accounts (docs/api/COMPANY_ACCOUNTS.md): a business applies, staff approve it, colleagues join by phone, the company gets its own prices,
 * orders can be placed for the company (with a PO number) and, when the owner allows it, paid on account and settled from a monthly statement.
 * Pure helpers only (no React, no DOM, no runtime imports) so they are tested on their own (tests/company.test.mjs).
 */

export const APPLICATION_STATES = ['submitted', 'changes_requested', 'approved', 'declined'] as const;
export type ApplicationState = (typeof APPLICATION_STATES)[number];
export const SPEND_BANDS = ['under_5k', '5k_20k', '20k_50k', 'over_50k'] as const;
export const MEMBER_ROLES = ['buyer', 'admin'] as const;
export type MemberRole = (typeof MEMBER_ROLES)[number];
/** Why paying on account is not offered for this order (`payment_methods[].reason` of `on_account`). */
export const ON_ACCOUNT_REASONS = ['credit_limit_reached', 'account_overdue', 'not_enabled_for_company'] as const;
/** The PO number is a label printed on the invoice: one line, at most 40 characters (the server trims it the same way). */
export const PO_MAX = 40;
/** The CR document: a photo or a PDF, at most 5 MB (the server re-encodes photos and refuses anything else). */
export const DOC_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'] as const;
export const MAX_DOC_BYTES = 5 * 1024 * 1024;

export interface CompanyApplication {
  id: string; status: ApplicationState | string; status_label: string; name_en: string; name_ar: string | null; cr_number: string
  contact_name: string; contact_phone: string; contact_email: string; address_id: string | null; address: Record<string, unknown> | null
  monthly_spend: string; has_document: boolean; reason: string | null; can_edit: boolean; submitted_at: string | null; reviewed_at: string | null
}
export interface CompanyInfo {
  id: string; name: string; name_en: string; name_ar: string | null; cr_number: string; status: 'active' | 'suspended' | string
  contact_name: string | null; contact_phone: string | null; contact_email: string | null; address: Record<string, unknown> | null; discount_percent: string
  role: MemberRole | null; is_owner: boolean; can_manage_members: boolean; can_view_account: boolean
  on_account: { enabled: boolean; terms_days: number }
}
export interface CompanyInvitation { id: string; phone: string | null; role: MemberRole; status: string; company: { id: string; name: string } | null; expires_at: string | null; created_at: string | null }
export interface CompanyHome { enabled: boolean; application: CompanyApplication | null; company: CompanyInfo | null; invitations: CompanyInvitation[]; spend_bands: string[] }
export interface CompanyMember { id: string; user_id: string; name: string | null; phone: string | null; role: MemberRole; is_owner: boolean; is_me: boolean; joined_at: string | null }
export interface CompanyMembers { members: CompanyMember[]; invitations: CompanyInvitation[]; max_members: number }
/**
 * `how_to_pay.fawran` as the server sends it (the same shape as an order's Fawran `pay_to`). The page reads it with `readPayTo` (lib/fawran.ts),
 * which checks every field and builds `methods` from `alias_mobile` and `iban` for an older server that sends none.
 */
export interface PayTo {
  alias_mobile: string | null; iban: string | null; account_name: string | null; bank_name: string | null
  account_type?: 'individual' | 'corporate' | null; methods?: FawranPayMethod[] | null
}
export interface CompanyAccount {
  balance: Money; credit: Money; overdue: Money; credit_limit: Money; available: Money; terms_days: number; on_account_enabled: boolean; oldest_due: string | null
  open_orders: { order_id: string; number: string; due_date: string; left: Money; overdue: boolean }[]
  how_to_pay: { fawran: PayTo | null; reference: string; note: string }
}
export interface StatementLine {
  date: string; type: string; label: string; direction: 'debit' | 'credit'; amount: Money; balance: Money; reference: string | null; order_id: string | null
  method: string | null; method_label: string | null; due_date: string | null; note: string | null
}
export interface Statement { month: string; from: string; to: string; opening_balance: Money; closing_balance: Money; total_debits: Money; total_credits: Money; lines: StatementLine[] }
export interface CompanyPrice { variant_id: string; product_id: string; regular: Money; company: Money; percent_off: number }

/** What the company page shows. `off`: the feature is switched off (or not reachable); the page and the menu entry are hidden. */
export type CompanyView = 'off' | 'apply' | 'review' | 'changes' | 'declined' | 'member' | 'suspended';

export function companyView(home: CompanyHome | null | undefined): CompanyView {
  if (!home || home.enabled === false) return 'off';
  if (home.company) return home.company.status === 'active' ? 'member' : 'suspended';
  switch (home.application?.status) {
    case 'submitted': return 'review';
    case 'changes_requested': return 'changes';
    case 'declined': return 'declined';
    default: return 'apply'; // none yet, or approved but no longer a member (removed, or left): they may apply again
  }
}

/** The badge colour of an application's status. */
export const applicationTone = (status: string): 'brass' | 'success' | 'warning' | 'danger' | 'sand' =>
  status === 'approved' ? 'success' : status === 'submitted' ? 'brass' : status === 'changes_requested' ? 'warning' : status === 'declined' ? 'danger' : 'sand';

/** Only an active company's members order for it. */
export const canOrderForCompany = (home: CompanyHome | null | undefined): boolean => companyView(home) === 'member';

// Arabic-Indic and Persian digits become 0-9 (the same conversion as `latinDigits` in format.ts, kept here so this file has no imports).
const latin = (v: string) => v.replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x660)).replace(/[\u06f0-\u06f9]/g, (c) => String(c.charCodeAt(0) - 0x6f0));

/** `+974XXXXXXXX`, or null when the text is not a Qatar mobile number (8 digits starting 3, 5, 6 or 7): the rule the server applies. */
export function qatarMobile(input: string): string | null {
  let d = latin(input).replace(/[^\d+]/g, '');
  if (d.startsWith('+')) d = d.slice(1); else if (d.startsWith('00')) d = d.slice(2);
  if (d.startsWith('974') && d.length === 11) d = d.slice(3);
  return /^[3567]\d{7}$/.test(d) ? `+974${d}` : null;
}

export interface ApplyDraft { name_en: string; name_ar: string; cr_number: string; contact_name: string; contact_phone: string; contact_email: string; address_id: string; monthly_spend: string }
export const emptyDraft = (): ApplyDraft => ({ name_en: '', name_ar: '', cr_number: '', contact_name: '', contact_phone: '', contact_email: '', address_id: '', monthly_spend: '' });

/** An application sent back for changes starts from what was sent. */
export function draftFrom(a: CompanyApplication | null | undefined, fallback: Partial<ApplyDraft> = {}): ApplyDraft {
  const d = { ...emptyDraft(), ...fallback };
  if (!a) return d;
  const national = qatarMobile(a.contact_phone ?? '');
  return { name_en: a.name_en ?? '', name_ar: a.name_ar ?? '', cr_number: a.cr_number ?? '', contact_name: a.contact_name ?? '', contact_phone: national ? national.slice(4) : (a.contact_phone ?? ''),
    contact_email: a.contact_email ?? '', address_id: a.address_id ?? d.address_id, monthly_spend: a.monthly_spend ?? '' };
}

const CR = /^[A-Za-z0-9\-/]{3,32}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

/** Problems in the form, field → the key of a sentence; empty when it can be sent. The server checks everything again. */
export function applyProblems(d: ApplyDraft): Record<string, string> {
  const p: Record<string, string> = {};
  if (d.name_en.trim().length < 2) p.name_en = 'company.err.name';
  if (!CR.test(latin(d.cr_number.trim()))) p.cr_number = 'company.err.cr';
  if (d.contact_name.trim().length < 2) p.contact_name = 'company.err.contact';
  if (!qatarMobile(d.contact_phone)) p.contact_phone = 'company.err.phone';
  if (!EMAIL.test(d.contact_email.trim())) p.contact_email = 'company.err.email';
  if (!d.address_id) p.address_id = 'company.err.address';
  if (!(SPEND_BANDS as readonly string[]).includes(d.monthly_spend)) p.monthly_spend = 'company.err.spend';
  return p;
}

/** What `POST me/company/application` receives (as form fields: a document may go with it). */
export function applyFields(d: ApplyDraft): Record<string, string> {
  const f: Record<string, string> = {
    name_en: d.name_en.trim(), cr_number: latin(d.cr_number.trim()).toUpperCase(), contact_name: d.contact_name.trim(),
    contact_phone: qatarMobile(d.contact_phone) ?? d.contact_phone.trim(), contact_email: d.contact_email.trim(), address_id: d.address_id, monthly_spend: d.monthly_spend,
  };
  if (d.name_ar.trim()) f.name_ar = d.name_ar.trim();
  return f;
}

/** Why a chosen CR document cannot be sent, or null when it can. */
export function docProblem(file: { type: string; size: number } | null | undefined): string | null {
  if (!file) return null;
  if (!(DOC_TYPES as readonly string[]).includes(file.type)) return 'company.err.doc_type';
  if (file.size > MAX_DOC_BYTES) return 'company.err.doc_size';
  return null;
}

/** One line, single spaces, at most 40 characters. */
export const cleanPo = (s: string): string => s.replace(/\s+/g, ' ').trim().slice(0, PO_MAX);

/** The quote and order fields of the checkout's "For my company" choice; nothing at all for a personal order (its quote stays as it always was). */
export function companyCheckoutFields(forCompany: boolean, po: string): { for_company?: true; po_number?: string } {
  if (!forCompany) return {};
  const n = cleanPo(po);
  return n ? { for_company: true, po_number: n } : { for_company: true };
}

/** A line priced at the company price (the normal price is shown struck through next to it). */
export const isCompanyPrice = (p: Pick<Price, 'source' | 'regular' | 'final'> | null | undefined): boolean =>
  !!p && p.source === 'company' && Math.round(parseFloat(p.final.amount) * 100) < Math.round(parseFloat(p.regular.amount) * 100);

/** The normal-price total of a company line (regular × quantity), in the line's currency, for the struck-through figure. */
export function regularLineTotal(line: { unit_price: Pick<Price, 'regular'>; quantity: number }, fmt: (amount: number, currency: string) => string): string {
  const cents = Math.round(parseFloat(line.unit_price.regular.amount) * 100) * line.quantity;
  return fmt(cents / 100, line.unit_price.regular.currency);
}

/** Company prices by variant, from `POST me/company/prices`. */
export const companyPriceMap = (prices: CompanyPrice[] | null | undefined): Record<string, CompanyPrice> =>
  Object.fromEntries((prices ?? []).filter((p) => p && p.variant_id).map((p) => [p.variant_id, p]));

/** "2026-12": the month in Qatar (UTC+3 all year), whatever the browser's zone. */
export const qatarMonth = (nowMs: number): string => new Date(nowMs + 3 * 3600_000).toISOString().slice(0, 7);

/** The months a statement can be read for, newest first: this month and the `count - 1` before it. */
export function statementMonths(current: string, count = 12): string[] {
  const [y, m] = current.split('-').map((x) => parseInt(x, 10));
  if (!y || !m) return [];
  const out: string[] = [];
  for (let i = 0; i < count; i++) {
    const total = y * 12 + (m - 1) - i;
    out.push(`${Math.floor(total / 12)}-${String((total % 12) + 1).padStart(2, '0')}`);
  }
  return out;
}

/** A member the person can remove: only a company admin removes, never the owner, and never themselves (they "leave" instead). */
export const canRemoveMember = (m: Pick<CompanyMember, 'is_owner' | 'is_me'>, me: Pick<CompanyInfo, 'can_manage_members'> | null | undefined): boolean =>
  !!me?.can_manage_members && !m.is_owner && !m.is_me;

/** Room for one more invitation: members and invitations still waiting count against the limit. */
export const canInviteMore = (list: Pick<CompanyMembers, 'members' | 'invitations' | 'max_members'> | null | undefined): boolean =>
  !!list && list.members.length + list.invitations.length < list.max_members;

/**
 * What to say when a company request fails: the server's own sentence (already in the page's language) for a refusal the person can act on,
 * otherwise a plain key. Never a code, never a technical message.
 */
export function companyErrorText(e: { status?: unknown; code?: unknown; message?: unknown } | null | undefined): { key: string } | { text: string } {
  const code = typeof e?.code === 'string' ? e.code : '';
  const status = typeof e?.status === 'number' ? e.status : -1;
  if (code === 'feature_disabled') return { key: 'company.err.off' };
  if (status === 429) return { key: 'company.err.busy' };
  if (status >= 400 && status < 500 && status !== 401 && typeof e?.message === 'string' && e.message.trim()) return { text: e.message };
  if ((status === 0 || code === 'session_refresh_unavailable') && typeof e?.message === 'string' && e.message.trim()) return { text: e.message };
  return { key: 'error.generic' };
}
