import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowDownLeft, ArrowUpRight, CheckCircle2, Clock, Copy, Gift, MessageSquare, PackageCheck, Share2, ShoppingBag, Sparkles, Undo2, UserPlus, Wallet } from 'lucide-react';
import { get } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { cx } from '../lib/format';
import { daysKey, friendStatusKey, inviteProgress, inviteShareLinks, walletEntryKey, type ReferralSummary, type WalletSummary } from '../lib/wallet';
import { Badge, EmptyState, ErrorState, Skeleton } from '../components/ui';

/* ───────────── Al Bahar wallet (docs/api/WALLET.md) ───────────── */

export function useWallet(enabled = true) {
  return useQuery({ queryKey: ['wallet'], enabled, queryFn: async () => (await get<{ data: WalletSummary }>('/me/wallet')).data });
}

/** The balance card on the account overview; nothing while the wallet is off. */
export function WalletCard() {
  const { t } = useI18n();
  const q = useWallet();
  const w = q.data;
  if (!w?.enabled || !w.balance) return null;
  return (
    <Link to="/account/wallet" className="flex items-center gap-4 rounded-[24px] border border-brass/40 bg-brass-tint/60 p-5 transition-shadow hover:shadow-soft" data-testid="wallet-card">
      <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-paper text-brass-deep"><Wallet size={22} aria-hidden="true" /></span>
      <span className="min-w-0 flex-1"><span className="eyebrow block">{t('wallet.title')}</span><span className="mt-1 block font-display text-4xl leading-none tabular-nums">{w.balance.formatted}</span></span>
      <span className="text-sm font-medium text-brass-deep">{t('wallet.view')}</span>
    </Link>
  );
}

export function WalletPage() {
  const { t, date } = useI18n();
  const q = useWallet();
  if (!q.data) return q.isError ? <section className="rounded-[28px] border border-line bg-paper p-6"><ErrorState onRetry={() => void q.refetch()} /></section> : <Skeleton className="h-64" />;
  const w = q.data;
  if (!w.enabled || !w.balance) return <section className="rounded-[28px] border border-line bg-paper p-6"><EmptyState icon={<Wallet size={28} />} title={t('wallet.off_title')} text={t('wallet.off_text')} /></section>;
  const entries = w.entries ?? [];
  return (
    <div className="space-y-6">
      <section className="relative overflow-hidden rounded-[28px] bg-primary p-8 text-bg" data-testid="wallet-balance">
        <Wallet className="absolute -end-6 -top-6 text-brass/20" size={160} strokeWidth={1} aria-hidden="true" />
        <p className="eyebrow !text-on-primary-soft">{t('wallet.title')}</p>
        <p className="mt-3 font-display text-7xl leading-none tabular-nums">{w.balance.formatted}</p>
        <p className="mt-3 max-w-xl text-on-primary-soft">{t('wallet.lead')}</p>
        {w.expiry_days ? <p className="mt-2 flex items-center gap-2 text-sm text-on-primary-soft"><Clock size={14} aria-hidden="true" />{w.next_expiry_at ? t(daysKey('wallet.expiry_next', w.expiry_days), { days: w.expiry_days, date: date(w.next_expiry_at, { dateStyle: 'medium' }) }) : t(daysKey('wallet.expiry', w.expiry_days), { days: w.expiry_days })}</p> : null}
      </section>

      <section className="grid gap-3 sm:grid-cols-3" aria-label={t('wallet.how_title')}>
        {[
          { icon: <Undo2 size={18} />, title: t('wallet.how_refunds'), text: t('wallet.how_refunds_text') },
          { icon: <ShoppingBag size={18} />, title: t('wallet.how_pay'), text: t('wallet.how_pay_text') },
          { icon: <Gift size={18} />, title: t('wallet.how_rewards'), text: t('wallet.how_rewards_text') },
        ].map((x) => (
          <div key={x.title} className="rounded-[24px] border border-line bg-paper p-5">
            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-brass-tint text-brass-deep" aria-hidden="true">{x.icon}</span>
            <p className="mt-3 font-semibold">{x.title}</p><p className="mt-1 text-sm text-ink-soft">{x.text}</p>
          </div>
        ))}
      </section>

      <section className="rounded-[28px] border border-line bg-paper p-6">
        <h2 className="mb-4 text-2xl">{t('wallet.history')}</h2>
        {entries.length === 0 ? <p className="py-6 text-center text-muted">{t('wallet.none')}</p> : (
          <ul className="divide-y divide-line">
            {entries.map((e) => {
              const credit = e.direction === 'credit';
              const key = walletEntryKey(e.source);
              return (
                <li key={e.id} className="flex items-center gap-4 py-3.5">
                  <span className={cx('flex h-9 w-9 shrink-0 items-center justify-center rounded-full', credit ? 'bg-success/10 text-success' : 'bg-sand text-ink-soft')} aria-hidden="true">{credit ? <ArrowDownLeft size={16} /> : <ArrowUpRight size={16} />}</span>
                  <div className="min-w-0 flex-1">
                    <p className="font-medium">{key ? t(key) : (e.title || t('wallet.title'))}</p>
                    <p className="text-xs text-muted">{date(e.created_at, { dateStyle: 'medium' })}
                      {e.order_number && e.order_id ? <> · <Link to={`/orders/${e.order_id}`} className="underline-offset-2 hover:underline"><bdi>{e.order_number}</bdi></Link></> : null}
                      {credit && e.expires_at ? ` · ${t('wallet.expires_on', { date: date(e.expires_at, { dateStyle: 'medium' }) })}` : ''}</p>
                  </div>
                  <div className="text-end">
                    <p className={cx('font-semibold tabular-nums', credit ? 'text-success' : 'text-ink')}>{credit ? '+' : '−'} {e.amount.formatted}</p>
                    <p className="text-xs text-muted tabular-nums">{t('wallet.balance_after', { balance: e.balance_after.formatted })}</p>
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </section>
    </div>
  );
}

/* ───────────── Invite friends (docs/api/REFERRALS.md) ───────────── */

export function InvitePage() {
  const { t, date, num } = useI18n();
  const toast = useToast();
  const q = useQuery({ queryKey: ['referral'], queryFn: async () => (await get<{ data: ReferralSummary }>('/me/referral')).data });
  if (!q.data) return q.isError ? <section className="rounded-[28px] border border-line bg-paper p-6"><ErrorState onRetry={() => void q.refetch()} /></section> : <Skeleton className="h-64" />;
  const r = q.data;
  if (!r.enabled || !r.code) return <section className="rounded-[28px] border border-line bg-paper p-6"><EmptyState icon={<UserPlus size={28} />} title={t('invite.off_title')} text={t('invite.off_text')} /></section>;
  const message = r.share_message || r.share_url || r.code;
  const links = inviteShareLinks(message);
  const progress = inviteProgress(r);
  const copy = async (text: string) => {
    try { await navigator.clipboard.writeText(text); toast.push(t('invite.copied')); } catch { toast.push(text, 'info'); }
  };
  const share = async () => {
    if (typeof navigator.share === 'function') {
      try { await navigator.share({ title: t('invite.title'), text: message, url: r.share_url }); return; } catch { return; /* closed by the customer */ }
    }
    await copy(message);
  };
  const days = r.return_window_days ?? 0;
  const rewardTo = r.reward_to === 'wallet' ? t('invite.to_wallet') : r.reward_to === 'points' ? t('invite.to_points') : r.reward_to === 'coupon' ? t('invite.to_coupon') : '';
  return (
    <div className="space-y-6">
      <section className="relative overflow-hidden rounded-[28px] bg-primary p-8 text-bg" data-testid="invite-hero">
        <Sparkles className="absolute -end-6 -top-6 text-brass/20" size={160} strokeWidth={1} aria-hidden="true" />
        <p className="eyebrow !text-on-primary-soft">{t('referral.eyebrow')}</p>
        <h2 className="mt-1 max-w-xl text-4xl leading-tight">{t('invite.title')}</h2>
        {r.referrer_reward?.text && <p className="mt-3 text-on-primary-soft"><b className="text-bg">{t('invite.you_get')}</b> {r.referrer_reward.text}</p>}
        {r.friend_reward?.text && <p className="mt-1 text-on-primary-soft"><b className="text-bg">{t('invite.friend_gets')}</b> {r.friend_reward.text}</p>}
        <div className="mt-6 flex flex-wrap items-center gap-3">
          <button type="button" onClick={() => void copy(r.code!)} className="flex min-h-11 items-center gap-2 rounded-full bg-bg/10 px-5 py-2.5 text-lg tracking-widest hover:bg-bg/15" aria-label={t('invite.copy_code')}>
            <bdi dir="ltr">{r.code}</bdi><Copy size={15} aria-hidden="true" />
          </button>
          <button type="button" onClick={() => void share()} className="flex min-h-11 items-center gap-2 rounded-full bg-bg px-5 py-2.5 text-sm font-semibold text-primary hover:bg-bg/90"><Share2 size={15} aria-hidden="true" />{t('invite.share')}</button>
          <a href={links.whatsapp} target="_blank" rel="noopener noreferrer" className="flex min-h-11 items-center gap-2 rounded-full border border-bg/30 px-5 py-2.5 text-sm font-medium hover:bg-bg/10"><MessageSquare size={15} aria-hidden="true" />{t('invite.whatsapp')}</a>
          <a href={links.sms} className="flex min-h-11 items-center gap-2 rounded-full border border-bg/30 px-5 py-2.5 text-sm font-medium hover:bg-bg/10">{t('invite.sms')}</a>
        </div>
      </section>

      <section className="grid gap-4 sm:grid-cols-3" aria-label={t('invite.progress')} data-testid="invite-progress">
        <InviteStat icon={<UserPlus size={18} />} label={t('invite.invited')} value={num(progress.invited)} />
        <InviteStat icon={<PackageCheck size={18} />} label={t('invite.ordered')} value={num(progress.ordered)} />
        <InviteStat icon={<CheckCircle2 size={18} />} label={t('invite.rewarded')} value={num(progress.rewarded)} sub={r.earned_total && parseFloat(r.earned_total.amount) > 0 ? t('invite.earned', { amount: r.earned_total.formatted }) : undefined} />
      </section>

      <section className="rounded-[28px] border border-line bg-paper p-6">
        <h2 className="mb-4 text-2xl">{t('invite.how_title')}</h2>
        <ol className="grid gap-4 sm:grid-cols-3">
          {[t('invite.how_1'), r.friend_reward?.text ? t('invite.how_2_gift') : t('invite.how_2'), days > 0 ? t(daysKey('invite.how_3', days), { days }) : t('invite.how_3_now')].map((text, i) => (
            <li key={i} className="flex gap-3"><span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brass-tint font-semibold text-brass-deep tabular-nums">{i + 1}</span><p className="text-sm text-ink-soft">{text}</p></li>
          ))}
        </ol>
        {rewardTo && <p className="mt-4 text-sm text-muted">{rewardTo}</p>}
        <p className="mt-1 text-xs text-muted">{t('invite.fair_play')}</p>
      </section>

      {r.welcome_coupon && (
        <section className="flex flex-wrap items-center justify-between gap-3 rounded-[24px] border border-brass/40 bg-brass-tint/60 p-5" data-testid="welcome-coupon">
          <div><p className="font-semibold">{t('invite.welcome_title')}</p><p className="text-sm text-ink-soft">{t('invite.welcome_text')}</p></div>
          <button type="button" onClick={() => void copy(r.welcome_coupon!)} className="flex min-h-11 items-center gap-2 rounded-full bg-paper px-4 py-2 font-semibold tracking-wider"><bdi dir="ltr">{r.welcome_coupon}</bdi><Copy size={14} aria-hidden="true" /></button>
        </section>
      )}

      <section className="rounded-[28px] border border-line bg-paper p-6">
        <h2 className="mb-4 text-2xl">{t('invite.friends')}</h2>
        {(r.friends ?? []).length === 0 ? <p className="py-6 text-center text-muted">{t('invite.none')}</p> : (
          <ul className="divide-y divide-line">
            {(r.friends ?? []).map((f, i) => (
              <li key={i} className="flex flex-wrap items-center justify-between gap-3 py-3.5">
                <div><p className="font-medium">{f.name}</p>{f.joined_at && <p className="text-xs text-muted">{t('invite.joined', { date: date(f.joined_at, { dateStyle: 'medium' }) })}</p>}</div>
                <div className="text-end">
                  <Badge tone={f.status === 'rewarded' ? 'success' : f.status === 'ordered' ? 'brass' : f.status === 'pending' ? 'sand' : 'ink'}>{t(friendStatusKey(f))}</Badge>
                  {f.status === 'ordered' && f.reward_expected_at && <p className="mt-1 text-xs text-muted">{t('invite.expected', { date: date(f.reward_expected_at, { dateStyle: 'medium' }) })}</p>}
                  {f.reward && f.reward.type === 'balance' && <p className="mt-1 text-xs text-success tabular-nums">+ {f.reward.amount.formatted}</p>}
                  {f.reward && f.reward.type === 'coupon' && <p className="mt-1 text-xs text-muted"><bdi dir="ltr">{f.reward.code}</bdi></p>}
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function InviteStat({ icon, label, value, sub }: { icon: React.ReactNode; label: string; value: string; sub?: string }) {
  return (
    <div className="rounded-[24px] border border-line bg-paper p-5">
      <span className="flex items-center gap-2 text-brass-deep" aria-hidden="true">{icon}</span>
      <p className="eyebrow mt-2">{label}</p><p className="mt-1 font-display text-5xl leading-none tabular-nums">{value}</p>
      {sub && <p className="mt-1 text-sm text-muted">{sub}</p>}
    </div>
  );
}
