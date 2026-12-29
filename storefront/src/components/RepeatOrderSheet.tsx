import { useEffect, useMemo, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { CalendarDays, Repeat2, Trash2 } from 'lucide-react';
import { get } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useBranch } from '../lib/branch';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { cx } from '../lib/format';
import type { Address } from '../lib/types';
import { fetchDraft, fetchPreview, repeatError, useRepeatConfig, useSavePlan, type DraftSource } from '../lib/repeatOrders';
import {
  bodyOf, formFromDraft, formFromPlan, formProblems, frequencyKey, payChoices, tomorrowInQatar, upcomingDates,
  type RepeatDraft, type RepeatForm, type RepeatPlan, type RepeatPreview, type SlotWindow,
} from '../lib/repeatOrdersCore';
import { SideDrawer } from './SideDrawer';
import { useAuthModal } from './AuthModal';
import { Alert, Button, Pic, QtyStepper, Segmented, Select, Spinner } from './ui';

type Mode = { kind: 'create'; draft: RepeatDraft } | { kind: 'edit'; plan: RepeatPlan };

/** A Y-m-d day as the customer reads it ("Sun 12 Jan"), fixed to Qatar so it never slips a day. */
export function useDay() {
  const { date } = useI18n();
  return (d: string, long = false) => date(`${d}T12:00:00+03:00`, long ? { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Asia/Qatar' } : { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Asia/Qatar' });
}

/**
 * Setting up or changing a repeat order («طلب متكرر»): the items and quantities, how often, the first date, where it goes (and when in the day),
 * and how it is paid, with today's estimate and the repeat saving as the customer changes things. Every price and rule is the server's.
 */
export function RepeatOrderSheet({ open, onClose, mode, onSaved }: { open: boolean; onClose: () => void; mode: Mode | null; onSaved?: (p: RepeatPlan) => void }) {
  const { t, num } = useI18n();
  const day = useDay();
  const toast = useToast();
  const cfg = useRepeatConfig();
  const { user } = useAuth();
  const { branches } = useBranch();
  const save = useSavePlan();
  const initial = useMemo<RepeatForm | null>(() => (mode ? (mode.kind === 'create' ? formFromDraft(mode.draft) : formFromPlan(mode.plan)) : null), [mode]);
  const [form, setForm] = useState<RepeatForm | null>(initial);
  const [preview, setPreview] = useState<RepeatPreview | null>(mode?.kind === 'create' ? mode.draft.preview : null);
  const [previewing, setPreviewing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);
  useEffect(() => { setForm(initial); setPreview(mode?.kind === 'create' ? mode.draft.preview : null); setError(null); }, [initial, mode]);

  // Addresses and pickup branches: the draft brings them; when editing they come from the account and the store's branches.
  const addresses = useQuery({ queryKey: ['addresses', user?.id], enabled: open && mode?.kind === 'edit' && !!user, queryFn: async () => (await get<{ data: Address[] }>('/me/addresses')).data });
  const addressOptions = mode?.kind === 'create' ? mode.draft.addresses.map((a) => ({ id: a.id, text: [a.label, a.line].filter(Boolean).join(' · ') }))
    : (addresses.data ?? []).map((a) => ({ id: a.id, text: [a.label, a.summary].filter(Boolean).join(' · ') }));
  const branchOptions = mode?.kind === 'create' ? mode.draft.pickup_branches : branches.filter((b) => b.pickup_enabled).map((b) => ({ id: b.id, name: b.name }));
  const originalNext = mode?.kind === 'edit' ? mode.plan.next_date : undefined;

  // Today's estimate follows every change (a short pause first, and only the latest answer counts).
  useEffect(() => {
    if (!open || !form || !form.items.length) return;
    const n = ++seq.current;
    setPreviewing(true);
    const timer = setTimeout(() => {
      fetchPreview(bodyOf(form)).then((p) => { if (n === seq.current) setPreview(p); }).catch(() => { /* the last estimate stays; saving says what is wrong */ })
        .finally(() => { if (n === seq.current) setPreviewing(false); });
    }, 450);
    return () => clearTimeout(timer);
  }, [open, form]);

  const set = (patch: Partial<RepeatForm>) => setForm((f) => (f ? { ...f, ...patch } : f));
  const choices = payChoices(preview);
  // A method the customer had that the checkout no longer offers: the first one offered is suggested instead (after the answer, never during render).
  const offered = choices.map((c) => c.code).join(',');
  useEffect(() => {
    const codes = offered ? offered.split(',') : [];
    if (codes.length && form && (!form.payment_method || !codes.includes(form.payment_method))) setForm((f) => (f ? { ...f, payment_method: codes[0] } : f));
  }, [offered, form?.payment_method]); // eslint-disable-line react-hooks/exhaustive-deps

  if (!mode || !form) return null;
  const problems = formProblems(form, tomorrowInQatar(), originalNext);
  const unavailable = new Set((preview?.unavailable ?? []).map((u) => u.variant_id));
  const dirty = JSON.stringify(form) !== JSON.stringify(initial);
  const dates = upcomingDates(form.start_date, form.frequency_weeks);
  const est = preview?.estimate;

  const submit = async () => {
    if (problems.length) { setError(t(problems[0])); return; }
    setError(null);
    try {
      const res = await save.mutateAsync({ id: mode.kind === 'edit' ? mode.plan.id : undefined, body: bodyOf(form, mode.kind === 'edit', originalNext) });
      toast.push(t(mode.kind === 'edit' ? 'repeat.saved' : 'repeat.created'));
      onSaved?.(res.data);
      onClose();
    } catch (e) {
      setError(repeatError(e, t('error.generic')));
    }
  };

  const freqLabel = (w: number) => { const [k, v] = frequencyKey(w); return t(k, v); };
  const windows: SlotWindow[] = cfg.windows.length ? cfg.windows : ['any', 'morning', 'afternoon', 'evening'];
  const percent = mode.kind === 'create' ? mode.draft.discount_percent : mode.plan.discount_percent;

  return (
    <SideDrawer open={open} onClose={onClose} size="md" dirty={dirty} title={t(mode.kind === 'edit' ? 'repeat.edit_title' : 'repeat.setup_title')}
      description={percent > 0 ? t('repeat.setup_text_saving', { p: num(percent) }) : t('repeat.setup_text')}
      footer={
        <div className="space-y-2">
          {error && <p role="alert" className="text-sm font-medium text-danger">{error}</p>}
          <Button block size="lg" loading={save.isPending} disabled={!!problems.length && !error} onClick={() => void submit()}>
            <Repeat2 size={18} />{t(mode.kind === 'edit' ? 'repeat.save' : 'repeat.start')}
          </Button>
        </div>
      }>
      <div className="space-y-7">
        {mode.kind === 'create' && mode.draft.skipped.length > 0 && (
          <Alert tone="info">{t('repeat.skipped_items', { names: mode.draft.skipped.map((s) => s.name).join(t('list.separator')) })}</Alert>
        )}

        <section aria-labelledby="ro-items">
          <h3 id="ro-items" className="eyebrow mb-3">{t('repeat.items')}</h3>
          <ul className="divide-y divide-line rounded-3xl border border-line">
            {form.items.map((it) => (
              <li key={it.variant_id} className="flex items-center gap-3 p-3">
                <div className="w-14 shrink-0"><Pic src={it.image_url} alt={it.name} ratio="1/1" className="rounded-2xl" /></div>
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium">{it.name}</p>
                  {it.variant_name && <p className="truncate text-xs text-muted">{it.variant_name}</p>}
                  {unavailable.has(it.variant_id) && <p className="mt-0.5 text-xs font-medium text-warning">{t('repeat.item_unavailable')}</p>}
                </div>
                <QtyStepper size="sm" value={it.quantity} max={99} onChange={(q) => set({ items: form.items.map((x) => (x.variant_id === it.variant_id ? { ...x, quantity: q } : x)) })} />
                <button type="button" aria-label={t('cart.remove')} disabled={form.items.length <= 1}
                  onClick={() => set({ items: form.items.filter((x) => x.variant_id !== it.variant_id) })}
                  className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-muted hover:text-danger disabled:opacity-30"><Trash2 size={16} /></button>
              </li>
            ))}
          </ul>
        </section>

        <section aria-labelledby="ro-freq">
          <h3 id="ro-freq" className="eyebrow mb-3">{t('repeat.how_often')}</h3>
          <div role="radiogroup" aria-labelledby="ro-freq" className="flex flex-wrap gap-2">
            {cfg.frequencies.map((w) => (
              <button key={w} type="button" role="radio" aria-checked={form.frequency_weeks === w} onClick={() => set({ frequency_weeks: w })}
                className={cx('min-h-11 rounded-full border px-4 text-sm font-medium transition-colors', form.frequency_weeks === w ? 'border-primary bg-primary text-bg' : 'border-line bg-paper hover:border-brass')}>{freqLabel(w)}</button>
            ))}
          </div>
        </section>

        <section aria-labelledby="ro-date">
          <h3 id="ro-date" className="eyebrow mb-3">{t(mode.kind === 'edit' ? 'repeat.next_date' : 'repeat.first_date')}</h3>
          <label className="flex min-h-12 items-center gap-3 rounded-2xl border border-line bg-paper px-4 focus-within:border-brass">
            <CalendarDays size={18} className="shrink-0 text-brass" aria-hidden />
            <span className="sr-only">{t('repeat.first_date')}</span>
            <input type="date" dir="ltr" className="min-h-11 flex-1 bg-transparent text-sm outline-none" value={form.start_date} min={tomorrowInQatar()} onChange={(e) => set({ start_date: e.target.value })} />
          </label>
          {dates.length > 0 && <p className="mt-2 text-xs text-muted">{t('repeat.then_on', { dates: dates.map((d) => day(d)).join(t('list.separator')) })}</p>}
          <p className="mt-1 text-xs text-muted">{t('repeat.when_note', { reminder: cfg.reminder_time, place: cfg.place_time })}</p>
        </section>

        <section aria-labelledby="ro-where" className="space-y-3">
          <h3 id="ro-where" className="eyebrow">{t('repeat.where')}</h3>
          {branchOptions.length > 0 && (
            <Segmented label={t('repeat.where')} value={form.fulfillment_type} onChange={(v) => set({ fulfillment_type: v, branch_id: v === 'pickup' ? (form.branch_id ?? branchOptions[0]?.id ?? null) : form.branch_id })}
              options={[{ value: 'delivery', label: t('repeat.delivery'), sub: t('repeat.delivery_sub') }, { value: 'pickup', label: t('repeat.pickup'), sub: t('repeat.pickup_sub') }]} />
          )}
          {form.fulfillment_type === 'delivery' ? (
            <>
              <Select label={t('repeat.address')} value={form.address_id ?? ''} onChange={(e) => set({ address_id: e.target.value || null })}>
                <option value="">{t('repeat.choose_address')}</option>
                {addressOptions.map((a) => <option key={a.id} value={a.id}>{a.text}</option>)}
              </Select>
              <div>
                <p className="mb-1.5 text-sm font-medium">{t('repeat.window')}</p>
                <div role="radiogroup" aria-label={t('repeat.window')} className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                  {windows.map((w) => (
                    <button key={w} type="button" role="radio" aria-checked={form.slot_window === w} onClick={() => set({ slot_window: w })}
                      className={cx('min-h-11 rounded-2xl border px-3 text-sm transition-colors', form.slot_window === w ? 'border-primary bg-paper font-semibold ring-1 ring-ink' : 'border-line bg-paper hover:border-brass')}>{t(`repeat.window.${w}`)}</button>
                  ))}
                </div>
              </div>
            </>
          ) : (
            <Select label={t('repeat.branch')} value={form.branch_id ?? ''} onChange={(e) => set({ branch_id: e.target.value || null })}>
              <option value="">{t('repeat.choose_branch')}</option>
              {branchOptions.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </Select>
          )}
        </section>

        <section aria-labelledby="ro-pay">
          <h3 id="ro-pay" className="eyebrow mb-3">{t('repeat.payment')}</h3>
          {!preview && previewing ? <Spinner /> : choices.length ? (
            <div role="radiogroup" aria-labelledby="ro-pay" className="space-y-2">
              {choices.map((m) => (
                <button key={m.code} type="button" role="radio" aria-checked={form.payment_method === m.code} onClick={() => set({ payment_method: m.code })}
                  className={cx('block w-full rounded-2xl border px-4 py-3 text-start transition-colors', form.payment_method === m.code ? 'border-primary bg-paper ring-1 ring-ink' : 'border-line bg-paper hover:border-brass')}>
                  <span className="block text-sm font-semibold">{t(`repeat.method.${m.code}`)}</span>
                  <span className="mt-0.5 block text-xs text-muted">{t(`repeat.method_note.${m.code}`)}</span>
                </button>
              ))}
            </div>
          ) : <p className="text-sm text-muted">{t('repeat.no_payment')}</p>}
        </section>

        <section aria-live="polite" className={cx('rounded-3xl bg-sand/60 p-5 transition-opacity', previewing && 'opacity-60')}>
          <h3 className="eyebrow mb-3">{t('repeat.estimate')}</h3>
          {est ? (
            <dl className="space-y-2 text-sm">
              <div className="flex justify-between"><dt className="text-muted">{t('cart.subtotal')}</dt><dd className="tabular-nums">{est.subtotal.formatted}</dd></div>
              {Number(est.repeat_saving.amount) > 0 && <div className="flex justify-between text-success"><dt>{t('repeat.saving_line', { p: num(est.discount_percent) })}</dt><dd className="tabular-nums">− {est.repeat_saving.formatted}</dd></div>}
              {Number(est.other_discounts.amount) > 0 && <div className="flex justify-between text-success"><dt>{t('repeat.other_savings')}</dt><dd className="tabular-nums">− {est.other_discounts.formatted}</dd></div>}
              <div className="flex justify-between"><dt className="text-muted">{t('repeat.delivery_fee')}</dt><dd className="tabular-nums">{Number(est.delivery_fee.amount) > 0 ? est.delivery_fee.formatted : t('repeat.free')}</dd></div>
              <div className="flex justify-between border-t border-line pt-2 text-base font-semibold"><dt>{t('repeat.each_order')}</dt><dd className="tabular-nums">{est.total.formatted}</dd></div>
            </dl>
          ) : <Spinner />}
          <p className="mt-3 text-xs text-muted">{t('repeat.prices_note')}</p>
        </section>
      </div>
    </SideDrawer>
  );
}

/**
 * "Repeat this order" / "Make it a repeat order": fetches the filled-in sheet from the server and opens it. Shown only while the owner has the
 * feature on; a guest is asked to sign in first. After saving, the customer lands on their repeat orders.
 */
export function RepeatOrderButton({ source, label, variant = 'outline', block, size, className }: {
  source: DraftSource; label?: string; variant?: 'outline' | 'ghost' | 'primary'; block?: boolean; size?: 'sm' | 'md' | 'lg'; className?: string;
}) {
  const { t } = useI18n();
  const cfg = useRepeatConfig();
  const { user } = useAuth();
  const authModal = useAuthModal();
  const toast = useToast();
  const nav = useNavigate();
  const [mode, setMode] = useState<Mode | null>(null);
  const [loading, setLoading] = useState(false);
  if (!cfg.enabled) return null;
  const start = async () => {
    if (!user) { authModal.open({ onDone: () => void start() }); return; }
    setLoading(true);
    try { setMode({ kind: 'create', draft: await fetchDraft(source) }); } catch (e) { toast.push(repeatError(e, t('error.generic')), 'error'); } finally { setLoading(false); }
  };
  return (
    <>
      <Button variant={variant} block={block} size={size} className={className} loading={loading} onClick={() => void start()}>
        <Repeat2 size={16} />{label ?? t('repeat.repeat_this')}
      </Button>
      <RepeatOrderSheet open={!!mode} mode={mode} onClose={() => setMode(null)} onSaved={() => nav('/account/repeat-orders')} />
    </>
  );
}
