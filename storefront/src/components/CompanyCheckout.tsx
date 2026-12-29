import { useEffect, useState } from 'react';
import { Building2, FileText } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { cx, money } from '../lib/format';
import { cleanPo, companyCheckoutFields, companyView, isCompanyPrice, PO_MAX, type CompanyInfo } from '../lib/company';
import { useCompanyHome, useCompanyPrices } from '../lib/useCompany';
import type { Quote } from '../lib/types';
import { Input, Segmented } from './ui';

/**
 * The checkout's "Personal or for my company" choice (docs/api/COMPANY_ACCOUNTS.md). Shown only to an active company's members. A company order
 * is priced at the company's prices, carries the company and the PO number to the invoice, and may be paid on account when the owner allows it.
 * The PO number reaches the quote a moment after typing stops (or when the field is left), and the order cannot be placed while it is on its way.
 */
export interface CompanyCheckoutState { member: boolean; company: CompanyInfo | null; forCompany: boolean; setForCompany: (v: boolean) => void; po: string; setPo: (v: string) => void; commitPo: () => void; pending: boolean; fields: ReturnType<typeof companyCheckoutFields> }

export function useCompanyCheckout(): CompanyCheckoutState {
  const home = useCompanyHome();
  const member = companyView(home.data) === 'member';
  const [chosen, setChosen] = useState(false);
  const [po, setPo] = useState('');
  const [applied, setApplied] = useState('');
  const forCompany = member && chosen;
  useEffect(() => {
    const id = window.setTimeout(() => setApplied(cleanPo(po)), 700);
    return () => window.clearTimeout(id);
  }, [po]);
  return {
    member, company: member ? home.data?.company ?? null : null, forCompany, setForCompany: setChosen, po, setPo,
    commitPo: () => setApplied(cleanPo(po)), pending: forCompany && cleanPo(po) !== applied, fields: companyCheckoutFields(forCompany, applied),
  };
}

export function CompanyChoice({ c, quote }: { c: CompanyCheckoutState; quote?: Quote | null }) {
  const { t } = useI18n();
  if (!c.member || !c.company) return null;
  const savings = c.forCompany && quote?.company?.savings && parseFloat(quote.company.savings.amount) > 0 ? quote.company.savings : null;
  return (
    <section className="rounded-[28px] border border-line bg-paper p-5 sm:p-7" data-testid="company-choice">
      <h2 className="mb-4 flex items-center gap-3 text-[24px]"><Building2 size={20} className="text-brass" aria-hidden />{t('company.checkout.title')}</h2>
      <Segmented label={t('company.checkout.title')} value={c.forCompany ? 'company' : 'personal'} onChange={(v) => c.setForCompany(v === 'company')} options={[
        { value: 'personal', label: t('company.checkout.personal'), sub: t('company.checkout.personal_sub') },
        { value: 'company', label: c.company.name, sub: t('company.checkout.company_sub') },
      ]} />
      {c.forCompany && (
        <div className="mt-5">
          <Input label={t('company.checkout.po')} hint={t('company.checkout.po_hint')} value={c.po} maxLength={PO_MAX} autoComplete="off" spellCheck={false}
            prefix={<FileText size={15} />} onChange={(e) => c.setPo(e.target.value)} onBlur={c.commitPo} />
          {savings && <p className="mt-3 rounded-2xl bg-success/10 px-3 py-2 text-[13px] font-medium text-success" data-testid="company-savings">{t('company.checkout.savings', { amount: savings.formatted })}</p>}
        </div>
      )}
    </section>
  );
}

/** The words under "Pay on company account": the payment terms and what is left of the credit (the reason, when it is not offered, comes from payReasons). */
export function onAccountText(m: Quote['payment_methods'][number] | undefined, t: (k: string, v?: Record<string, string | number>) => string): string {
  if (!m?.credit) return t('pay.on_account_text_plain');
  return t('pay.on_account_text', { days: m.credit.terms_days, available: m.credit.available.formatted });
}

/** A summary line of a company order: the company price, with the normal price struck through next to it. Other orders: the cart's own total. */
export function CompanyLineTotal({ q, variantId, fallback }: { q?: Quote | null; variantId: string; fallback: string }) {
  const { locale } = useI18n();
  const lines = q?.company ? (q.lines ?? []).filter((x) => x.variant_id === variantId) : [];
  if (!lines.length || !lines.some((x) => isCompanyPrice(x.unit_price))) return <span className="text-sm font-semibold tabular-nums">{fallback}</span>;
  const cents = lines.reduce((s, x) => s + Math.round(parseFloat(x.line_total.amount) * 100), 0);
  const regular = lines.reduce((s, x) => s + Math.round(parseFloat(x.unit_price.regular.amount) * 100) * x.quantity, 0);
  const cur = lines[0].line_total.currency;
  return (
    <span className="flex flex-col items-end text-end" data-testid="company-line-total">
      <span className="text-sm font-semibold tabular-nums text-success">{money(cents / 100, cur, locale)}</span>
      <span className="text-[12px] text-muted line-through tabular-nums">{money(regular / 100, cur, locale)}</span>
    </span>
  );
}

/** "Your company price" under a product's price: the company price and the normal price struck through. Nothing for anyone else. */
export function CompanyPriceNote({ variantId, branchId, className }: { variantId?: string | null; branchId?: string | null; className?: string }) {
  const { t } = useI18n();
  const prices = useCompanyPrices([variantId], branchId);
  const p = variantId ? prices.data?.[variantId] : undefined;
  if (!p || parseFloat(p.company.amount) >= parseFloat(p.regular.amount)) return null;
  return (
    <p className={cx('flex flex-wrap items-baseline gap-x-2.5 gap-y-1 rounded-2xl border border-success/30 bg-success/8 px-4 py-3 text-sm', className)} data-testid="company-price">
      <Building2 size={15} className="self-center text-success" aria-hidden />
      <span className="font-medium text-ink-soft">{t('company.price.yours')}</span>
      <span className="text-[17px] font-semibold tabular-nums text-success">{p.company.formatted}</span>
      <span className="text-[13px] text-muted line-through tabular-nums">{p.regular.formatted}</span>
      {p.percent_off > 0 && <span className="rounded-full bg-success/15 px-2 py-0.5 text-[11px] font-semibold text-success">−{p.percent_off}%</span>}
    </p>
  );
}

/** On the order page: which company the order is for and its PO number (absent for a personal order). */
export function CompanyOrderNote({ o }: { o: { [k: string]: unknown } }) {
  const { t } = useI18n();
  const company = o.company && typeof o.company === 'object' ? (o.company as { name?: unknown }) : null;
  if (!company || typeof company.name !== 'string' || !company.name) return null;
  const po = typeof o.po_number === 'string' && o.po_number ? o.po_number : null;
  return (
    <p className="mt-2 flex flex-wrap items-center gap-x-2 text-xs text-muted" data-testid="order-company">
      <Building2 size={13} aria-hidden className="text-brass" />{t('company.order.for', { name: company.name })}
      {po && <span>· {t('company.order.po', { po })}</span>}
    </p>
  );
}
