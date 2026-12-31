import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Gift, ShoppingBag } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { useCart } from '../lib/cart';
import { cx, moneyShort } from '../lib/format';
import { kitPath, kitState, savingLabel, type Kit } from '../lib/kitsCore';
import { useAuthModal } from './AuthModal';
import { Badge, Pic } from './ui';

/** The saving as the badge says it: "Save 12%" or "Save QAR 40". */
export function KitSaving({ k }: { k: Pick<Kit, 'saving' | 'saving_percent'> }) {
  const { t, locale } = useI18n();
  const s = savingLabel(k);
  if (!s) return null;
  return <Badge tone="danger">{s.kind === 'percent' ? t('kits.save_percent', { n: s.value }) : t('kits.save_money', { p: moneyShort(k.saving, locale) })}</Badge>;
}

/** Adds a kit from anywhere (card, kit page); a signed-out visitor is asked to sign in, then it is added. */
export function useAddKit() {
  const cart = useCart();
  const modal = useAuthModal();
  const { t } = useI18n();
  const [busy, setBusy] = useState(false);
  const add = async (k: Pick<Kit, 'id'>, qty = 1) => {
    if (busy) return;
    setBusy(true);
    try {
      const done = await cart.addKit(k.id, qty);
      if (!done) modal.open({ reason: t('kits.signin'), onDone: () => { void cart.addKit(k.id, qty).catch(() => undefined); } });
    } catch { /* the cart showed the reason */ } finally { setBusy(false); }
  };
  return { add, busy };
}

/** A kit in a rail or a grid: its picture, what is inside, the price against the products bought one by one, and one tap to add it. */
export function KitCard({ k }: { k: Kit }) {
  const { t, locale } = useI18n();
  const cart = useCart();
  const { add, busy } = useAddKit();
  const inCart = cart.kits.find((r) => r.kit_id === k.id)?.quantity ?? 0;
  const state = kitState(k, inCart);
  const thumbs = k.items.slice(0, 4);
  return (
    <article className="fx-card fx-hover group relative flex h-full flex-col p-2.5 sm:p-3" data-kit={k.slug}>
      <Link to={kitPath(k)} className="flex h-full flex-col">
        <div className="relative overflow-hidden rounded-[var(--r-ctl)]">
          <Pic src={k.image_url} alt={k.name} ratio="4/3" />
          <div className="absolute start-2 top-2 flex flex-col items-start gap-1">
            <Badge tone="brass"><Gift size={11} className="me-1" />{t('kits.eyebrow')}</Badge>
            <KitSaving k={k} />
          </div>
          {state === 'sold_out' && <div className="absolute inset-0 flex items-end bg-bg/55 p-2"><Badge tone="sand">{t('kits.sold_out')}</Badge></div>}
        </div>
        <div className="flex flex-1 flex-col px-1.5 pt-3">
          <h3 className="line-clamp-2 min-h-[2.5em] text-[15px] font-semibold leading-[1.25]">{k.name}</h3>
          <p className="mt-0.5 text-[12px] text-muted">{k.items_count === 1 ? t('kits.items_one') : t('kits.items', { n: k.items_count })}</p>
          {thumbs.length > 1 && (
            <ul className="mt-2 flex -space-x-2 rtl:space-x-reverse" aria-label={t('kits.in_kit')}>
              {thumbs.map((i) => <li key={i.variant_id} className="h-9 w-9 overflow-hidden rounded-full border-2 border-paper bg-sand" title={i.name}><Pic src={i.image_url} alt={i.name} ratio="1/1" /></li>)}
            </ul>
          )}
          <div className="mt-auto flex items-end justify-between gap-2 pt-3">
            <div className="min-w-0">
              <p className="text-[19px] font-bold leading-none tabular-nums text-danger">{moneyShort(k.price, locale)}</p>
              {Number(k.saving.amount) > 0 && <p className="mt-1 text-[12px] text-muted line-through tabular-nums">{moneyShort(k.components_total, locale)}</p>}
            </div>
          </div>
        </div>
      </Link>
      <button type="button" disabled={state !== 'available' || busy} onClick={() => void add(k)} aria-label={`${t('kits.add')}: ${k.name}`}
        className={cx('absolute bottom-3 end-3 flex h-11 w-11 items-center justify-center rounded-full bg-primary text-bg shadow-soft transition-transform hover:-translate-y-0.5 disabled:opacity-40', busy && 'animate-pulse')}>
        <ShoppingBag size={18} />
      </button>
    </article>
  );
}
