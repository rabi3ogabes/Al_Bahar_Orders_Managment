import { useMemo, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { AlertTriangle, BellOff, BellRing, CalendarDays, CreditCard, History, MapPin, Pause, Play, Pencil, Repeat2, ShoppingBag, SkipForward, Store, XCircle } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useCart } from '../lib/cart';
import { cx } from '../lib/format';
import { repeatError, useRepeatConfig, useRepeatPlan, useRepeatPlans } from '../lib/repeatOrders';
import { frequencyKey, planActions, statusTone, type RepeatPlan } from '../lib/repeatOrdersCore';
import { useLowPreferences, useRunningLow } from '../lib/runningLow';
import { basisKey, dueKey, initialPicks, reminderIdFrom, reorderBody, reorderOutcome, type LowItem } from '../lib/runningLowCore';
import { RepeatOrderButton, RepeatOrderSheet, useDay } from '../components/RepeatOrderSheet';
import { ConfirmDialog } from '../components/Dialogs';
import { Alert, Badge, Button, EmptyState, ErrorState, LinkButton, Pic, QtyStepper, Skeleton } from '../components/ui';

/* ───────────── My repeat orders ───────────── */

export function RepeatOrders() {
  const { t, num } = useI18n();
  const toast = useToast();
  const { cfg, list, act } = useRepeatPlans();
  const [editing, setEditing] = useState<RepeatPlan | null>(null);
  const [cancelling, setCancelling] = useState<RepeatPlan | null>(null);
  const editMode = useMemo(() => (editing ? { kind: 'edit' as const, plan: editing } : null), [editing]);

  const run = async (p: RepeatPlan, action: 'skip' | 'pause' | 'resume' | 'cancel') => {
    try {
      const res = await act.mutateAsync({ id: p.id, action });
      toast.push(t(`repeat.done.${action}`, { date: res.data.next_date_label }));
    } catch (e) { toast.push(repeatError(e, t('error.generic')), 'error'); }
  };

  if (!cfg.enabled) {
    return <EmptyState icon={<Repeat2 size={28} />} title={t('repeat.title')} text={t('repeat.off')} action={<LinkButton to="/account/orders" variant="outline">{t('account.orders')}</LinkButton>} />;
  }
  const plans = list.data ?? [];
  return (
    <div className="space-y-6">
      <section className="rounded-[28px] bg-[linear-gradient(135deg,var(--brass-tint),var(--sand))] p-6">
        <p className="eyebrow">{t('repeat.eyebrow')}</p>
        <h2 className="mt-1 text-3xl">{t('repeat.title')}</h2>
        <p className="mt-2 max-w-xl text-ink-soft">{cfg.discount_percent > 0 ? t('repeat.intro_saving', { p: num(cfg.discount_percent) }) : t('repeat.intro')}</p>
      </section>

      {list.isLoading ? <Skeleton className="h-48" /> : list.isError && !list.data ? <ErrorState onRetry={() => void list.refetch()} /> : plans.length ? (
        <ul className="space-y-4">
          {plans.map((p) => <li key={p.id}><PlanCard p={p} busy={act.isPending} onEdit={() => setEditing(p)} onCancel={() => setCancelling(p)} onAction={(a) => void run(p, a)} /></li>)}
        </ul>
      ) : (
        <EmptyState icon={<Repeat2 size={28} />} title={t('repeat.none')} text={t('repeat.none_text')}
          action={<div className="flex flex-wrap justify-center gap-3"><LinkButton to="/account/orders">{t('account.orders')}</LinkButton><LinkButton to="/cart" variant="outline">{t('cart.title')}</LinkButton></div>} />
      )}

      <RepeatOrderSheet open={!!editing} mode={editMode} onClose={() => setEditing(null)} />
      <ConfirmDialog open={!!cancelling} onClose={() => setCancelling(null)} title={t('repeat.cancel_title')} body={t('repeat.cancel_body')} confirmLabel={t('repeat.cancel_confirm')} cancelLabel={t('repeat.keep')}
        onConfirm={async () => { if (cancelling) await run(cancelling, 'cancel'); setCancelling(null); }} />
    </div>
  );
}

function PlanCard({ p, busy, onEdit, onCancel, onAction }: { p: RepeatPlan; busy: boolean; onEdit: () => void; onCancel: () => void; onAction: (a: 'skip' | 'pause' | 'resume') => void }) {
  const { t, num } = useI18n();
  const day = useDay();
  const [showHistory, setShowHistory] = useState(false);
  const [fk, fv] = frequencyKey(p.frequency_weeks);
  const actions = planActions(p);
  const saving = Number(p.estimate.saving.amount) > 0;
  return (
    <article className={cx('rounded-[28px] border bg-paper p-5 sm:p-6', p.status === 'cancelled' ? 'border-line opacity-75' : 'border-line')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2"><Badge tone={statusTone(p.status)}>{p.status_label}</Badge><span className="text-sm font-medium">{t(fk, fv)}</span></div>
          {p.status === 'active' ? (
            <p className="mt-2 flex items-center gap-2 font-display text-2xl leading-tight"><CalendarDays size={20} className="shrink-0 text-brass" />{t('repeat.next_on', { date: day(p.next_date, true) })}</p>
          ) : p.status === 'paused' ? <p className="mt-2 text-ink-soft">{t('repeat.paused_text')}</p> : null}
        </div>
        <div className="text-end">
          <p className="text-xs text-muted">{t('repeat.about_each')}</p>
          <p className="text-lg font-semibold tabular-nums">{p.estimate.total_before_delivery.formatted}</p>
          {saving && <p className="text-xs font-medium text-success">{t('repeat.you_save', { amount: p.estimate.saving.formatted, p: num(p.discount_percent) })}</p>}
        </div>
      </div>

      {p.attention && <div className="mt-4"><Alert tone="warning"><span className="flex items-start gap-2"><AlertTriangle size={16} className="mt-0.5 shrink-0" />{p.attention}</span></Alert></div>}

      <ul className="mt-4 flex flex-wrap gap-2" aria-label={t('repeat.items')}>
        {p.items.slice(0, 6).map((l) => (
          <li key={l.variant_id} className="relative w-14" title={`${l.name} × ${l.quantity}`}>
            <Pic src={l.image_url} alt={l.name} ratio="1/1" className={cx('rounded-2xl', !l.available && 'opacity-50')} />
            <span className="absolute -end-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[11px] font-semibold text-bg">{num(l.quantity)}</span>
          </li>
        ))}
        {p.items.length > 6 && <li className="flex h-14 w-14 items-center justify-center rounded-2xl bg-sand text-sm font-medium">+{num(p.items.length - 6)}</li>}
      </ul>

      <dl className="mt-4 grid gap-2 text-sm text-ink-soft sm:grid-cols-2">
        <div className="flex items-start gap-2">{p.fulfillment_type === 'pickup' ? <Store size={15} className="mt-0.5 shrink-0 text-brass" /> : <MapPin size={15} className="mt-0.5 shrink-0 text-brass" />}
          <dd className="min-w-0">{p.fulfillment_type === 'pickup' ? t('repeat.pickup_at', { branch: p.branch?.name ?? '—' }) : <>{p.address?.line ?? '—'}{p.slot_window !== 'any' && <span className="text-muted"> · {p.slot_window_label}</span>}</>}</dd></div>
        <div className="flex items-start gap-2"><CreditCard size={15} className="mt-0.5 shrink-0 text-brass" /><dd>{p.payment_method_label}</dd></div>
      </dl>

      {actions.length > 0 && (
        <div className="mt-5 flex flex-wrap gap-2">
          {actions.includes('edit') && <Button size="sm" variant="outline" onClick={onEdit}><Pencil size={14} />{t('repeat.action.edit')}</Button>}
          {actions.includes('skip') && <Button size="sm" variant="outline" disabled={busy} onClick={() => onAction('skip')}><SkipForward size={14} />{t('repeat.action.skip')}</Button>}
          {actions.includes('pause') && <Button size="sm" variant="ghost" disabled={busy} onClick={() => onAction('pause')}><Pause size={14} />{t('repeat.action.pause')}</Button>}
          {actions.includes('resume') && <Button size="sm" disabled={busy} onClick={() => onAction('resume')}><Play size={14} />{t('repeat.action.resume')}</Button>}
          {actions.includes('cancel') && <Button size="sm" variant="ghost-danger" disabled={busy} onClick={onCancel}><XCircle size={14} />{t('repeat.action.cancel')}</Button>}
        </div>
      )}

      <div className="mt-4 border-t border-line pt-3">
        <button type="button" aria-expanded={showHistory} onClick={() => setShowHistory((v) => !v)} className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-brass-deep hover:underline">
          <History size={15} />{t(showHistory ? 'repeat.history_hide' : 'repeat.history')}
        </button>
        {showHistory && <PlanHistory id={p.id} />}
      </div>
    </article>
  );
}

function PlanHistory({ id }: { id: string }) {
  const { t } = useI18n();
  const day = useDay();
  const q = useRepeatPlan(id);
  if (q.isLoading) return <Skeleton className="h-16" />;
  if (q.isError) return <ErrorState onRetry={() => void q.refetch()} />;
  const runs = q.data?.history ?? [];
  if (!runs.length) return <p className="py-2 text-sm text-muted">{t('repeat.history_none')}</p>;
  return (
    <ul className="divide-y divide-line text-sm">
      {runs.map((r) => (
        <li key={r.date} className="flex flex-wrap items-start justify-between gap-2 py-3">
          <div className="min-w-0">
            <p className="font-medium">{day(r.date)} · <span className={r.status === 'placed' ? 'text-success' : r.status === 'partial' ? 'text-warning' : 'text-muted'}>{r.status_label}</span></p>
            {r.reason_label && <p className="text-xs text-muted">{r.reason_label}</p>}
            {r.missing.length > 0 && <p className="text-xs text-warning">{t('repeat.left_out', { names: r.missing.map((m) => m.name).join(t('list.separator')) })}</p>}
          </div>
          {r.order && <Link to={`/orders/${r.order.id}`} className="inline-flex min-h-11 items-center font-display text-lg text-brass-deep hover:underline">{r.order.number}</Link>}
        </li>
      ))}
    </ul>
  );
}

/* ───────────── Running low? ───────────── */

export function RunningLow() {
  const { t, dir } = useI18n();
  const toast = useToast();
  const cart = useCart();
  const loc = useLocation();
  const reminderId = reminderIdFrom(loc.search);
  const { enabled, screen, reorder } = useRunningLow(reminderId);
  const prefs = useLowPreferences();
  const repeat = useRepeatConfig();
  const items = useMemo(() => screen.data?.items ?? [], [screen.data]);
  const [picks, setPicks] = useState<Record<string, number> | null>(null);
  const chosen = picks ?? initialPicks(items);
  const count = Object.values(chosen).filter((q) => q > 0).length;

  if (!enabled) return <EmptyState icon={<BellRing size={28} />} title={t('low.title')} text={t('low.off')} />;

  const go = async () => {
    try {
      const r = await reorder.mutateAsync(reorderBody(chosen, reminderId));
      const out = reorderOutcome(r, t('list.separator'));
      toast.push(t(out.key, out.vars), out.tone);
      if (r.added > 0) cart.openDrawer();
    } catch (e) { toast.push(repeatError(e, t('error.generic')), 'error'); }
  };
  const toggle = (it: LowItem, on: boolean) => it.variant_id && setPicks({ ...chosen, [it.variant_id]: on ? Math.max(1, it.quantity) : 0 });

  return (
    <div className="space-y-6">
      <section className="rounded-[28px] bg-[linear-gradient(135deg,var(--brass-tint),var(--sand))] p-6">
        <p className="eyebrow">{t('low.eyebrow')}</p>
        <h2 className="mt-1 text-3xl">{t('low.title')}</h2>
        <p className="mt-2 max-w-xl text-ink-soft">{t('low.intro')}</p>
      </section>

      {screen.data?.all_muted && (
        <Alert tone="info"><div className="flex flex-wrap items-center justify-between gap-3"><span>{t('low.all_muted')}</span><Button size="sm" variant="outline" loading={prefs.muteAll.isPending} onClick={() => prefs.muteAll.mutate(false)}>{t('low.turn_on')}</Button></div></Alert>
      )}

      {screen.isLoading ? <Skeleton className="h-48" /> : screen.isError && !screen.data ? <ErrorState onRetry={() => void screen.refetch()} /> : items.length ? (
        <section className="rounded-[28px] border border-line bg-paper p-4 sm:p-6">
          <ul className="divide-y divide-line">
            {items.map((it) => {
              const qty = it.variant_id ? chosen[it.variant_id] ?? 0 : 0;
              const [dk, dv] = dueKey(it.days_left);
              return (
                <li key={it.product.id} className="flex gap-3 py-4 sm:gap-4">
                  <label className="flex min-h-11 min-w-11 cursor-pointer items-start justify-center pt-5">
                    <input type="checkbox" className="h-5 w-5 accent-[var(--primary)]" disabled={!it.available || !it.variant_id} checked={qty > 0} onChange={(e) => toggle(it, e.target.checked)} aria-label={it.product.name} />
                  </label>
                  <Link to={`/products/${it.product.slug}`} className="w-16 shrink-0 sm:w-20"><Pic src={it.product.image?.thumb_url ?? it.product.image?.url} alt={it.product.name} ratio="1/1" className={cx('rounded-2xl', !it.available && 'opacity-50')} /></Link>
                  <div className="min-w-0 flex-1">
                    <Link to={`/products/${it.product.slug}`} className="font-display text-xl leading-tight hover:text-brass-deep">{it.product.name}</Link>
                    <p className={cx('mt-0.5 text-sm font-medium', it.days_left <= 0 ? 'text-brass-deep' : 'text-ink-soft')}>{t(dk, dv)}</p>
                    <p className="text-xs text-muted">{t(basisKey(it.basis), { n: it.interval_days })}</p>
                    {it.note && <p className="mt-1 text-xs font-medium text-warning">{it.note}</p>}
                    <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                      {it.available && it.variant_id && qty > 0 && <QtyStepper size="sm" value={qty} max={99} onChange={(q) => setPicks({ ...chosen, [it.variant_id as string]: q })} />}
                      <button type="button" onClick={() => prefs.mute.mutate(it.product.id, { onSuccess: () => toast.push(t('low.muted', { name: it.product.name }), 'info') })}
                        className="inline-flex min-h-11 items-center gap-1.5 text-xs text-muted hover:text-ink"><BellOff size={13} />{t('low.mute_one')}</button>
                    </div>
                  </div>
                  {it.product.price && <p className="shrink-0 pt-1 text-sm font-semibold tabular-nums">{it.product.price.final.formatted}</p>}
                </li>
              );
            })}
          </ul>
          <div className="mt-4 flex flex-col gap-2 sm:flex-row">
            <Button size="lg" className="sm:flex-1" disabled={count === 0} loading={reorder.isPending} onClick={() => void go()}><ShoppingBag size={18} />{t('low.reorder', { n: count })}</Button>
            {screen.data?.can_repeat && repeat.enabled && count > 0 && (
              <RepeatOrderButton size="lg" className="sm:flex-1" label={t('low.make_repeat')} source={{ items: Object.entries(chosen).filter(([, q]) => q > 0).map(([variant_id, quantity]) => ({ variant_id, quantity })) }} />
            )}
          </div>
        </section>
      ) : (
        <EmptyState icon={<BellRing size={28} />} title={t('low.none')} text={t('low.none_text')} action={<LinkButton to="/shop" variant="outline">{t('cart.continue')}{dir === 'rtl' ? ' ←' : ' →'}</LinkButton>} />
      )}

      <RunningLowSettingsCard />
    </div>
  );
}

/** "Running low?" reminders on or off, and the products the customer muted (also on the Notifications page). */
export function RunningLowSettingsCard() {
  const { t } = useI18n();
  const { enabled, prefs, loading, muteAll, unmute } = useLowPreferences();
  if (!enabled) return null;
  return (
    <section className="rounded-[28px] border border-line bg-paper p-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0 flex-1"><h3 className="text-2xl">{t('low.settings_title')}</h3><p className="mt-1 text-sm text-ink-soft">{t('low.settings_text')}</p></div>
        <button type="button" role="switch" aria-checked={!prefs.all_muted} aria-label={t('low.settings_title')} disabled={loading || muteAll.isPending}
          onClick={() => muteAll.mutate(!prefs.all_muted)}
          className={cx('relative inline-flex h-8 w-14 shrink-0 items-center rounded-full transition-colors disabled:opacity-50', prefs.all_muted ? 'bg-line' : 'bg-primary')}>
          <span className={cx('inline-block h-6 w-6 rounded-full bg-paper shadow transition-transform', prefs.all_muted ? 'translate-x-1 rtl:-translate-x-1' : 'translate-x-7 rtl:-translate-x-7')} />
        </button>
      </div>
      {prefs.muted_products.length > 0 && (
        <div className="mt-4">
          <p className="text-sm font-medium">{t('low.muted_title')}</p>
          <ul className="mt-2 flex flex-wrap gap-2">
            {prefs.muted_products.map((m) => (
              <li key={m.product_id}><button type="button" onClick={() => unmute.mutate(m.product_id)} className="inline-flex min-h-11 items-center gap-2 rounded-full border border-line px-4 text-sm hover:border-brass">
                {m.name}<span className="text-xs text-brass-deep">{t('low.unmute')}</span></button></li>
            ))}
          </ul>
        </div>
      )}
    </section>
  );
}

/** On the account overview: a quiet nudge when something is probably running low. */
export function RunningLowTeaser() {
  const { t, num } = useI18n();
  const { enabled, screen } = useRunningLow(null);
  const n = screen.data?.items.length ?? 0;
  if (!enabled || !n) return null;
  return (
    <Link to="/account/running-low" className="flex items-center gap-4 rounded-[24px] border border-brass/40 bg-brass-tint/60 p-5 transition-shadow hover:shadow-soft">
      <BellRing size={22} className="shrink-0 text-brass-deep" />
      <div className="min-w-0 flex-1"><p className="font-display text-xl leading-tight">{t('low.title')}</p><p className="text-sm text-ink-soft">{t('low.teaser', { n: num(n) })}</p></div>
    </Link>
  );
}
