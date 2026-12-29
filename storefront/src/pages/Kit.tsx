import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Gift, ShoppingBag, Star } from 'lucide-react';
import { ApiError } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { useDocTitle } from '../lib/hooks';
import { useCart } from '../lib/cart';
import { useKit, useKits } from '../lib/kits';
import { maxKits, kitState } from '../lib/kitsCore';
import { moneyShort } from '../lib/format';
import { KitCard, KitSaving, useAddKit } from '../components/KitCard';
import { Badge, Breadcrumbs, Button, EmptyState, ErrorState, LinkButton, Pic, QtyStepper, Skeleton } from '../components/ui';

/** `/kits`: every ready-made kit on sale, priced at the chosen branch. */
export function KitsPage() {
  const { t } = useI18n();
  useDocTitle(t('kits.page_title'));
  const q = useKits({ limit: 50 });
  return (
    <div className="wrap py-8 md:py-12">
      <Breadcrumbs items={[{ to: '/', label: t('nav.home') }, { label: t('kits.page_title') }]} />
      <header className="mb-8 mt-4 max-w-2xl"><p className="eyebrow mb-2">{t('kits.eyebrow')}</p><h1 className="text-[clamp(32px,4.6vw,52px)] leading-tight">{t('kits.page_title')}</h1><p className="mt-3 text-ink-soft">{t('kits.page_text')}</p></header>
      {q.isLoading && <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-80 rounded-3xl" />)}</div>}
      {q.isError && <ErrorState onRetry={() => void q.refetch()} />}
      {q.data && q.data.length === 0 && <EmptyState icon={<Gift size={28} />} title={t('kits.empty')} text={t('kits.empty_text')} action={<LinkButton to="/shop">{t('alerts.browse')}</LinkButton>} />}
      {!!q.data?.length && <div className="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">{q.data.map((k) => <KitCard key={k.id} k={k} />)}</div>}
    </div>
  );
}

/** `/kits/:slug`: one kit, what is inside, the saving, and how many to add. */
export default function KitPage() {
  const { slug = '' } = useParams();
  const { t, locale, date } = useI18n();
  const cart = useCart();
  const q = useKit(slug);
  const k = q.data;
  useDocTitle(k?.name ?? t('kits.page_title'));
  const { add, busy } = useAddKit();
  const [qty, setQty] = useState(1);
  const [pic, setPic] = useState(0);
  if (q.isLoading) return <div className="wrap grid gap-8 py-10 lg:grid-cols-2"><Skeleton className="aspect-[4/3] rounded-3xl" /><div className="space-y-4"><Skeleton className="h-12 w-2/3" /><Skeleton className="h-40" /></div></div>;
  if (q.isError || !k) {
    const gone = q.error instanceof ApiError && q.error.status === 404;
    return <div className="wrap py-20">{gone ? <EmptyState heading="h1" icon={<Gift size={28} />} title={t('kits.not_found')} action={<LinkButton to="/kits">{t('kits.all')}</LinkButton>} /> : <ErrorState heading="h1" onRetry={() => void q.refetch()} />}</div>;
  }
  const inCart = cart.kits.find((r) => r.kit_id === k.id)?.quantity ?? 0;
  const state = kitState(k, inCart);
  const max = maxKits(k, inCart);
  const pics = k.images.length ? k.images : [k.image_url].filter((x): x is string => !!x);
  const unit = Number(k.price.amount);
  return (
    <div className="wrap py-8 md:py-12">
      <Breadcrumbs items={[{ to: '/', label: t('nav.home') }, { to: '/kits', label: t('kits.page_title') }, { label: k.name }]} />
      <div className="mt-6 grid gap-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
        <div>
          <Pic src={pics[pic] ?? null} alt={k.name} ratio="4/3" className="rounded-[28px]" eager />
          {pics.length > 1 && (
            <div className="mt-3 flex gap-2">{pics.map((src, i) => <button key={src} type="button" onClick={() => setPic(i)} aria-label={t('a11y.photo_n', { n: i + 1, total: pics.length })} aria-pressed={i === pic} className={`w-20 overflow-hidden rounded-2xl border-2 ${i === pic ? 'border-brass' : 'border-transparent'}`}><Pic src={src} alt="" ratio="1/1" /></button>)}</div>
          )}
        </div>
        <div>
          <div className="flex flex-wrap items-center gap-2"><Badge tone="brass"><Gift size={11} className="me-1" />{t('kits.eyebrow')}</Badge><KitSaving k={k} /></div>
          <h1 className="mt-3 text-[clamp(30px,4vw,46px)] leading-tight">{k.name}</h1>
          {k.description && <p className="mt-3 whitespace-pre-line text-ink-soft">{k.description}</p>}
          <div className="mt-6 flex items-end gap-3">
            <p className="text-[32px] font-bold leading-none tabular-nums text-danger">{moneyShort(k.price, locale)}</p>
            {Number(k.saving.amount) > 0 && <p className="text-muted"><span className="line-through tabular-nums">{moneyShort(k.components_total, locale)}</span></p>}
          </div>
          {Number(k.saving.amount) > 0 && <p className="mt-1 text-sm text-success">{t('kits.save_money', { p: moneyShort(k.saving, locale) })} · {t('kits.instead_of', { p: moneyShort(k.components_total, locale) })}</p>}
          {k.limit.per_customer && <p className="mt-2 text-sm text-ink-soft">{t('kits.limit_left', { n: k.limit.per_customer })}</p>}
          {k.ends_at && <p className="mt-1 text-sm text-ink-soft">{t('kits.ends', { d: date(k.ends_at, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) })}</p>}

          <div className="mt-6 flex flex-wrap items-center gap-3">
            {state === 'available' && max > 1 && <QtyStepper value={Math.min(qty, max)} onChange={setQty} max={max} />}
            <Button size="lg" loading={busy} disabled={state !== 'available'} onClick={() => void add(k, Math.min(qty, Math.max(1, max)))}><ShoppingBag size={18} />{t('kits.add')}</Button>
          </div>
          {state !== 'available' && <p className="mt-3 text-sm text-warning">{t(state === 'limit_reached' ? 'kits.limit_reached' : 'kits.sold_out')}</p>}
          {state === 'available' && qty > 1 && Number.isFinite(unit) && <p className="mt-2 text-sm text-ink-soft">{t('kits.total')}: <b className="tabular-nums">{moneyShort({ ...k.price, amount: (unit * Math.min(qty, max)).toFixed(2) }, locale)}</b></p>}

          <h2 className="mt-10 text-2xl">{t('kits.in_kit')}</h2>
          <ul className="mt-4 divide-y divide-line rounded-3xl border border-line bg-paper">
            {k.items.map((i) => (
              <li key={i.variant_id} className="flex items-center gap-4 p-3.5">
                <Link to={`/products/${i.slug}`} className="w-16 shrink-0"><Pic src={i.image_url} alt={i.name} ratio="1/1" className="rounded-2xl" /></Link>
                <div className="min-w-0 flex-1">
                  <Link to={`/products/${i.slug}`} className="block truncate font-medium hover:text-brass-deep">{i.name}</Link>
                  {i.variant_name && <p className="truncate text-[13px] text-muted">{i.variant_name}</p>}
                  {(i.rating?.count ?? 0) > 0 && <p className="mt-0.5 flex items-center gap-1 text-xs text-ink-soft"><Star size={12} className="fill-brass text-brass" />{i.rating!.average.toFixed(1)} ({i.rating!.count})</p>}
                </div>
                <div className="text-end text-sm"><p className="font-semibold tabular-nums">× {i.quantity}</p><p className="text-muted tabular-nums">{moneyShort(i.unit_price, locale)}</p></div>
              </li>
            ))}
          </ul>
        </div>
      </div>
    </div>
  );
}
