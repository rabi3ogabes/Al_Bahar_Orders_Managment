import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Check, ChevronLeft, ChevronRight, Copy } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { cx } from '../lib/format';
import { payMethodLabelKey, sharedSteps, type FawranPayMethodType, type FawranPayTo } from '../lib/fawran';

/**
 * Where to send a Fawran transfer (docs/api/FAWRAN.md): a value with a copy button, and the store's account with every way the bank app
 * reaches it. Used by the order's Fawran panel (Fawran.tsx) and the company account page (pages/Company.tsx). Kept apart from the panel so
 * the company page does not load the panel, and so it can be rendered on its own (tests/fawran-pay-to.test.mjs).
 */

/* ───────────── copy to the clipboard ───────────── */
async function copyText(value: string): Promise<boolean> {
  try {
    if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(value); return true; }
  } catch { /* fall back below */ }
  // Older browsers and plain-http previews: a hidden field next to the button (inside any open window, so its focus trap allows it).
  const back = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  try {
    const ta = document.createElement('textarea');
    ta.value = value;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;';
    (back?.parentElement ?? document.body).appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    back?.focus({ preventScroll: true });
    return ok;
  } catch { return false; }
}

/** A value with its label and a copy button that says "Copied" for a moment (and tells a screen reader). `note` goes under the value. */
export function CopyRow({ label, display, value, ltr = true, mono, big, note, testId }: {
  label: string; display: ReactNode; value: string; ltr?: boolean; mono?: boolean; big?: boolean; note?: ReactNode; testId?: string
}) {
  const { t } = useI18n();
  const [done, setDone] = useState<'ok' | 'fail' | null>(null);
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => () => window.clearTimeout(timer.current), []);
  const copy = async () => {
    const ok = await copyText(value);
    setDone(ok ? 'ok' : 'fail');
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => setDone(null), ok ? 2200 : 6000);
  };
  return (
    <div className="py-3 first:pt-0 last:pb-0" data-testid={testId}>
      <div className="flex items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[12px] font-medium text-muted">{label}</p>
          <p translate="no" className={cx('select-all font-semibold text-ink [overflow-wrap:anywhere]', big ? 'font-display text-[34px] leading-tight' : 'text-[15px]', mono && 'font-mono tracking-wide')}>
            {ltr ? <bdi dir="ltr">{display}</bdi> : <bdi>{display}</bdi>}
          </p>
        </div>
        <button type="button" onClick={() => void copy()} aria-label={t('fawran.copy_label', { label })}
          className={cx('inline-flex h-11 min-w-11 shrink-0 items-center justify-center gap-1.5 rounded-full border px-3.5 text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brass',
            done === 'ok' ? 'border-success/40 bg-success/10 text-success' : 'border-line bg-paper text-ink hover:border-primary')}>
          {done === 'ok' ? <Check size={15} aria-hidden /> : <Copy size={15} aria-hidden />}
          <span aria-hidden className="max-[359px]:sr-only">{done === 'ok' ? t('fawran.copied') : t('fawran.copy')}</span>
        </button>
      </div>
      {note}
      {done === 'fail' && <p className="mt-1.5 text-[13px] text-danger">{t('fawran.copy_failed')}</p>}
      <span className="sr-only" role="status">{done === 'ok' ? t('fawran.copied_sr', { label }) : done === 'fail' ? t('fawran.copy_failed') : ''}</span>
    </div>
  );
}

/* ───────────── where to send it ───────────── */
/** "In your bank app: Fawran › New beneficiary › Corporate › CR", the chevrons pointing the way the page reads. */
function BankSteps({ steps, testId, className }: { steps: string[]; testId: string; className?: string }) {
  const { t, dir } = useI18n();
  const Sep = dir === 'rtl' ? ChevronLeft : ChevronRight;
  return (
    <div data-testid={testId} className={cx('text-[12px] leading-5 text-muted', className)}>
      <span className="font-medium text-ink-soft">{t('fawran.steps_label')}</span>{' '}
      {/* Real spaces around the chevrons, so the words stay apart when copied or read as text, and a long list wraps between steps. */}
      <ol className="inline">
        {steps.map((s, i) => (
          <li key={i} className="inline">
            {i > 0 && <>{' '}<Sep size={12} aria-hidden className="inline-block align-[-2px]" />{' '}</>}
            <bdi>{s}</bdi>
          </li>
        ))}
      </ol>
    </div>
  );
}

/**
 * Every way to reach the store's Fawran account (the server's `methods`: mobile number, alias, IBAN, CR, ER or CL number), each with a copy
 * button, then the account name and the bank. The bank-app steps go once under the list when every way shares them (an individual account),
 * else under each way (a corporate account: a tab each). The order panel and the company account page both show it.
 */
export function PayToDetails({ payTo }: { payTo: FawranPayTo }) {
  const { t } = useI18n();
  const { methods } = payTo;
  const shared = sharedSteps(methods);
  return (
    <div data-testid="fawran-pay-to">
      {methods.length > 1 && <p className="mb-2 text-[13px] text-muted">{t('fawran.any_one')}</p>}
      <div className="divide-y divide-line">
        {methods.map((m, i) => (
          <CopyRow key={`${m.type}-${i}`} testId={`fawran-method-${m.type}`} label={m.label ?? t(payMethodLabelKey(m.type as FawranPayMethodType))}
            display={m.value} value={m.copy} mono={m.type === 'iban'}
            note={!shared && m.steps.length ? <BankSteps steps={m.steps} testId={`fawran-steps-${m.type}`} className="mt-1" /> : null} />
        ))}
        {payTo.account_name && <CopyRow label={t('fawran.account_name')} display={payTo.account_name} value={payTo.account_name} ltr={false} />}
        {payTo.bank_name && (
          <div className="py-3 last:pb-0">
            <p className="text-[12px] font-medium text-muted">{t('fawran.bank')}</p>
            <p className="text-[15px] font-semibold text-ink"><bdi>{payTo.bank_name}</bdi></p>
          </div>
        )}
      </div>
      {shared && <BankSteps steps={shared} testId="fawran-steps" className="mt-3 border-t border-line pt-3" />}
    </div>
  );
}
