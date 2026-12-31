import { useEffect, useState } from 'react';
import { Link, NavLink, Navigate, Outlet, useLocation, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Bell, BellRing, Building2, Gift, Heart, LogOut, MapPin, MessageCircle, Package, Pencil, Plus, Trash2, User as UserIcon, Star, Copy, Gavel, UserPlus, Wallet, Hourglass, Repeat2 } from 'lucide-react';
import { ApiError, del, get, post } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useI18n } from '../lib/i18n';
import { LivePill, useFlashingOrders, useLivePoll } from '../lib/realtime';
import { useToast } from '../lib/toast';
import { useWishlist } from '../lib/wishlist';
import { useDocTitle } from '../lib/hooks';
import { cx } from '../lib/format';
import type { Address, Auction, Loyalty, Lot, OrderSummary, Paged, Referral, Ticket } from '../lib/types';
import { PushPrompt, PushSettingsCard } from '../components/PushUI';
import { WhatsAppUpdatesCard } from '../components/WhatsAppUpdates';
import { StockAlertButtons } from '../components/StockAlertButtons';
import { useStockAlerts } from '../lib/alerts';
import { useAuthModal } from '../components/AuthModal';
import { ProductCard, CardGrid } from '../components/ProductCard';
import { Badge, Button, EmptyState, ErrorState, LinkButton, Pic, Skeleton, Spinner } from '../components/ui';
import { ConfirmDialog } from '../components/Dialogs';
import { preloadOrder } from '../components/OverlayHosts';
import { PasswordForm, ProfileForm } from '../components/ProfileForms';
import { AddressWindow, AlertsWindow, ProfileWindow, SupportWindow } from '../components/windows';
import { PaymentBadge, RepeatBadge, statusTone } from '../components/OrderParts';
import { useUrlOverlay } from '../lib/useUrlOverlay';
import { useCompanyAccountsEnabled, useReferralsEnabled, useWalletEnabled } from '../lib/appConfig';
import { WalletCard } from './Wallet';
import { useRepeatConfig } from '../lib/repeatOrders';
import { useRunningLowConfig } from '../lib/runningLow';
import { RunningLowSettingsCard, RunningLowTeaser } from './AccountRepeat';

const NAV = [
  { to: '/account', end: true, icon: UserIcon, key: 'account.overview' }, { to: '/account/orders', icon: Package, key: 'account.orders' },
  { to: '/account/repeat-orders', icon: Repeat2, key: 'repeat.title', flag: 'repeat' }, { to: '/account/running-low', icon: Hourglass, key: 'low.title', flag: 'low' },
  { to: '/account/addresses', icon: MapPin, key: 'account.addresses' }, { to: '/account/wishlist', icon: Heart, key: 'wishlist.title' },
  { to: '/account/auctions', icon: Gavel, key: 'account.auctions' }, { to: '/account/loyalty', icon: Gift, key: 'account.loyalty' },
  // Shown only while switched on in the dashboard (the wallet: Settings → Wallet; refer a friend: Marketing).
  { to: '/account/wallet', icon: Wallet, key: 'wallet.title', feature: 'wallet' }, { to: '/account/invite', icon: UserPlus, key: 'invite.nav', feature: 'invite' },
  // Company accounts appear only while the owner has them switched on (Settings → Company accounts).
  { to: '/account/company', icon: Building2, key: 'account.company', feature: 'company' },
  { to: '/account/notifications', icon: Bell, key: 'account.notifications' }, { to: '/account/alerts', icon: BellRing, key: 'alerts.open' },
  { to: '/account/support', icon: MessageCircle, key: 'account.support' }, { to: '/account/profile', icon: Pencil, key: 'account.profile' },
] as const;

export function AccountLayout() {
  const { t } = useI18n();
  const { user, loading, logout } = useAuth();
  const authModal = useAuthModal();
  const nav = useNavigate();
  const loc = useLocation();
  const [editing, setEditing] = useState(false);
  const [alertsOpen, setAlertsOpen] = useState(false);
  const features = { wallet: useWalletEnabled(), invite: useReferralsEnabled(), company: useCompanyAccountsEnabled() };
  // `/account/alerts` (and `/alerts`, the link of an alerts message) opens "My alerts" over the account overview; closing it leaves `/account`.
  const alertsRoute = loc.pathname === '/account/alerts';
  useEffect(() => { if (alertsRoute) setAlertsOpen(true); }, [alertsRoute]);
  const closeAlerts = () => { setAlertsOpen(false); if (alertsRoute) nav('/account', { replace: true }); };
  // The browser tab names the section ("Orders · Al Bahar …"), not only "My account".
  // Repeat orders and "Running low?" appear only while the owner has them switched on.
  const flags = { repeat: useRepeatConfig().enabled, low: useRunningLowConfig() };
  const nav_ = NAV.filter((n) => (!('flag' in n) || flags[n.flag as keyof typeof flags]) && (!('feature' in n) || features[n.feature]));
  const section = nav_.find((n) => n.to !== '/account' && loc.pathname.startsWith(n.to));
  useDocTitle(section ? t(section.key) : t('account.title'));
  if (loading) return <div className="wrap py-20"><Spinner /></div>;
  if (!user) return <div className="wrap py-16"><EmptyState heading="h1" icon={<UserIcon size={28} />} title={t('account.signin_title')} text={t('account.signin_text')} action={<Button size="lg" onClick={() => authModal.open()}>{t('auth.sign_in')}</Button>} /></div>;
  return (
    <div className="wrap py-8 md:py-12">
      <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div><p className="eyebrow">{t('account.welcome')}</p><h1 className="text-[clamp(34px,5vw,56px)] leading-none">{user.name}</h1></div>
        <Button variant="ghost" onClick={async () => { await logout(); nav('/'); }}><LogOut size={16} />{t('account.signout')}</Button>
      </div>
      <div className="grid gap-8 lg:grid-cols-[250px_minmax(0,1fr)]">
        <nav aria-label={t('account.title')} className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-2 lg:mx-0 lg:flex-col lg:gap-1 lg:overflow-visible lg:px-0">
          {nav_.map(({ to, icon: I, key, ...r }) => to === '/account/profile' || to === '/account/alerts' ? (
            // Editing the profile and reading "My alerts" open a side window; the profile page itself still answers at /account/profile.
            <button key={to} type="button" onClick={() => (to === '/account/alerts' ? setAlertsOpen(true) : setEditing(true))} className={cx('flex min-h-11 shrink-0 items-center gap-3 rounded-2xl px-4 py-3 text-sm font-medium transition-colors', loc.pathname === to ? 'bg-primary text-bg' : 'text-ink-soft hover:bg-sand')}><I size={17} />{t(key)}</button>
          ) : (
            <NavLink key={to} to={to} end={'end' in r} className={({ isActive }) => cx('flex min-h-11 shrink-0 items-center gap-3 rounded-2xl px-4 py-3 text-sm font-medium transition-colors', isActive ? 'bg-primary text-bg' : 'text-ink-soft hover:bg-sand')}><I size={17} />{t(key)}</NavLink>
          ))}
        </nav>
        <div className="min-w-0"><Outlet /></div>
      </div>
      <ProfileWindow open={editing} onClose={() => setEditing(false)} />
      <AlertsWindow open={alertsOpen} onClose={closeAlerts} />
    </div>
  );
}

/* ───────────── Overview ───────────── */
export function Overview() {
  const { t, num } = useI18n();
  const { user } = useAuth();
  const poll = useLivePoll();
  const orders = useQuery({ queryKey: ['orders', 1], queryFn: async () => get<Paged<OrderSummary>>('/orders', { per_page: 3 }), refetchInterval: poll });
  const loy = useQuery({ queryKey: ['loyalty'], queryFn: async () => (await get<{ data: Loyalty }>('/me/loyalty')).data });
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-3">
        <Stat label={t('account.orders')} value={orders.data ? num(orders.data.meta.total) : orders.isError ? '—' : '…'} to="/account/orders" />
        <Stat label={t('loyalty.balance')} value={loy.data ? num(loy.data.balance) : loy.isError ? '—' : '…'} sub={loy.data?.value.formatted} to="/account/loyalty" tone="brass" />
        <Stat label={t('loyalty.tier')} value={loy.data ? t(`tier.${loy.data.tier}`) : loy.isError ? '—' : '…'} to="/account/loyalty" />
      </div>
      <section className="rounded-[28px] border border-line bg-paper p-6">
        <div className="mb-4 flex items-center justify-between"><h2 className="text-2xl">{t('account.recent')}</h2><Link to="/account/orders" className="inline-flex min-h-11 items-center text-sm text-brass-deep hover:underline">{t('action.view_all')}</Link></div>
        {orders.isLoading ? <Skeleton className="h-24" /> : orders.isError && !orders.data ? <ErrorState onRetry={() => void orders.refetch()} /> : orders.data?.data.length ? <OrderList items={orders.data.data} /> : <p className="py-6 text-center text-muted">{t('orders.none')}</p>}
      </section>
      <WalletCard />
      <RunningLowTeaser />
      {user && <ReferralCard />}
    </div>
  );
}
function Stat({ label, value, sub, to, tone }: { label: string; value: string; sub?: string; to: string; tone?: 'brass' }) {
  return <Link to={to} className={cx('rounded-[24px] border p-5 transition-shadow hover:shadow-soft', tone === 'brass' ? 'border-brass/40 bg-brass-tint/60' : 'border-line bg-paper')}><p className="eyebrow">{label}</p><p className="mt-2 font-display text-5xl leading-none">{value}</p>{sub && <p className="mt-1 text-sm text-muted">{sub}</p>}</Link>;
}
function ReferralCard() {
  const { t } = useI18n();
  const toast = useToast();
  const ref = useQuery({ queryKey: ['referral'], queryFn: async () => (await get<{ data: Referral }>('/me/referral')).data });
  const r = ref.data;
  // The programme is switched off in the dashboard (the API then returns only `enabled: false`).
  if (!r || !r.enabled || !r.code) return null;
  const copy = async () => {
    try { await navigator.clipboard.writeText(r.share_url); toast.push(t('product.link_copied')); } catch { toast.push(r.share_url, 'info'); }
  };
  return (
    <section className="rounded-[28px] bg-primary p-6 text-bg">
      <p className="eyebrow !text-on-primary-soft">{t('referral.eyebrow')}</p>
      <h2 className="mt-1 text-3xl">{t('referral.title')}</h2>
      {r.referrer_reward?.text && <p className="mt-2 text-on-primary-soft">{r.referrer_reward.text}</p>}
      <div className="mt-4 flex flex-wrap items-center gap-3">
        <code className="rounded-full bg-bg/10 px-5 py-2.5 text-lg tracking-widest" dir="ltr">{r.code}</code>
        <Button variant="outline" size="sm" onClick={copy}><Copy size={14} />{t('referral.copy')}</Button>
        <span className="text-sm text-on-primary-soft">{t('referral.count', { n: r.referred_count })}</span>
        <Link to="/account/invite" className="inline-flex min-h-11 items-center text-sm font-medium text-bg underline-offset-2 hover:underline">{t('invite.open')}</Link>
      </div>
    </section>
  );
}

/* ───────────── Orders ───────────── */
function OrderList({ items }: { items: OrderSummary[] }) {
  const { t, date } = useI18n();
  const flashing = useFlashingOrders();
  const win = useUrlOverlay('order');
  // A plain click opens the order in a side window; ctrl/⌘/middle click and "open in new tab" still go to the full page.
  const open = (id: string) => (e: React.MouseEvent) => { if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; e.preventDefault(); win.open(id); };
  return (
    <ul className="divide-y divide-line">
      {items.map((o) => (
        <li key={o.id} className={flashing.has(o.id) ? 'live-flash' : undefined}>
          <Link to={`/orders/${o.id}`} onClick={open(o.id)} onPointerEnter={preloadOrder} onFocus={preloadOrder} className="flex min-h-11 items-center gap-4 py-4 transition-colors hover:bg-sand/40 sm:px-2">
            <div className="w-16 shrink-0"><Pic src={o.thumbnail_url} alt={o.number} ratio="1/1" className="rounded-2xl" /></div>
            <div className="min-w-0 flex-1"><p className="font-display text-2xl leading-none">{o.number}</p><p className="mt-1 text-sm text-muted">{date(o.placed_at, { dateStyle: 'medium' })} · {o.items_count === 1 ? t('orders.items_one') : t('orders.items', { n: o.items_count })}</p></div>
            <div className="flex flex-col items-end gap-1 text-end">
              <p className="font-semibold tabular-nums">{o.grand_total.formatted}</p><Badge tone={statusTone(o.status)}>{o.status_label}</Badge><RepeatBadge o={o} />
              {/* A Fawran transfer still to be sent or being checked says which, so the customer knows if anything waits on them. */}
              {o.payment_method === 'fawran' && o.status === 'pending_payment' && <PaymentBadge o={o} />}
            </div>
          </Link>
        </li>
      ))}
    </ul>
  );
}
export function Orders() {
  const { t } = useI18n();
  const [page, setPage] = useState(1);
  const poll = useLivePoll();
  const q = useQuery({ queryKey: ['orders', page], queryFn: async () => get<Paged<OrderSummary>>('/orders', { page, per_page: 10 }), placeholderData: (p) => p, refetchInterval: poll });
  return (
    <section className="rounded-[28px] border border-line bg-paper p-6">
      <div className="mb-2 flex flex-wrap items-center gap-3"><h2 className="text-3xl">{t('account.orders')}</h2><LivePill /></div>
      <PushPrompt className="mb-4 mt-3" />
      {q.isLoading ? <Skeleton className="mt-4 h-40" /> : q.isError && !q.data ? <ErrorState onRetry={() => void q.refetch()} /> : q.data?.data.length ? (
        <>
          <OrderList items={q.data.data} />
          {q.data.meta.last_page > 1 && <div className="mt-4 flex justify-center gap-3"><Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('action.prev')}</Button><Button variant="outline" size="sm" disabled={page >= q.data.meta.last_page} onClick={() => setPage(page + 1)}>{t('action.next')}</Button></div>}
        </>
      ) : <EmptyState icon={<Package size={28} />} title={t('orders.none')} text={t('orders.none_text')} action={<LinkButton to="/shop">{t('cart.continue')}</LinkButton>} />}
    </section>
  );
}

/* ───────────── Addresses ───────────── */
export function Addresses() {
  const { t } = useI18n();
  const qc = useQueryClient();
  const toast = useToast();
  const [edit, setEdit] = useState<Address | 'new' | null>(null);
  const [drop, setDrop] = useState<Address | null>(null);
  const q = useQuery({ queryKey: ['addresses'], queryFn: async () => (await get<{ data: Address[] }>('/me/addresses')).data });
  const remove = useMutation({ mutationFn: (id: string) => del(`/me/addresses/${id}`), onSuccess: () => qc.invalidateQueries({ queryKey: ['addresses'] }), onError: (e) => toast.push(e instanceof ApiError ? e.message : t('error.generic'), 'error') });
  const makeDefault = useMutation({ mutationFn: (id: string) => post(`/me/addresses/${id}/default`, {}), onSuccess: () => qc.invalidateQueries({ queryKey: ['addresses'] }), onError: (e) => toast.push(e instanceof ApiError ? e.message : t('error.generic'), 'error') });
  return (
    <section className="rounded-[28px] border border-line bg-paper p-6">
      <div className="mb-5 flex items-center justify-between"><h2 className="text-3xl">{t('account.addresses')}</h2><Button size="sm" onClick={() => setEdit('new')}><Plus size={15} />{t('address.add')}</Button></div>
      {q.isLoading ? <Skeleton className="h-32" /> : q.isError && !q.data ? <ErrorState onRetry={() => void q.refetch()} /> : q.data?.length ? (
        <ul className="grid gap-4 sm:grid-cols-2">
          {q.data.map((a) => (
            <li key={a.id} className={cx('rounded-3xl border p-5', a.is_default ? 'border-brass' : 'border-line')}>
              <div className="flex items-center justify-between"><b>{a.label || a.recipient_name}</b>{a.is_default && <Badge tone="brass">{t('address.default')}</Badge>}</div>
              <p className="mt-2 text-sm text-ink-soft">{a.summary}{a.area ? `, ${a.area}` : ''}</p>
              <p className="text-sm text-muted">{a.recipient_name} · <bdi>{a.recipient_phone}</bdi></p>
              <div className="mt-4 flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={() => setEdit(a)}><Pencil size={13} />{t('action.edit')}</Button>
                {!a.is_default && <Button size="sm" variant="ghost" loading={makeDefault.isPending && makeDefault.variables === a.id} onClick={() => makeDefault.mutate(a.id)}>{t('address.make_default')}</Button>}
                <Button size="sm" variant="ghost-danger" onClick={() => setDrop(a)}><Trash2 size={13} />{t('action.delete')}</Button>
              </div>
            </li>
          ))}
        </ul>
      ) : <EmptyState icon={<MapPin size={28} />} title={t('address.none')} text={t('address.none_text')} />}
      <AddressWindow open={!!edit} initial={edit && edit !== 'new' ? edit : undefined} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); void qc.invalidateQueries({ queryKey: ['addresses'] }); }} />
      <ConfirmDialog open={!!drop} onClose={() => setDrop(null)} title={t('address.delete_confirm')} body={t('address.delete_body')} confirmLabel={t('action.delete')}
        onConfirm={async () => { if (drop) await remove.mutateAsync(drop.id); setDrop(null); }} />
    </section>
  );
}

/* ───────────── Wishlist ───────────── */
export function Wishlist() {
  const { t, num } = useI18n();
  const wl = useWishlist();
  const alerts = useStockAlerts();
  const [alertsOpen, setAlertsOpen] = useState(false);
  const count = alerts.list?.length ?? 0;
  return (
    <section className="rounded-[28px] border border-line bg-paper p-6">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-3xl">{t('wishlist.title')}</h2>
        <Button variant="outline" size="sm" onClick={() => setAlertsOpen(true)}><BellRing size={15} />{t('alerts.open')}{count > 0 && <span className="tabular-nums"> ({num(count)})</span>}</Button>
      </div>
      {wl.loading ? <Skeleton className="h-40" /> : wl.items.length ? (
        <CardGrid cols={3}>{wl.items.map((i) => (
          // A one-variant product can be watched right from here: the bell when it is out of stock, "Tell me if the price drops" when it is not.
          <div key={i.id}><ProductCard p={i.product!} /><StockAlertButtons variantId={i.product!.variant_id} canBuy={i.product!.in_stock && i.product!.purchasable} className="mt-3" /></div>
        ))}</CardGrid>
      ) : <EmptyState icon={<Heart size={28} />} title={t('wishlist.empty')} text={t('wishlist.empty_text')} action={<LinkButton to="/shop">{t('cart.continue')}</LinkButton>} />}
      <AlertsWindow open={alertsOpen} onClose={() => setAlertsOpen(false)} />
    </section>
  );
}

/* ───────────── Loyalty ───────────── */
export function LoyaltyPage() {
  const { t, num, date, locale } = useI18n();
  const q = useQuery({ queryKey: ['loyalty'], queryFn: async () => (await get<{ data: Loyalty }>('/me/loyalty')).data });
  if (!q.data) return q.isError ? <section className="rounded-[28px] border border-line bg-paper p-6"><ErrorState onRetry={() => void q.refetch()} /></section> : <Skeleton className="h-64" />;
  const l = q.data;
  return (
    <div className="space-y-6">
      <section className="relative overflow-hidden rounded-[28px] bg-primary p-8 text-bg">
        <Star className="absolute -end-6 -top-6 text-brass/20" size={160} strokeWidth={1} />
        <p className="eyebrow !text-on-primary-soft">{t('loyalty.tier')}: {t(`tier.${l.tier}`)}</p>
        <p className="mt-3 font-display text-7xl leading-none">{num(l.balance)}</p>
        <p className="mt-2 text-on-primary-soft">{t('loyalty.worth', { v: l.value.formatted })}</p>
      </section>
      <section className="rounded-[28px] border border-line bg-paper p-6">
        <h2 className="mb-4 text-2xl">{t('loyalty.history')}</h2>
        {l.transactions.length === 0 ? <p className="text-muted">{t('loyalty.none')}</p> : (
          <ul className="divide-y divide-line">{l.transactions.map((x, i) => (
            <li key={i} className="flex items-center justify-between gap-4 py-3.5"><div>{/* The server sends the line in the reader's language; an older server only sends an English reason, so Arabic then shows the kind of entry. A staff adjustment keeps its note. */}<p className="font-medium">{x.reason_label ?? (locale === 'en' && x.reason ? x.reason : t(`loyalty.type.${x.type}`))}</p>{x.type === 'adjust' && x.reason && (locale !== 'en' || x.reason_label) && <p className="text-sm text-ink-soft" dir="auto">{x.reason}</p>}<p className="text-xs text-muted">{date(x.created_at, { dateStyle: 'medium' })}{x.expires_at ? ` · ${t('loyalty.expires', { d: date(x.expires_at, { dateStyle: 'medium' }) })}` : ''}</p></div>
              <span className={cx('font-semibold tabular-nums', x.points >= 0 ? 'text-success' : 'text-danger')}>{x.points > 0 ? '+' : ''}{num(x.points)}</span></li>
          ))}</ul>
        )}
      </section>
    </div>
  );
}

/* ───────────── Notifications ───────────── */
export function Notifications() {
  const { t, date } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['notifications'], queryFn: async () => get<{ data: { id: string; title: string; body: string; read_at: string | null; created_at: string }[] }>('/me/notifications', { per_page: 30 }) });
  const readAll = useMutation({ mutationFn: () => post('/me/notifications/read-all', {}), onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }) });
  return (
    <div className="space-y-6">
      <PushSettingsCard />
      <RunningLowSettingsCard />
      <WhatsAppUpdatesCard />
      <section className="rounded-[28px] border border-line bg-paper p-6">
        <div className="mb-4 flex items-center justify-between"><h2 className="text-3xl">{t('account.notifications')}</h2>{q.data?.data.some((n) => !n.read_at) && <Button size="sm" variant="ghost" onClick={() => readAll.mutate()}>{t('notifications.read_all')}</Button>}</div>
        {q.isLoading ? <Skeleton className="h-32" /> : q.isError && !q.data ? <ErrorState onRetry={() => void q.refetch()} /> : q.data?.data.length ? (
          <ul className="divide-y divide-line">{q.data.data.map((n) => <li key={n.id} className="flex gap-3 py-4"><span className={cx('mt-2 h-2 w-2 shrink-0 rounded-full', n.read_at ? 'bg-transparent' : 'bg-brass')} /><div><p className="font-medium">{n.title}</p><p className="text-sm text-ink-soft">{n.body}</p><p className="mt-1 text-xs text-muted">{date(n.created_at)}</p></div></li>)}</ul>
        ) : <EmptyState icon={<Bell size={28} />} title={t('notifications.none')} />}
      </section>
    </div>
  );
}

/* ───────────── Support ───────────── */
export function Support() {
  const { t, date } = useI18n();
  const [open, setOpen] = useState(false);
  const q = useQuery({ queryKey: ['tickets'], queryFn: async () => (await get<{ data: Ticket[] }>('/me/support/tickets')).data });
  return (
    <section className="rounded-[28px] border border-line bg-paper p-6">
      <div className="mb-5 flex items-center justify-between"><h2 className="text-3xl">{t('account.support')}</h2><Button size="sm" onClick={() => setOpen(true)}><Plus size={15} />{t('support.new')}</Button></div>
      {q.isLoading ? <Skeleton className="h-24" /> : q.isError && !q.data ? <ErrorState onRetry={() => void q.refetch()} /> : q.data?.length ? (
        <ul className="divide-y divide-line">{q.data.map((x) => <li key={x.id} className="flex items-center justify-between gap-3 py-4"><div><p className="font-medium">{String(x.subject ?? x.id)}</p><p className="text-xs text-muted">{date(x.created_at)}</p></div><Badge tone={statusTone(x.status)}>{x.status_label ?? x.status}</Badge></li>)}</ul>
      ) : <EmptyState icon={<MessageCircle size={28} />} title={t('support.none')} text={t('support.none_text')} />}
      <SupportWindow open={open} onClose={() => setOpen(false)} />
    </section>
  );
}

/* ───────────── Profile ───────────── */
export function Profile() {
  const { user } = useAuth();
  if (!user) return <Navigate to="/account" />;
  return (
    <div className="space-y-6">
      <ProfileForm />
      <PasswordForm />
    </div>
  );
}

/* ───────────── My auctions ───────────── */
export function MyAuctions() {
  const { t } = useI18n();
  const wins = useQuery({ queryKey: ['wins'], queryFn: async () => (await get<{ data: { id: string; lot: Lot; amount: { formatted: string }; status: string; pay_by?: string }[] }>('/me/auctions/wins')).data });
  const watch = useQuery({ queryKey: ['watch'], queryFn: async () => (await get<{ data: Lot[] }>('/me/auctions/watchlist')).data });
  return (
    <div className="space-y-6">
      <section className="rounded-[28px] border border-line bg-paper p-6"><h2 className="mb-4 text-3xl">{t('auction.my_wins')}</h2>
        {wins.isLoading ? <Skeleton className="h-20" /> : wins.isError && !wins.data ? <ErrorState onRetry={() => void wins.refetch()} /> : wins.data?.length ? <ul className="divide-y divide-line">{wins.data.map((w) => <li key={w.id} className="flex items-center justify-between py-3"><span className="font-display text-xl">{w.lot?.title}</span><span className="font-semibold">{w.amount?.formatted}</span></li>)}</ul> : <p className="text-muted">{t('auction.no_wins')}</p>}</section>
      <section className="rounded-[28px] border border-line bg-paper p-6"><h2 className="mb-4 text-3xl">{t('auction.watchlist')}</h2>
        {watch.isLoading ? <Skeleton className="h-20" /> : watch.isError && !watch.data ? <ErrorState onRetry={() => void watch.refetch()} /> : watch.data?.length ? <ul className="divide-y divide-line">{watch.data.map((l) => <li key={l.id}><Link to={`/auctions/lots/${l.id}`} className="flex items-center justify-between py-3 hover:text-brass-deep"><span className="font-display text-xl">{l.title}</span><span className="font-semibold">{(l.current_price ?? l.starting_price).formatted}</span></Link></li>)}</ul> : <p className="text-muted">{t('auction.no_watch')}</p>}</section>
    </div>
  );
}
export type { Auction };
export { useParams };
