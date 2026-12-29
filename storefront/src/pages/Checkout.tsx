import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, Banknote, Building2, Check, CalendarX2, CreditCard, Gift, Landmark, Lock, MapPin, Plus, RefreshCw, Sparkles, Store, Tag, Truck } from 'lucide-react';
import { ApiError, get, post, uuid } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useBranch } from '../lib/branch';
import { useCart } from '../lib/cart';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useDocTitle } from '../lib/hooks';
import { cx, latinDigits, money } from '../lib/format';
import { deliveryFeeLine, extraDelivery } from '../lib/deliveryFee';
import { altPhoneAsked, altPhoneReady, altPhoneRequest, altPhoneStatus, nationalDigits } from '../lib/altPhone';
import { useAltPhoneEnabled } from '../lib/appConfig';
import { decideSlot, hasFreePlace, isSlotBookable, slotRangeFrom, slotUnavailableReason } from '../lib/slotPick';
import type { Address, Branch, OrderDetail, PaymentAction, Quote, SlotDay } from '../lib/types';
import type { FawranInfo } from '../lib/fawran';
import { useAuthModal } from '../components/AuthModal';
import { Alert, Button, Checkbox, EmptyState, Input, Pic, Segmented, Skeleton, Spinner, Textarea } from '../components/ui';
import { AddressWindow } from '../components/windows';
import { DeliveryFeeRow, ExtraDeliveryRow } from '../components/DeliveryFeeRow';
import { DealLineNote } from '../components/DealBits';
import { PromiseNote } from '../components/PromiseNote';
import { NoPaymentPanel } from '../components/NoPayment';
import { WhatsAppCheckoutOffer } from '../components/WhatsAppUpdates';
import { nothingToPayWith, payReason } from '../lib/payReasons';
import { walletAtCheckout } from '../lib/wallet';
import { WalletRows, WalletToggle } from '../components/WalletBits';
import { dealSavingsSplit, isDealChanged, minusDeal, positiveMoney, quoteFromDealChanged, quoteLineText, readQuoteDeal } from '../lib/deals';
import { CompanyChoice, CompanyLineTotal, onAccountText, useCompanyCheckout } from '../components/CompanyCheckout';

type Method = 'sadad' | 'cod' | 'pay_at_pickup' | 'fawran' | 'on_account';
/** The ways to pay this page can draw. A code from a newer server is left out rather than shown without words. */
const METHODS: readonly string[] = ['sadad', 'cod', 'pay_at_pickup', 'fawran', 'on_account'];
const knownMethod = (m: { code: string }) => METHODS.includes(m.code);

function Step({ n, title, done, children }: { n: number; title: string; done?: boolean; children: React.ReactNode }) {
  return (
    <section className="rounded-[28px] border border-line bg-paper p-5 sm:p-7">
      <h2 className="mb-5 flex items-center gap-3 text-[26px]">
        <span className={cx('flex h-8 w-8 shrink-0 items-center justify-center rounded-full font-sans text-sm font-semibold tabular-nums', done ? 'bg-success text-white' : 'bg-primary text-bg')}>{done ? <Check size={16} /> : n}</span>{title}
      </h2>
      {children}
    </section>
  );
}

interface PickMeta { /** Chosen by the page as the earliest bookable time (not by the customer). */ auto?: boolean; /** The time that was chosen can no longer be booked: this one replaces it. */ replaced?: boolean }

/**
 * The time step. Once the times load, the earliest one that can still be booked is chosen for the customer (the rule is in lib/slotPick.ts, the same as the app):
 * a time the customer picked is never replaced by an earlier one; a time that fills up or passes its cutoff while the page is open is replaced, and the page says so.
 */
function Slots({ branchId, kind, value, date, auto, replaced, onPick, required, onSwitch, earliest }: { branchId: string; kind: 'delivery' | 'pickup'; value: string | null; date: string | null; auto: boolean; replaced: boolean; onPick: (id: string | null, date: string | null, meta?: PickMeta) => void; required: boolean; onSwitch?: () => void; /** The first day these items can be scheduled on (their lead time): earlier days are not offered. */ earliest?: string | null }) {
  const { t, date: fmt } = useI18n();
  // The business day is Qatar's, whatever the browser's clock or zone says. Looked at again every half minute: a time can pass its cutoff while the page stays open.
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => { const id = window.setInterval(() => setNow(Date.now()), 30_000); return () => window.clearInterval(id); }, []);
  // Items that need more days (made to order, assembly) start the list later; the server never offers more than 30 days ahead.
  const { from, to } = slotRangeFrom(now, earliest);
  const days = useQuery({ queryKey: ['slots', kind, branchId, from], enabled: from <= to, queryFn: async () => (await get<{ data: SlotDay[] }>(`/branches/${branchId}/${kind}-slots`, { from, to })).data });
  const list = useMemo(() => (days.data ?? []).filter((d) => d.slots.length > 0), [days.data]);
  const [day, setDay] = useState<string | null>(date);
  useEffect(() => { if (date) setDay(date); }, [date]);

  // Keep the selection right for what is free now.
  useEffect(() => {
    if (!days.data) return;
    const d = decideSlot({ days: list, from, to, selectedId: value, selectedDate: date, nowMs: now });
    if (d.plan === 'choose' && d.choice) onPick(d.choice.slot.id, d.choice.date, { auto: true, replaced: d.replacedStale });
    else if (d.plan === 'none' && value) onPick(null, null, { replaced: d.replacedStale });
    // onPick is a fresh function on every render of the page; the selection and the data are what matter.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [days.data, list, from, to, value, date, now]);

  if (days.isLoading) return <Skeleton className="h-28" />;
  const open = list.filter((d) => d.slots.some(hasFreePlace));
  if (!list.length && !required) return <Alert tone="info">{t('checkout.no_slots')}</Alert>;
  if (!open.length) {
    return (
      <div className="rounded-2xl border border-line bg-brass-tint/50 p-5" data-testid="slots-empty">
        <p className="flex items-center gap-2 font-semibold" role="status"><CalendarX2 size={18} className="text-brass-deep" />{t(kind === 'delivery' ? 'checkout.slots_empty_delivery' : 'checkout.slots_empty_pickup')}</p>
        <p className="mt-1.5 text-sm text-ink-soft">{t(kind === 'delivery' ? 'checkout.slots_empty_delivery_text' : 'checkout.slots_empty_pickup_text')}</p>
        <div className="mt-4 flex flex-wrap gap-2.5">
          <Button type="button" variant="outline" onClick={() => void days.refetch()} loading={days.isFetching}><RefreshCw size={16} />{t('checkout.slots_check_again')}</Button>
          {onSwitch && <Button type="button" variant="brass" onClick={onSwitch}>{t(kind === 'delivery' ? 'checkout.slots_switch_pickup' : 'checkout.slots_switch_delivery')}</Button>}
        </div>
      </div>
    );
  }
  const current = open.find((d) => d.date === day) ?? list.find((d) => d.date === day) ?? open[0];
  return (
    <div>
      {value && replaced && <p className="mb-3 text-sm font-medium text-warning" role="status" data-testid="slot-replaced">{t('checkout.slot_replaced')}</p>}
      {!value && replaced && <p className="mb-3 text-sm font-medium text-danger" role="alert">{t('checkout.slot_unavailable')}</p>}
      {value && auto && !replaced && <p className="mb-3 flex items-start gap-2 text-sm text-ink-soft" data-testid="slot-auto-hint"><Sparkles size={15} className="mt-0.5 shrink-0 text-brass-deep" aria-hidden="true" />{t('checkout.slot_auto_hint')}</p>}
      <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-2" role="tablist" aria-label={t('checkout.pick_day')}>
        {list.map((d) => {
          const dt = new Date(`${d.date}T12:00:00`);
          const on = current.date === d.date;
          const free = d.slots.some(hasFreePlace);
          return (
            <button key={d.date} role="tab" aria-selected={on} onClick={() => setDay(d.date)} className={cx('flex w-[74px] shrink-0 flex-col items-center rounded-2xl border py-3 transition-colors', on ? 'border-primary bg-primary text-on-primary shadow-soft' : 'border-ink/25 bg-paper text-ink hover:border-primary', !on && !free && 'opacity-50')}>
              <span className="text-[11px] uppercase tracking-wider opacity-80">{fmt(dt, { weekday: 'short' })}</span>
              <span className="font-display text-3xl leading-none">{dt.getDate()}</span>
              <span className="text-[11px] opacity-80">{fmt(dt, { month: 'short' })}</span>
            </button>
          );
        })}
      </div>
      <div className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3" role="radiogroup" aria-label={t('checkout.pick_time')}>
        {current.slots.map((s) => {
          // The same time slot repeats every week: the date must match too.
          const on = value === s.id && date === current.date;
          const bookable = isSlotBookable(s, current.date, now);
          // "Fully booked" only for a time that is really full: a time that has gone by says so, and so does a closed branch.
          const why = bookable ? null : (slotUnavailableReason(s, current.date, now) ?? 'past');
          const note = why === 'past' ? t('checkout.slot_past') : why === 'closed' ? t('checkout.slot_closed') : why === 'full' ? t('checkout.slot_full') : t('checkout.slot_left', { n: s.available });
          return (
            <button key={s.id} role="radio" aria-checked={on} disabled={!bookable} onClick={() => onPick(s.id, current.date)} className={cx('relative rounded-2xl border px-3 py-3 text-center text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-50', on ? 'border-primary bg-primary text-on-primary shadow-soft' : 'border-ink/25 bg-paper text-ink hover:border-primary', !hasFreePlace(s) && 'line-through')}>
              {on && <Check size={14} className="absolute end-2 top-2" aria-hidden="true" />}
              <span className="block font-semibold tabular-nums" dir="ltr">{s.starts_at} – {s.ends_at}</span>
              <span className={cx('text-[11px]', on ? 'text-on-primary-soft' : 'text-ink-soft')}>{note}</span>
              {on && auto && <span className="mt-0.5 flex items-center justify-center gap-1 text-[11px] font-medium text-on-primary-soft" data-testid="slot-earliest-badge"><Sparkles size={11} aria-hidden="true" />{t('checkout.slot_earliest')}</span>}
            </button>
          );
        })}
      </div>
    </div>
  );
}

export default function Checkout() {
  const { t, dir, locale } = useI18n();
  const Back = dir === 'rtl' ? ArrowRight : ArrowLeft;
  const { user, loading: authLoading } = useAuth();
  const authModal = useAuthModal();
  const cart = useCart();
  const { branches, branchId: pref } = useBranch();
  const nav = useNavigate();
  const qc = useQueryClient();
  const toast = useToast();
  useDocTitle(t('checkout.title'));

  const [ful, setFul] = useState<'delivery' | 'pickup'>('delivery');
  const [addressId, setAddressId] = useState<string | null>(null);
  const [pickBranch, setPickBranch] = useState<string | null>(pref);
  const [slotId, setSlotId] = useState<string | null>(null);
  const [slotDate, setSlotDate] = useState<string | null>(null);
  // The time was chosen by the page as the earliest available (not by the customer), and the time that was chosen before it became unavailable.
  const [slotAuto, setSlotAuto] = useState(false);
  const [slotReplaced, setSlotReplaced] = useState(false);
  // How often the page chose a time since the customer (or a new address, showroom or way of receiving) last decided: a server that keeps refusing the earliest time can never make the page loop.
  const autoPicks = useRef(0);
  // The second number for the driver: starts from the one saved on the profile; otherwise typed, or "I don't have another number".
  // The dashboard switch "Ask for an alternative phone number": off removes the question and nothing about it is sent.
  const altOn = useAltPhoneEnabled();
  const [alt, setAlt] = useState({ text: '', none: false });
  const [altTouched, setAltTouched] = useState(false);
  const [altBlurred, setAltBlurred] = useState(false);
  const [method, setMethod] = useState<Method | null>(null);
  const [coupon, setCoupon] = useState('');
  const [couponApplied, setCouponApplied] = useState('');
  const [points, setPoints] = useState(0);
  // "Use my Al Bahar wallet balance" (docs/api/WALLET.md): off until the customer turns it on.
  const [payWallet, setPayWallet] = useState(false);
  const [notes, setNotes] = useState('');
  const [newAddr, setNewAddr] = useState(false);
  const [err, setErr] = useState('');
  // A deal changed between the quote and the order (409 deal_changed): the new total is shown and the customer confirms again. Never placed on its own.
  const [dealChanged, setDealChanged] = useState(false);
  const idem = useRef(uuid());
  // Taken the instant the button is pressed (the mutation's own "pending" state arrives a moment later, and a fast double press fits in between).
  // Given back only when the order did not go through; after an accepted order the page is leaving.
  const placing = useRef(false);

  const addresses = useQuery({ queryKey: ['addresses', user?.id], enabled: !!user, queryFn: async () => (await get<{ data: Address[] }>('/me/addresses')).data });
  useEffect(() => { if (!addressId && addresses.data?.length) setAddressId((addresses.data.find((a) => a.is_default) ?? addresses.data[0]).id); }, [addresses.data, addressId]);

  const pickupBranches = branches.filter((b) => b.pickup_enabled);
  useEffect(() => { if (ful === 'pickup' && !pickBranch && pickupBranches[0]) setPickBranch(pickupBranches[0].id); }, [ful, pickBranch, pickupBranches]);
  const deliveryBranches = branches.filter((b) => b.delivery_enabled);
  const anyDelivery = deliveryBranches.length > 0;
  const anyPickup = pickupBranches.length > 0;
  useEffect(() => { if (!anyDelivery && anyPickup) setFul('pickup'); }, [anyDelivery, anyPickup]);

  const ready = ful === 'delivery' ? !!addressId : !!pickBranch;
  // Personal, or for the customer's company (its prices, the PO number on the invoice, and paying on account when allowed).
  const company = useCompanyCheckout();
  const options = useMemo(() => ({
    fulfillment_type: ful,
    address_id: ful === 'delivery' ? addressId : undefined,
    branch_id: ful === 'pickup' ? pickBranch : undefined,
    ...(ful === 'delivery' ? { delivery_slot_id: slotId || undefined, delivery_date: slotDate || undefined } : { pickup_slot_id: slotId || undefined, pickup_date: slotDate || undefined }),
    payment_method: method || undefined, coupon_code: couponApplied || undefined, loyalty_points: points || undefined, use_wallet: payWallet || undefined, ...company.fields,
  }), [ful, addressId, pickBranch, slotId, slotDate, method, couponApplied, points, payWallet, company.fields.for_company, company.fields.po_number]);

  const quote = useQuery({
    // The server prices its own copy of the bag: ask only once every change made in the cart panel has reached it (a quantity changed while this page is open).
    queryKey: ['quote', options, cart.count], enabled: !!user && !cart.empty && ready && !cart.adding, placeholderData: (p) => p,
    queryFn: async () => (await post<{ data: Quote }>('/checkout/quote', options)).data,
    retry: false,
  });
  const q = quote.data;
  const quoteErr = quote.error instanceof ApiError ? quote.error : null;

  // A new quote means a new order intent: a fresh idempotency key, and an error about the earlier attempt is no longer true.
  useEffect(() => { idem.current = uuid(); setErr(''); }, [q?.quote_hash]);
  // The bag changed (a different quantity or item): the note about the deal that changed is old news.
  useEffect(() => { setDealChanged(false); }, [cart.count]);
  // A new address, showroom or way of receiving has its own times: forget the old one (the earliest of the new ones is chosen when they load).
  useEffect(() => { setSlotId(null); setSlotDate(null); setSlotAuto(false); setSlotReplaced(false); autoPicks.current = 0; }, [ful, addressId, pickBranch]);
  const pickSlot = (id: string | null, d: string | null, meta?: PickMeta) => {
    if (meta?.auto) { if (autoPicks.current >= 4) return; autoPicks.current += 1; } else if (id) autoPicks.current = 0;
    setSlotId(id); setSlotDate(d); setSlotAuto(!!meta?.auto && !!id); setSlotReplaced(!!meta?.replaced);
  };
  // Back from the payment page can bring this page back from the browser's memory exactly as it was left (a spinning button, an emptied bag): start it fresh.
  useEffect(() => {
    const back = (e: PageTransitionEvent) => { if (e.persisted) window.location.reload(); };
    window.addEventListener('pageshow', back);
    return () => window.removeEventListener('pageshow', back);
  }, []);
  // The saved number starts the field, once, as long as the customer has not typed.
  useEffect(() => { if (user && !altTouched) setAlt({ text: nationalDigits(user.alternate_phone), none: false }); }, [user, altTouched]);
  const altStatus = altPhoneStatus(alt.text, alt.none, user?.phone);
  const altAsked = altPhoneAsked(altOn, ful);
  const altOk = altPhoneReady(altAsked, altStatus);
  const altDigits = latinDigits(alt.text).replace(/\D/g, '');
  // Never a surprise: a half-typed number is not an error until they leave the field or have typed a whole number.
  const altError = altStatus === 'same' ? t('checkout.alt_same') : altStatus === 'invalid' && (altBlurred || altDigits.length >= 8) ? t('checkout.alt_invalid') : undefined;
  // The server says the chosen time is not available (full, or its cutoff passed): drop it and look at what is free again; the earliest free one is chosen next.
  useEffect(() => {
    if (!q || quote.isPlaceholderData || !slotId || !q.errors?.some((e) => e.code === 'slot_unavailable')) return;
    setSlotId(null); setSlotDate(null); setSlotAuto(false); setSlotReplaced(true);
    void qc.invalidateQueries({ queryKey: ['slots'] });
  }, [q, quote.isPlaceholderData, slotId, qc]);
  // Pick the first available payment method.
  useEffect(() => {
    if (!q) return;
    const avail = q.payment_methods.filter((m) => m.available && knownMethod(m)).map((m) => m.code);
    if (!method || !avail.includes(method)) setMethod((avail[0] as Method) ?? null);
  }, [q, method]);

  // A smaller basket can lower the redeemable maximum below what was already chosen.
  const maxPoints = q?.loyalty.max_redeemable_points;
  useEffect(() => { if (maxPoints !== undefined && points > maxPoints) setPoints(maxPoints); }, [maxPoints, points]);

  const slotBranch = q?.fulfillments[0]?.branch.id ?? (ful === 'pickup' ? pickBranch : null);
  const slotRequired = !!q?.fulfillments[0]?.slot_required;
  const showSlots = ready && !!slotBranch;

  const place = useMutation({
    mutationFn: async () => (await post<{ data: { order: OrderDetail; payment: PaymentAction; fawran?: FawranInfo | null } }>('/checkout/orders', { ...options, ...altPhoneRequest(altAsked, alt.text, alt.none, user?.phone), quote_hash: q!.quote_hash, customer_notes: notes.trim() || undefined, payment_method: method }, { 'Idempotency-Key': idem.current })).data,
    onSuccess: async (r) => {
      await qc.invalidateQueries({ queryKey: ['cart'] });
      if (r.payment.action === 'redirect' && r.payment.redirect_url) {
        try { localStorage.setItem('albahar.web_checkout', '1'); } catch { /* ignore */ }
        window.location.assign(r.payment.redirect_url);
        return;
      }
      // Fawran bank transfer: no page to go to; the order page shows where to send the money. The order that came back is shown at once
      // (with its `fawran` block, wherever the server put it) so the details are there without waiting for a second request.
      if (r.payment?.action === 'fawran_transfer' || r.order?.payment_method === 'fawran') {
        const fawran = r.order.fawran ?? r.payment?.fawran ?? r.fawran ?? null;
        if (Array.isArray(r.order.items) && Array.isArray(r.order.fulfillments) && r.order.totals) qc.setQueryData(['order', r.order.id], { ...r.order, fawran });
      }
      nav(`/orders/${r.order.id}?placed=1`, { replace: true });
    },
    onError: (e) => {
      // The server sends the fresh quote with the error: it replaces the one on screen at once (else it is asked for again).
      if (isDealChanged(e)) {
        const fresh = quoteFromDealChanged(e);
        if (fresh) qc.setQueryData(['quote', options, cart.count], fresh); else void quote.refetch();
        setDealChanged(true);
        return;
      }
      if (e instanceof ApiError && e.code === 'quote_changed') { toast.push(t('checkout.quote_changed'), 'info'); void quote.refetch(); return; }
      // Someone took the time meanwhile: the earliest free one is chosen again from fresh lists.
      if (e instanceof ApiError && e.code === 'slot_unavailable') { setSlotId(null); setSlotDate(null); setSlotAuto(false); setSlotReplaced(true); void qc.invalidateQueries({ queryKey: ['slots'] }); void quote.refetch(); return; }
      setErr(e instanceof ApiError ? e.message : t('error.generic'));
    },
    onSettled: (_r, e) => { if (e) placing.current = false; },
  });

  if (authLoading) return <div className="wrap py-16"><Spinner /></div>;
  if (!user) {
    return <div className="wrap py-16"><EmptyState heading="h1" icon={<Lock size={28} />} title={t('checkout.signin_title')} text={t('checkout.signin_text')} action={<Button size="lg" onClick={() => authModal.open({ reason: t('auth.reason_checkout') })}>{t('auth.sign_in')}</Button>} /></div>;
  }
  if (!cart.loading && cart.empty && !place.isPending && !place.isSuccess) {
    return <div className="wrap py-16"><EmptyState heading="h1" title={t('cart.empty')} text={t('cart.empty_text')} action={<Button size="lg" onClick={() => nav('/shop')}>{t('cart.continue')}</Button>} /></div>;
  }

  const methodMeta: Record<Method, { icon: React.ReactNode; title: string; text: string }> = {
    sadad: { icon: <CreditCard size={22} />, title: t('pay.sadad'), text: t('pay.sadad_text') },
    cod: { icon: <Banknote size={22} />, title: t('pay.cod'), text: t('pay.cod_text') },
    pay_at_pickup: { icon: <Store size={22} />, title: t('pay.pickup'), text: t('pay.pickup_text') },
    fawran: { icon: <Landmark size={22} />, title: t('pay.fawran'), text: t('pay.fawran_text') },
    on_account: { icon: <Building2 size={22} />, title: t('pay.on_account'), text: onAccountText(q?.payment_methods.find((m) => m.code === 'on_account'), t) },
  };
  const grand = q?.totals.grand_total.formatted;
  // The wallet pays first: the button and the summary say what is left to pay (and nothing is, when it covers everything).
  const wallet = walletAtCheckout(q);
  // Why a way to pay is missing, in a kind sentence with the numbers (for example cash on delivery's limit next to this basket's total).
  // A limit sent as a bare amount (Fawran's `limits` may be) has no `formatted`: it is written in the store's money format.
  const payText = (m: Quote['payment_methods'][number]) => { const r = payReason(m, q?.totals.grand_total, (v) => v.formatted || money(parseFloat(v.amount), v.currency, locale)); return t(r.key, r.vars); };
  // No way to pay at all: never a dead end. A showroom where the customer can collect and pay there, that showroom's phone, or the basket sent to the family.
  const noPay = nothingToPayWith(q?.payment_methods);
  const payPickup = branches.find((b) => b.pickup_enabled && b.pay_at_pickup_enabled && !(ful === 'pickup' && b.id === pickBranch));
  const contactBranch = branches.find((b) => b.id === (ful === 'pickup' ? pickBranch : q?.fulfillments[0]?.branch.id) && b.phone) ?? branches.find((b) => b.id === pref && b.phone) ?? branches.find((b) => b.phone) ?? null;
  const feeLine = deliveryFeeLine(q, (v, cur) => money(v, cur, locale));
  // The deal part of the discount is its own row ("Deal savings"), so it is not counted twice.
  const dealSplit = dealSavingsSplit(q, (v, cur) => money(v, cur, locale));
  // Kits save inside the discount too: their own row ("Kits"), so the rest of the discount is what a coupon or a promotion took off.
  const kitSave = positiveMoney((q?.totals as { kit_savings?: unknown } | undefined)?.kit_savings);
  const discountRow = minusDeal(minusDeal(feeLine.discount, dealSplit, (v, cur) => money(v, cur, locale)), { deal: kitSave, inDiscount: true }, (v, cur) => money(v, cur, locale));
  const quoteErrors = (q?.errors ?? []).filter((e) => e.code !== 'slot_required' && e.code !== 'slot_unavailable');
  const extra = extraDelivery(q, (v, cur) => money(v, cur, locale));
  // Never twice: not while an order is on its way, nor after it was accepted (the page is then leaving for the payment page or the order). Not while a bag change is still travelling to the server.
  const canPlace = !!q && !!method && !place.isPending && !place.isSuccess && !cart.adding && !quote.isPlaceholderData && (!slotRequired || !!slotId) && altOk && q.can_place_order !== false && !quote.isFetching && !quoteErr && !company.pending;
  // Why the button waits, in plain words: shown before it is ever pressed.
  const holdReason = !q || quote.isFetching ? null : noPay ? t('pay.none.hold') : !altOk ? (altStatus === 'invalid' ? t('checkout.alt_invalid') : altStatus === 'same' ? t('checkout.alt_same') : t('checkout.alt_required_hint')) : slotRequired && !slotId ? t('checkout.slot_required') : null;

  return (
    <div className="wrap py-8 md:py-12">
      <Link to="/cart" className="mb-4 inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-ink-soft hover:text-ink"><Back size={16} />{t('checkout.back')}</Link>
      <h1 className="text-[clamp(38px,5vw,60px)] leading-none">{t('checkout.title')}</h1>
      <p className="mt-2 flex items-center gap-2 text-sm text-muted"><Lock size={14} className="text-success" />{t('checkout.secure')}</p>

      <div className="mt-10 grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,1fr)_400px]">
        <div className="space-y-6">
          <CompanyChoice c={company} quote={q} />
          <Step n={1} title={t('checkout.how')} done={ready}>
            <Segmented label={t('checkout.how')} value={ful} onChange={setFul} options={[
              { value: 'delivery', label: t('checkout.delivery'), sub: t('checkout.delivery_sub'), disabled: !anyDelivery },
              { value: 'pickup', label: t('checkout.pickup'), sub: t('checkout.pickup_sub'), disabled: !anyPickup },
            ]} />

            {ful === 'delivery' ? (
              <div className="mt-6">
                <div className="mb-3 flex items-center justify-between"><h3 className="flex items-center gap-2 text-lg"><MapPin size={18} className="text-brass" />{t('checkout.address')}</h3>
                  <button type="button" onClick={() => setNewAddr(true)} className="-my-3 flex min-h-11 items-center gap-1 text-sm font-medium text-brass-deep hover:underline"><Plus size={15} />{t('address.add')}</button></div>
                {addresses.isLoading ? <Skeleton className="h-24" /> : addresses.data?.length ? (
                  <div role="radiogroup" aria-label={t('checkout.address')} className="grid gap-3 sm:grid-cols-2">
                    {addresses.data.map((a) => (
                      <button key={a.id} role="radio" aria-checked={addressId === a.id} onClick={() => setAddressId(a.id)} className={cx('rounded-2xl border p-4 text-start transition-colors', addressId === a.id ? 'border-primary bg-bg ring-1 ring-ink' : 'border-line bg-bg hover:border-brass')}>
                        <span className="flex items-center justify-between"><b className="text-sm">{a.label || a.recipient_name}</b>{a.is_default && <span className="text-[11px] text-brass-deep">{t('address.default')}</span>}</span>
                        <span className="mt-1 block text-[13px] text-muted">{a.summary}{a.area ? `, ${a.area}` : ''}</span>
                        <span className="block text-[13px] text-muted">{a.recipient_name} · <bdi>{a.recipient_phone}</bdi></span>
                      </button>
                    ))}
                  </div>
                ) : addresses.isError ? (
                  <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/8 p-4 text-sm text-danger" role="alert">{t('error.generic')}<Button size="sm" variant="outline" onClick={() => void addresses.refetch()}>{t('action.retry')}</Button></div>
                ) : <button type="button" onClick={() => setNewAddr(true)} className="w-full rounded-2xl border border-dashed border-brass bg-brass-tint/50 p-6 text-center text-sm font-medium text-brass-deep">{t('address.add_first')}</button>}

                {/* A second number for the driver, in case the main one is not answered: type one, or say there is none. */}
                {altOn && <div className="mt-6" data-testid="alt-phone">
                  <Input label={t('checkout.alt_label')} type="tel" inputMode="tel" autoComplete="tel-national" prefix="+974" placeholder="5522 0011" maxLength={20}
                    value={alt.text} onChange={(e) => { setAltTouched(true); setAlt({ text: e.target.value, none: false }); if (!e.target.value.trim()) setAltBlurred(false); }} onBlur={() => { if (alt.text.trim()) setAltBlurred(true); }}
                    error={altError} hint={altStatus === 'valid' ? t('checkout.alt_saved_note') : t('checkout.alt_help')} />
                  <div className="mt-3"><Checkbox checked={alt.none} onChange={(v) => { setAltTouched(true); setAltBlurred(false); setAlt({ text: '', none: v }); }}>{t('checkout.alt_none')}</Checkbox></div>
                </div>}
              </div>
            ) : (
              <div className="mt-6">
                <h3 className="mb-3 flex items-center gap-2 text-lg"><Store size={18} className="text-brass" />{t('checkout.pickup_from')}</h3>
                <div role="radiogroup" aria-label={t('checkout.pickup_from')} className="grid gap-3 sm:grid-cols-2">
                  {pickupBranches.map((b: Branch) => (
                    <button key={b.id} role="radio" aria-checked={pickBranch === b.id} onClick={() => setPickBranch(b.id)} className={cx('rounded-2xl border p-4 text-start transition-colors', pickBranch === b.id ? 'border-primary bg-bg ring-1 ring-ink' : 'border-line bg-bg hover:border-brass')}>
                      <span className="flex items-center justify-between gap-2"><b className="text-sm">{b.name}</b><span className={cx('text-[11px] font-semibold', b.opening.is_open ? 'text-success' : 'text-muted')}>{b.opening.is_open ? t('branch.open') : t('branch.closed')}</span></span>
                      <span className="text-[13px] text-muted">{b.area}{b.address ? ` · ${b.address}` : ''}</span>
                    </button>
                  ))}
                </div>
              </div>
            )}
          </Step>

          {showSlots && (
            <Step n={2} title={ful === 'delivery' ? t('checkout.when_delivery') : t('checkout.when_pickup')} done={!!slotId || !slotRequired}>
              <Slots key={`${ful}-${slotBranch}`} branchId={slotBranch} kind={ful} value={slotId} date={slotDate} auto={slotAuto} replaced={slotReplaced} required={slotRequired} onPick={pickSlot} earliest={q?.fulfillments[0]?.earliest_date}
                onSwitch={ful === 'delivery' ? (anyPickup ? () => setFul('pickup') : undefined) : (anyDelivery ? () => setFul('delivery') : undefined)} />
              {slotRequired && !slotId && <p className="mt-3 text-sm font-medium text-warning">{t('checkout.slot_required')}</p>}
            </Step>
          )}

          <Step n={showSlots ? 3 : 2} title={t('checkout.pay')} done={!!method}>
            {!q ? <p className="text-sm text-muted">{t('checkout.pay_after')}</p> : (<>
              <WalletToggle q={q} on={payWallet} onChange={setPayWallet} />
              <div role="radiogroup" aria-label={t('checkout.pay')} className="space-y-3">
                {q.payment_methods.filter(knownMethod).map((m) => {
                  const meta = methodMeta[m.code]; const on = method === m.code;
                  return (
                    <button key={m.code} role="radio" aria-checked={on} disabled={!m.available} onClick={() => setMethod(m.code)} className={cx('flex w-full items-start gap-4 rounded-2xl border p-4 text-start transition-colors disabled:cursor-not-allowed disabled:opacity-50', on ? 'border-primary bg-bg ring-1 ring-ink' : 'border-line bg-bg hover:border-brass')}>
                      <span className="mt-0.5 text-brass">{meta.icon}</span>
                      <span className="flex-1"><b className="block text-sm">{meta.title}</b><span className="text-[13px] text-muted">{m.available ? meta.text : payText(m)}</span></span>
                      <span className={cx('mt-1 flex h-5 w-5 items-center justify-center rounded-full border', on ? 'border-primary bg-primary text-bg' : 'border-line')}>{on && <Check size={12} />}</span>
                    </button>
                  );
                })}
                {noPay && <NoPaymentPanel pickup={payPickup ? { name: payPickup.name, onChoose: () => { setFul('pickup'); setPickBranch(payPickup.id); } } : null} phone={contactBranch?.phone ?? null}
                  lines={cart.lines.map((l) => ({ name: l.name, variantName: l.variantName, qty: l.qty, slug: l.slug }))} total={grand ?? null} />}
              </div>
            </>)}
          </Step>

          <Step n={showSlots ? 4 : 3} title={t('checkout.extras')}>
            <form className="flex items-end gap-3" onSubmit={(e) => { e.preventDefault(); setCouponApplied(coupon.trim()); }}>
              <Input className="flex-1" label={t('checkout.coupon')} value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase().replace(/\s/g, ''))} maxLength={48} autoComplete="off" autoCapitalize="characters" spellCheck={false} prefix={<Tag size={15} />} />
              <Button type="submit" variant="outline" disabled={!coupon.trim() || coupon.trim() === couponApplied}>{t('action.apply')}</Button>
            </form>
            {couponApplied && (
              <p className="mt-2 flex flex-wrap items-center gap-x-3 text-sm">
                {q && !q.discounts.length && !quote.isFetching && !q.warnings?.length ? <span className="text-warning">{t('checkout.coupon_none')}</span> : <span className="text-muted"><bdi>{couponApplied}</bdi></span>}
                <button type="button" onClick={() => { setCoupon(''); setCouponApplied(''); }} className="font-medium text-brass-deep underline-offset-2 hover:underline">{t('checkout.coupon_remove')}</button>
              </p>
            )}
            {q && q.loyalty.balance > 0 && (
              <div className="mt-6 rounded-2xl bg-brass-tint/60 p-4">
                <div className="flex items-center justify-between text-sm"><span className="flex items-center gap-2 font-semibold"><Gift size={16} className="text-brass-deep" />{t('checkout.points', { n: q.loyalty.balance })}</span>
                  <span className="tabular-nums text-brass-deep">{points} {t('checkout.pts')}</span></div>
                <input type="range" min={0} max={q.loyalty.max_redeemable_points} step={10} value={points} onChange={(e) => setPoints(parseInt(e.target.value))} aria-label={t('checkout.points_use')} className="mt-3 w-full accent-[var(--brass-deep)]" />
              </div>
            )}
            <Textarea className="mt-6" label={t('checkout.notes')} value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={1000} />
          </Step>
        </div>

        {/* Summary */}
        <aside className="h-fit space-y-4 lg:sticky lg:top-32">
          <div className="rounded-[28px] border border-line bg-paper p-6">
            <h2 className="text-3xl">{t('checkout.summary')}</h2>
            <ul className="mt-5 max-h-64 space-y-4 overflow-y-auto pe-1">
              {cart.kits.map((r) => (
                <li key={r.id} className="flex gap-3.5" data-testid="checkout-kit">
                  <div className="relative w-16 shrink-0"><Pic src={r.kit?.image_url} alt={r.kit?.name ?? ''} ratio="1/1" className="rounded-xl" /><span className="absolute -end-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[11px] font-semibold text-bg">{r.quantity}</span></div>
                  <div className="min-w-0 flex-1 text-sm"><p className="eyebrow !text-[10px] text-brass-deep">{t('kits.cart_label')}</p><p className="line-clamp-2 font-display text-lg leading-tight">{r.kit?.name ?? t('kits.not_found')}</p>
                    {r.kit && <p className="line-clamp-1 text-xs text-muted">{r.kit.items.map((i) => `${i.quantity} × ${i.name}`).join(' · ')}</p>}</div>
                  <span className="text-sm font-semibold tabular-nums">{r.line_total.formatted}</span>
                </li>
              ))}
              {cart.lines.map((l) => {
                const dealLine = readQuoteDeal(q?.lines.find((x) => x.variant_id === l.variantId)?.deal);
                const dealText = quoteLineText(t, locale, dealLine, { per_order: l.deal?.limit_per_order, per_customer: l.deal?.limit_per_customer });
                // What the quote charges for the assembly of this line (a split line may sit in two parcels).
                const asmCents = (q?.lines ?? []).filter((x) => x.variant_id === l.variantId && x.assembly).reduce((s, x) => s + Math.round(parseFloat(x.assembly?.amount.amount ?? '0') * 100), 0);
                return (
                <li key={l.key}>
                  <div className="flex gap-3.5">
                  <div className="relative w-16 shrink-0"><Pic src={l.image} alt={l.name} ratio="1/1" className="rounded-xl" /><span className="absolute -end-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[11px] font-semibold text-bg">{l.qty}</span></div>
                  <div className="min-w-0 flex-1 text-sm"><p className="line-clamp-2 font-display text-lg leading-tight">{l.name}</p>{l.variantName && <p className="text-xs text-muted">{l.variantName}</p>}
                    {asmCents > 0 && <p className="mt-0.5 text-xs text-brass-deep" data-testid="checkout-assembly-line">{t('order.assembly_line', { amount: money(asmCents / 100, 'QAR', locale) })}</p>}</div>
                  <CompanyLineTotal q={q} variantId={l.variantId} fallback={l.total.formatted} />
                  </div>
                  {dealText && <DealLineNote name={dealLine?.name ?? l.deal?.name ?? null} text={dealText} className="mt-2" />}
                </li>
                );
              })}
            </ul>
            <PromiseNote promise={q?.promise} className="mt-5" compact />
            {dealChanged && <div className="mt-5" data-testid="deal-changed"><Alert tone="info"><p className="font-semibold">{t('deal.changed')}</p><p className="mt-0.5">{t('deal.changed_text')}</p></Alert></div>}
            {quoteErr && <div className="mt-5"><Alert tone="danger">{quoteErr.message}</Alert></div>}
            {q?.warnings?.map((w, i) => <div key={i} className="mt-4"><Alert tone="warning">{w.message ?? w.code}</Alert></div>)}
            {quoteErrors.map((e, i) => <div key={i} className="mt-4"><Alert tone="danger">{e.message ?? e.code}</Alert></div>)}
            <dl className={cx('mt-5 space-y-2.5 border-t border-line pt-5 text-sm transition-opacity', quote.isFetching && 'opacity-60')}>
              <Row k={t('cart.subtotal')} v={(q?.totals.subtotal ?? cart.subtotal).formatted} />
              {dealSplit.deal && <Row k={t('deal.savings')} v={`− ${dealSplit.deal.formatted}`} good />}
              {kitSave && <Row k={t('kits.page_title')} v={`− ${kitSave.formatted}`} good />}
              {discountRow && <Row k={t('checkout.discount')} v={`− ${discountRow.formatted}`} good />}
              {q && parseFloat(q.totals.loyalty_discount.amount) > 0 && <Row k={t('checkout.points_discount')} v={`− ${q.totals.loyalty_discount.formatted}`} good />}
              <DeliveryFeeRow line={feeLine} />
              <ExtraDeliveryRow extra={extra} />
              {q?.totals.assembly_fee && parseFloat(q.totals.assembly_fee.amount) > 0 && <Row k={t('checkout.assembly')} v={q.totals.assembly_fee.formatted} />}
              {q && parseFloat(q.totals.service_fee.amount) > 0 && <Row k={t('checkout.service_fee')} v={q.totals.service_fee.formatted} />}
              {q && parseFloat(q.totals.tax.amount) > 0 && <Row k={t('checkout.tax')} v={q.totals.tax.formatted} />}
              <div className="flex items-baseline justify-between gap-3 border-t border-line pt-4"><dt className="text-base font-semibold">{t('checkout.total')}</dt><dd className="whitespace-nowrap font-display text-[clamp(26px,9vw,36px)] tabular-nums">{grand ?? '—'}</dd></div>
              {q && <WalletRows q={q} Row={Row} />}
            </dl>
            {q && q.loyalty.points_to_earn ? <p className="mt-3 flex items-center gap-2 text-[13px] text-brass-deep"><Gift size={14} />{t('checkout.earn', { n: q.loyalty.points_to_earn })}</p> : null}
            {err && <div className="mt-4"><Alert tone="danger">{err}</Alert></div>}
            <WhatsAppCheckoutOffer className="mt-5" />
            {holdReason && <p className="mt-5 text-center text-sm font-medium text-warning" role="status" data-testid="place-hold-reason">{holdReason}</p>}
            <Button size="lg" block className="mt-6" disabled={!canPlace} loading={place.isPending || place.isSuccess} onClick={() => { if (placing.current) return; placing.current = true; setErr(''); setDealChanged(false); place.mutate(); }}>
              <Lock size={16} />{method === 'sadad' && !wallet.coversAll ? t('checkout.pay_now') : t('checkout.place')}{(wallet.applied ? wallet.due?.formatted : grand) && <span className="max-[360px]:hidden">{` · ${wallet.applied ? wallet.due?.formatted : grand}`}</span>}
            </Button>
            {method === 'fawran' && !wallet.coversAll && <p className="mt-3 flex items-start justify-center gap-1.5 text-center text-[13px] text-ink-soft" data-testid="fawran-next"><Landmark size={14} aria-hidden className="mt-0.5 shrink-0 text-brass" />{t('checkout.fawran_next')}</p>}
            <p className="mt-3 text-center text-xs text-muted">{t('checkout.agree')} <Link to="/pages/terms" className="underline">{t('footer.terms')}</Link></p>
          </div>
          <div className="flex items-center gap-3 rounded-2xl bg-sand/70 px-5 py-4 text-sm text-ink-soft"><Truck size={20} className="shrink-0 text-brass" />{t('checkout.assure')}</div>
        </aside>
      </div>

      <AddressWindow open={newAddr} onClose={() => setNewAddr(false)} onSaved={(a) => { setNewAddr(false); setAddressId(a.id); void qc.invalidateQueries({ queryKey: ['addresses'] }); }} />
    </div>
  );
}

function Row({ k, v, good, muted }: { k: string; v: string; good?: boolean; muted?: boolean }) {
  return <div className="flex justify-between gap-4"><dt className="text-muted">{k}</dt><dd className={cx('tabular-nums', good && 'text-success', muted ? 'text-muted' : 'font-medium')}>{v}</dd></div>;
}
