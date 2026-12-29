import { Link } from 'react-router-dom';
import { Gift, Trash2 } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { useCart } from '../lib/cart';
import { cx } from '../lib/format';
import { kitPath, maxKits } from '../lib/kitsCore';
import { Badge, Pic, QtyStepper } from './ui';

/** The kits in the cart: one line per kit, what it saves, and the products inside it in small print. `compact` = the cart panel. */
export function CartKits({ compact, className }: { compact?: boolean; className?: string }) {
  const { t } = useI18n();
  const cart = useCart();
  if (!cart.kits.length) return null;
  return (
    <ul className={cx('divide-y divide-line', !compact && 'border-b border-line', className)} data-testid="cart-kits">
      {cart.kits.map((r) => {
        const k = r.kit;
        const max = k ? Math.max(r.quantity, maxKits(k)) : r.quantity;
        const path = k ? kitPath(k) : '/kits';
        return (
          <li key={r.id} className={cx('flex gap-4', compact ? 'py-4' : 'py-6 sm:gap-5')}>
            <Link to={path} className={cx('shrink-0', compact ? 'w-20' : 'w-24 min-[400px]:w-28 sm:w-36')}><Pic src={k?.image_url} alt={k?.name ?? t('kits.cart_label')} ratio="1/1" className="rounded-3xl" /></Link>
            <div className="flex min-w-0 flex-1 flex-col">
              <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                <div className="min-w-0 flex-1 basis-36">
                  <Badge tone="brass"><Gift size={11} className="me-1" />{t('kits.cart_label')}</Badge>
                  <Link to={path} className={cx('mt-1 block leading-tight hover:text-brass-deep', compact ? 'font-semibold' : 'font-display text-2xl')}>{k?.name ?? t('kits.not_found')}</Link>
                  {k && <p className="mt-0.5 line-clamp-2 text-xs text-muted">{k.items.map((i) => `${i.quantity} × ${i.name}`).join(' · ')}</p>}
                </div>
                <p className="shrink-0 font-semibold tabular-nums">{r.line_total.formatted}</p>
              </div>
              {Number(r.saving.amount) > 0 && r.available && <p className="mt-1 text-xs font-medium text-success">{t('kits.cart_saving', { p: r.saving.formatted })}</p>}
              {r.price_changed && <p className="mt-1 text-xs font-medium text-warning">{t('kits.price_changed')}</p>}
              {r.issue && <p className="mt-1 text-xs font-medium text-danger">{t(`kits.cart_issue.${r.issue}`)}</p>}
              <div className="mt-auto flex flex-wrap items-center justify-between gap-x-3 gap-y-2 pt-3">
                <QtyStepper size={compact ? 'sm' : 'md'} value={r.quantity} max={Math.max(1, max)} onChange={(n) => void cart.setKitQty(r, n)} />
                <button type="button" onClick={() => void cart.removeKit(r)} aria-label={`${t('kits.remove')}: ${k?.name ?? ''}`} className="-mx-2 flex min-h-11 items-center gap-1.5 rounded-full px-2 text-sm text-muted hover:text-danger"><Trash2 size={15} />{t('cart.remove')}</button>
              </div>
            </div>
          </li>
        );
      })}
    </ul>
  );
}
