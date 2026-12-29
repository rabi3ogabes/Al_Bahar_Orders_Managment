import { Check, Wallet } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { cx } from '../lib/format';
import { walletAtCheckout, type QuoteWallet } from '../lib/wallet';
import type { Money } from '../lib/types';

type QuoteLike = Parameters<typeof walletAtCheckout>[0] & { wallet?: QuoteWallet | null };

/**
 * Checkout: "Use my Al Bahar wallet balance (QAR X)". Shown only while the wallet is on and holds money (docs/api/WALLET.md). The wallet pays
 * first; whatever is left goes through the way to pay chosen below, and when it covers everything the order is paid at once.
 */
export function WalletToggle({ q, on, onChange }: { q: QuoteLike; on: boolean; onChange: (v: boolean) => void }) {
  const { t } = useI18n();
  const w = walletAtCheckout(q);
  if (!w.offer || !w.balance) return null;
  const note = !on ? t('wallet.checkout.hint', { balance: w.balance.formatted })
    : w.coversAll ? t('wallet.checkout.covers_all')
      : w.applied && w.due ? t('wallet.checkout.partial', { applied: w.applied.formatted, due: w.due.formatted }) : null;
  return (
    <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)} data-testid="wallet-toggle"
      className={cx('mb-4 flex w-full items-start gap-4 rounded-2xl border p-4 text-start transition-colors', on ? 'border-brass bg-brass-tint/60 ring-1 ring-brass' : 'border-line bg-bg hover:border-brass')}>
      <span className="mt-0.5 text-brass-deep"><Wallet size={22} aria-hidden="true" /></span>
      <span className="flex-1">
        <b className="block text-sm">{t('wallet.checkout.use', { balance: w.balance.formatted })}</b>
        {note && <span className="text-[13px] text-ink-soft" role={on ? 'status' : undefined}>{note}</span>}
      </span>
      <span aria-hidden="true" className={cx('relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors', on ? 'bg-brass-deep' : 'bg-line')}>
        <span className={cx('absolute top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-paper shadow-sm transition-all', on ? 'end-0.5' : 'start-0.5')}>{on && <Check size={12} className="text-brass-deep" />}</span>
      </span>
    </button>
  );
}

/** The order summary: what the wallet pays and what is left to pay. Nothing while the wallet is not used. */
export function WalletRows({ q, Row }: { q: QuoteLike; Row: (p: { k: string; v: string; good?: boolean }) => React.ReactNode }) {
  const { t } = useI18n();
  const w = walletAtCheckout(q);
  if (!w.applied) return null;
  const due: Money | null = w.due;
  return (
    <div data-testid="wallet-rows" className="space-y-2.5 border-t border-dashed border-line pt-3">
      {Row({ k: t('wallet.checkout.paid_from'), v: `− ${w.applied.formatted}`, good: true })}
      {due && Row({ k: t('wallet.checkout.left_to_pay'), v: due.formatted })}
    </div>
  );
}
