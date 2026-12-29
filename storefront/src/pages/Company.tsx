import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, BadgeCheck, Building2, CalendarClock, Download, FileText, Hourglass, Landmark, LogOut, MailCheck, Paperclip, Plus, Receipt, ShieldCheck, Tag, Trash2, Users, Wallet, X } from 'lucide-react';
import { api, ApiError, del, get, patch, post } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useCompanyAccountsEnabled } from '../lib/appConfig';
import { useCompanyHome } from '../lib/useCompany';
import { cx } from '../lib/format';
import {
  applicationTone, applyFields, applyProblems, canInviteMore, canRemoveMember, companyErrorText, companyView, docProblem, draftFrom, MEMBER_ROLES, qatarMobile,
  qatarMonth, SPEND_BANDS, statementMonths, type ApplyDraft, type CompanyAccount, type CompanyApplication, type CompanyHome, type CompanyInfo, type CompanyInvitation,
  type CompanyMember, type CompanyMembers, type MemberRole, type Statement,
} from '../lib/company';
import { fawranMobile, groupIban, compactIban } from '../lib/fawran';
import type { Address } from '../lib/types';
import { Alert, Badge, Button, EmptyState, ErrorState, Input, Select, Skeleton } from '../components/ui';
import { ConfirmDialog } from '../components/Dialogs';
import { AddressWindow } from '../components/windows';
import { CopyRow } from '../components/Fawran';

/**
 * My account → Company (docs/api/COMPANY_ACCOUNTS.md). One page that follows where the customer stands: apply, wait for the review, fix what staff
 * asked to change, then run the company: colleagues, the account balance and how to pay it, and the monthly statement (company admins).
 */

type Translate = (key: string, vars?: Record<string, string | number>) => string;
const errText = (e: unknown, t: Translate): string => { const r = companyErrorText(e as ApiError); return 'text' in r ? r.text : t(r.key); };
const card = 'rounded-[28px] border border-line bg-paper p-5 sm:p-7';

export function CompanyArea() {
  const { t } = useI18n();
  const on = useCompanyAccountsEnabled();
  const home = useCompanyHome();
  if (!on) return <EmptyState icon={<Building2 size={28} />} title={t('company.off_title')} text={t('company.off_text')} />;
  if (home.isLoading) return <div className="space-y-4"><Skeleton className="h-40 rounded-[28px]" /><Skeleton className="h-72 rounded-[28px]" /></div>;
  if (home.isError) return <ErrorState onRetry={() => void home.refetch()} />;
  const data = home.data ?? null;
  const view = companyView(data);
  if (view === 'off' || !data) return <EmptyState icon={<Building2 size={28} />} title={t('company.off_title')} text={t('company.off_text')} />;
  return (
    <div className="space-y-6" data-testid={`company-${view}`}>
      {!data.company && data.invitations.length > 0 && <Invitations items={data.invitations} />}
      {view === 'member' && data.company && <CompanyDashboard company={data.company} />}
      {view === 'suspended' && data.company && <Suspended company={data.company} />}
      {(view === 'review' || view === 'changes' || view === 'declined') && data.application && <ApplicationStatus a={data.application} />}
      {view === 'apply' && <Intro />}
      {(view === 'apply' || view === 'changes') && <ApplyForm home={data} />}
      {view === 'declined' && <ApplyAgain home={data} />}
    </div>
  );
}

/* ───────────── before the company exists ───────────── */

function Intro() {
  const { t } = useI18n();
  const perks: [ReactNode, string, string][] = [
    [<Tag size={18} />, t('company.perk.prices'), t('company.perk.prices_text')],
    [<Users size={18} />, t('company.perk.team'), t('company.perk.team_text')],
    [<Receipt size={18} />, t('company.perk.invoices'), t('company.perk.invoices_text')],
    [<Wallet size={18} />, t('company.perk.account'), t('company.perk.account_text')],
  ];
  return (
    <section className="overflow-hidden rounded-[28px] border border-brass/40 bg-brass-tint/40 p-6 sm:p-8">
      <p className="eyebrow">{t('company.eyebrow')}</p>
      <h2 className="mt-2 text-[clamp(28px,4vw,40px)] leading-tight">{t('company.intro_title')}</h2>
      <p className="mt-2 max-w-2xl text-[15px] text-ink-soft">{t('company.intro_text')}</p>
      <ul className="mt-6 grid gap-3 sm:grid-cols-2">
        {perks.map(([icon, title, text]) => (
          <li key={title} className="flex gap-3 rounded-2xl bg-paper/80 p-4">
            <span className="mt-0.5 text-brass-deep" aria-hidden>{icon}</span>
            <span><b className="block text-sm">{title}</b><span className="text-[13px] text-muted">{text}</span></span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function ApplicationStatus({ a }: { a: CompanyApplication }) {
  const { t, date } = useI18n();
  const icon = a.status === 'submitted' ? <Hourglass size={20} /> : a.status === 'declined' ? <X size={20} /> : <AlertTriangle size={20} />;
  const text = a.status === 'submitted' ? t('company.status.review_text') : a.status === 'changes_requested' ? t('company.status.changes_text') : t('company.status.declined_text');
  return (
    <section className={card} aria-live="polite">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-center gap-3"><span className="flex h-11 w-11 items-center justify-center rounded-full bg-sand text-brass-deep" aria-hidden>{icon}</span>
          <div><p className="eyebrow">{t('company.status.title')}</p><h2 className="text-2xl leading-tight"><bdi>{a.name_en}</bdi></h2></div></div>
        <Badge tone={applicationTone(a.status)}>{a.status_label}</Badge>
      </div>
      <p className="mt-4 text-[15px] text-ink-soft">{text}</p>
      {a.reason && (
        <div className="mt-4 rounded-2xl border border-warning/30 bg-warning/10 p-4" data-testid="company-reason">
          <p className="text-[12px] font-semibold uppercase tracking-wide text-warning">{t('company.status.reason')}</p>
          <p className="mt-1 text-[15px] text-ink">{a.reason}</p>
        </div>
      )}
      <dl className="mt-5 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
        <div><dt className="text-muted">{t('company.field.cr')}</dt><dd className="font-medium"><bdi>{a.cr_number}</bdi></dd></div>
        <div><dt className="text-muted">{t('company.field.spend')}</dt><dd className="font-medium">{t(`company.spend.${a.monthly_spend}`)}</dd></div>
        {a.submitted_at && <div><dt className="text-muted">{t('company.status.sent')}</dt><dd className="font-medium">{date(a.submitted_at, { dateStyle: 'medium', timeZone: 'Asia/Qatar' })}</dd></div>}
      </dl>
    </section>
  );
}

function ApplyAgain({ home }: { home: CompanyHome }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  if (!open) return <div className="flex justify-center"><Button variant="outline" onClick={() => setOpen(true)}><Plus size={16} />{t('company.apply_again')}</Button></div>;
  return <ApplyForm home={{ ...home, application: null }} />;
}

function ApplyForm({ home }: { home: CompanyHome }) {
  const { t } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const qc = useQueryClient();
  const resend = home.application?.status === 'changes_requested' ? home.application : null;
  const [d, setD] = useState<ApplyDraft>(() => draftFrom(resend, { contact_name: user?.name ?? '', contact_phone: qatarMobile(user?.phone ?? '')?.slice(4) ?? '', contact_email: user?.email ?? '' }));
  const [file, setFile] = useState<File | null>(null);
  const [shown, setShown] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const [newAddr, setNewAddr] = useState(false);
  const fileRef = useRef<HTMLInputElement>(null);
  const addresses = useQuery({ queryKey: ['addresses', user?.id], enabled: !!user, queryFn: async () => (await get<{ data: Address[] }>('/me/addresses')).data });
  useEffect(() => { if (!d.address_id && addresses.data?.length) setD((x) => ({ ...x, address_id: (addresses.data.find((a) => a.is_default) ?? addresses.data[0]).id })); }, [addresses.data, d.address_id]);
  const problems = applyProblems(d);
  const fileProblem = docProblem(file);
  const set = (k: keyof ApplyDraft) => (v: string) => { setD((x) => ({ ...x, [k]: v })); setServerErrors((e) => { const n = { ...e }; delete n[k]; return n; }); };
  const err = (k: keyof ApplyDraft) => serverErrors[k] ?? (shown && problems[k] ? t(problems[k]) : undefined);

  const send = useMutation({
    mutationFn: async () => {
      const form = new FormData();
      for (const [k, v] of Object.entries(applyFields(d))) form.append(k, v);
      if (file) form.append('document', file);
      return (await api<{ data: CompanyApplication }>('/me/company/application', { method: 'POST', form })).data;
    },
    onSuccess: async () => { toast.push(t(resend ? 'company.apply.resent' : 'company.apply.sent')); await qc.invalidateQueries({ queryKey: ['company'] }); },
    onError: (e) => {
      if (e instanceof ApiError && e.status === 422 && Object.keys(e.errors).length) setServerErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])));
      else toast.push(errText(e, t), 'error');
    },
  });
  const submit = (e: FormEvent) => {
    e.preventDefault();
    setShown(true);
    if (Object.keys(problems).length || fileProblem || send.isPending) return;
    send.mutate();
  };

  return (
    <form className={card} onSubmit={submit} noValidate data-testid="company-apply">
      <h2 className="flex items-center gap-3 text-[26px]"><Building2 size={22} className="text-brass" aria-hidden />{t(resend ? 'company.apply.title_changes' : 'company.apply.title')}</h2>
      <p className="mt-1 text-sm text-muted">{t('company.apply.text')}</p>
      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        <Input label={t('company.field.name_en')} value={d.name_en} onChange={(e) => set('name_en')(e.target.value)} error={err('name_en')} maxLength={160} autoComplete="organization" required />
        <Input label={t('company.field.name_ar')} hint={t('company.optional')} value={d.name_ar} onChange={(e) => set('name_ar')(e.target.value)} error={err('name_ar')} maxLength={160} dir="rtl" lang="ar" />
        <Input label={t('company.field.cr')} hint={t('company.field.cr_hint')} value={d.cr_number} onChange={(e) => set('cr_number')(e.target.value)} error={err('cr_number')} maxLength={32} inputMode="text" autoCapitalize="characters" spellCheck={false} dir="ltr" required />
        <Input label={t('company.field.contact')} value={d.contact_name} onChange={(e) => set('contact_name')(e.target.value)} error={err('contact_name')} maxLength={120} autoComplete="name" required />
        <Input label={t('company.field.phone')} type="tel" inputMode="tel" prefix="+974" placeholder="5522 0011" value={d.contact_phone} onChange={(e) => set('contact_phone')(e.target.value)} error={err('contact_phone')} maxLength={20} autoComplete="tel-national" required />
        <Input label={t('company.field.email')} type="email" inputMode="email" value={d.contact_email} onChange={(e) => set('contact_email')(e.target.value)} error={err('contact_email')} maxLength={191} autoComplete="email" dir="ltr" required />
      </div>

      <fieldset className="mt-6">
        <legend className="mb-2 text-sm font-semibold">{t('company.field.address')}</legend>
        {addresses.isLoading ? <Skeleton className="h-20" /> : addresses.data?.length ? (
          <div role="radiogroup" aria-label={t('company.field.address')} className="grid gap-3 sm:grid-cols-2">
            {addresses.data.map((a) => (
              <button key={a.id} type="button" role="radio" aria-checked={d.address_id === a.id} onClick={() => set('address_id')(a.id)}
                className={cx('rounded-2xl border p-4 text-start transition-colors', d.address_id === a.id ? 'border-primary bg-bg ring-1 ring-ink' : 'border-line bg-bg hover:border-brass')}>
                <b className="block text-sm">{a.label || a.recipient_name}</b><span className="mt-1 block text-[13px] text-muted">{a.summary}{a.area ? `, ${a.area}` : ''}</span>
              </button>
            ))}
          </div>
        ) : <button type="button" onClick={() => setNewAddr(true)} className="w-full rounded-2xl border border-dashed border-brass bg-brass-tint/50 p-5 text-center text-sm font-medium text-brass-deep">{t('address.add_first')}</button>}
        {addresses.data?.length ? <button type="button" onClick={() => setNewAddr(true)} className="mt-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-brass-deep hover:underline"><Plus size={15} />{t('address.add')}</button> : null}
        {err('address_id') && <p className="mt-1.5 text-[13px] text-danger" role="alert">{err('address_id')}</p>}
      </fieldset>

      <fieldset className="mt-6">
        <legend className="mb-2 text-sm font-semibold">{t('company.field.spend')}</legend>
        <div role="radiogroup" aria-label={t('company.field.spend')} className="grid gap-2 sm:grid-cols-2">
          {SPEND_BANDS.map((b) => (
            <button key={b} type="button" role="radio" aria-checked={d.monthly_spend === b} onClick={() => set('monthly_spend')(b)}
              className={cx('min-h-11 rounded-2xl border px-4 py-3 text-start text-sm transition-colors', d.monthly_spend === b ? 'border-primary bg-bg font-semibold ring-1 ring-ink' : 'border-line bg-bg hover:border-brass')}>{t(`company.spend.${b}`)}</button>
          ))}
        </div>
        {err('monthly_spend') && <p className="mt-1.5 text-[13px] text-danger" role="alert">{err('monthly_spend')}</p>}
      </fieldset>

      <div className="mt-6 rounded-2xl border border-line bg-bg p-4">
        <p className="flex items-center gap-2 text-sm font-semibold"><Paperclip size={16} className="text-brass" aria-hidden />{t('company.field.document')} <span className="font-normal text-muted">({t('company.optional')})</span></p>
        <p className="mt-1 text-[13px] text-muted">{t('company.field.document_hint')}</p>
        <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp,application/pdf" className="sr-only" aria-label={t('company.field.document')} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
        <div className="mt-3 flex flex-wrap items-center gap-3">
          <Button type="button" variant="outline" size="sm" onClick={() => fileRef.current?.click()}><FileText size={15} />{file ? t('company.doc.change') : t('company.doc.choose')}</Button>
          {file && <span className="flex items-center gap-2 text-sm"><bdi className="max-w-[16rem] truncate">{file.name}</bdi><button type="button" className="inline-flex h-9 w-9 items-center justify-center rounded-full hover:bg-sand" aria-label={t('company.doc.remove')} onClick={() => { setFile(null); if (fileRef.current) fileRef.current.value = ''; }}><X size={15} /></button></span>}
          {resend?.has_document && !file && <span className="text-[13px] text-muted">{t('company.doc.kept')}</span>}
        </div>
        {fileProblem && <p className="mt-2 text-[13px] text-danger" role="alert">{t(fileProblem)}</p>}
        {serverErrors.document && <p className="mt-2 text-[13px] text-danger" role="alert">{serverErrors.document}</p>}
        <p className="mt-3 flex items-center gap-1.5 text-[12px] text-muted"><ShieldCheck size={13} aria-hidden className="text-success" />{t('company.doc.private')}</p>
      </div>

      <div className="mt-7 flex flex-wrap items-center justify-between gap-3">
        <p className="text-[13px] text-muted">{t('company.apply.review_note')}</p>
        <Button type="submit" size="lg" loading={send.isPending}>{t(resend ? 'company.apply.resend' : 'company.apply.send')}</Button>
      </div>
      <AddressWindow open={newAddr} onClose={() => setNewAddr(false)} onSaved={(a) => { setNewAddr(false); set('address_id')(a.id); void qc.invalidateQueries({ queryKey: ['addresses'] }); }} />
    </form>
  );
}

function Invitations({ items }: { items: CompanyInvitation[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const answer = useMutation({
    mutationFn: async ({ id, accept }: { id: string; accept: boolean }) => post(`/me/company/invitations/${id}/${accept ? 'accept' : 'decline'}`),
    onSuccess: async (_r, v) => { toast.push(t(v.accept ? 'company.invite.joined' : 'company.invite.declined')); await qc.invalidateQueries({ queryKey: ['company'] }); },
    onError: (e) => toast.push(errText(e, t), 'error'),
  });
  return (
    <section className="space-y-3" aria-label={t('company.invite.waiting')}>
      {items.map((i) => (
        <div key={i.id} className="flex flex-wrap items-center justify-between gap-4 rounded-[24px] border border-brass/40 bg-brass-tint/50 p-5" data-testid="company-invitation">
          <div className="flex items-center gap-3"><MailCheck size={22} className="text-brass-deep" aria-hidden />
            <div><p className="font-semibold">{t('company.invite.title', { name: i.company?.name ?? '' })}</p><p className="text-[13px] text-muted">{t('company.invite.as', { role: t(`company.role.${i.role}`) })}</p></div></div>
          <div className="flex gap-2">
            <Button size="sm" variant="ghost" disabled={answer.isPending} onClick={() => answer.mutate({ id: i.id, accept: false })}>{t('company.invite.decline')}</Button>
            <Button size="sm" loading={answer.isPending && answer.variables?.id === i.id && answer.variables.accept} onClick={() => answer.mutate({ id: i.id, accept: true })}>{t('company.invite.accept')}</Button>
          </div>
        </div>
      ))}
    </section>
  );
}

function Suspended({ company }: { company: CompanyInfo }) {
  const { t } = useI18n();
  return (
    <section className={card}>
      <div className="flex items-center gap-3"><Building2 size={22} className="text-muted" aria-hidden /><h2 className="text-2xl"><bdi>{company.name}</bdi></h2><Badge tone="warning">{t('company.suspended')}</Badge></div>
      <p className="mt-3 text-[15px] text-ink-soft">{t('company.suspended_text')}</p>
      <Link to="/account/support" className="mt-4 inline-flex min-h-11 items-center text-sm font-medium text-brass-deep hover:underline">{t('company.contact_us')}</Link>
    </section>
  );
}

/* ───────────── the company ───────────── */

type Tab = 'members' | 'account' | 'statement';

function CompanyDashboard({ company }: { company: CompanyInfo }) {
  const { t } = useI18n();
  const admin = company.can_view_account;
  const tabs: [Tab, string, ReactNode][] = [['members', t('company.tab.members'), <Users size={16} />], ...(admin ? ([['account', t('company.tab.account'), <Wallet size={16} />], ['statement', t('company.tab.statement'), <Receipt size={16} />]] as [Tab, string, ReactNode][]) : [])];
  const [tab, setTab] = useState<Tab>(admin ? 'account' : 'members');
  return (
    <>
      <section className="rounded-[28px] border border-line bg-paper p-6 sm:p-7">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="flex items-center gap-4">
            <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary text-bg" aria-hidden><Building2 size={26} /></span>
            <div><p className="eyebrow">{t('company.eyebrow')}</p><h2 className="text-[clamp(26px,3.5vw,36px)] leading-tight"><bdi>{company.name}</bdi></h2>
              <p className="text-[13px] text-muted">{t('company.field.cr')} <bdi>{company.cr_number}</bdi></p></div>
          </div>
          <div className="flex flex-wrap gap-2">
            <Badge tone="ink">{t(`company.role.${company.role ?? 'buyer'}`)}</Badge>
            {company.is_owner && <Badge tone="brass">{t('company.owner')}</Badge>}
          </div>
        </div>
        <div className="mt-5 grid gap-3 sm:grid-cols-3">
          <Fact icon={<Tag size={16} />} label={t('company.fact.prices')} value={parseFloat(company.discount_percent) > 0 ? t('company.fact.prices_value', { n: parseFloat(company.discount_percent) }) : t('company.fact.prices_special')} />
          <Fact icon={<Receipt size={16} />} label={t('company.fact.invoices')} value={t('company.fact.invoices_value')} />
          <Fact icon={<Wallet size={16} />} label={t('company.fact.on_account')} value={company.on_account.enabled ? t('company.fact.on_account_value', { days: company.on_account.terms_days }) : t('company.fact.on_account_off')} />
        </div>
        <p className="mt-4 text-[13px] text-muted">{t('company.how_to_order')}</p>
      </section>
      <div role="tablist" aria-label={t('company.eyebrow')} className="flex gap-2 overflow-x-auto pb-1">
        {tabs.map(([k, label, icon]) => (
          <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={cx('flex min-h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-medium transition-colors', tab === k ? 'border-primary bg-primary text-bg' : 'border-line bg-paper text-ink-soft hover:border-brass')}>{icon}{label}</button>
        ))}
      </div>
      <div role="tabpanel">
        {tab === 'members' && <MembersPanel company={company} />}
        {tab === 'account' && admin && <AccountPanel />}
        {tab === 'statement' && admin && <StatementPanel company={company} />}
      </div>
    </>
  );
}

function Fact({ icon, label, value }: { icon: ReactNode; label: string; value: string }) {
  return <div className="rounded-2xl bg-sand/60 p-4"><p className="flex items-center gap-1.5 text-[12px] font-medium text-muted"><span className="text-brass-deep" aria-hidden>{icon}</span>{label}</p><p className="mt-1 text-sm font-semibold">{value}</p></div>;
}

function MembersPanel({ company }: { company: CompanyInfo }) {
  const { t, date } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['company-members', company.id], queryFn: async () => (await get<{ data: CompanyMembers }>('/me/company/members')).data });
  const [phone, setPhone] = useState('');
  const [role, setRole] = useState<MemberRole>('buyer');
  const [tried, setTried] = useState(false);
  const [removing, setRemoving] = useState<CompanyMember | null>(null);
  const [leaving, setLeaving] = useState(false);
  const refresh = async () => { await qc.invalidateQueries({ queryKey: ['company-members'] }); };
  const onErr = (e: unknown) => toast.push(errText(e, t), 'error');
  const invite = useMutation({ mutationFn: async () => post('/me/company/members', { phone: qatarMobile(phone), role }), onSuccess: async () => { toast.push(t('company.members.invited')); setPhone(''); setTried(false); await refresh(); }, onError: onErr });
  const changeRole = useMutation({ mutationFn: async ({ id, r }: { id: string; r: MemberRole }) => patch(`/me/company/members/${id}`, { role: r }), onSuccess: async () => { toast.push(t('company.members.role_changed')); await refresh(); }, onError: onErr });
  const remove = useMutation({ mutationFn: async (id: string) => del(`/me/company/members/${id}`), onSuccess: async () => { toast.push(t('company.members.removed')); setRemoving(null); await refresh(); }, onError: onErr });
  const revoke = useMutation({ mutationFn: async (id: string) => del(`/me/company/invitations/${id}`), onSuccess: async () => { toast.push(t('company.members.revoked')); await refresh(); }, onError: onErr });
  const leave = useMutation({ mutationFn: async () => post('/me/company/leave'), onSuccess: async () => { toast.push(t('company.members.left')); setLeaving(false); await qc.invalidateQueries({ queryKey: ['company'] }); }, onError: onErr });
  const manage = company.can_manage_members;
  const phoneBad = !qatarMobile(phone);

  if (q.isLoading) return <Skeleton className="h-64 rounded-[28px]" />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />;
  const room = canInviteMore(q.data);
  return (
    <div className="space-y-6">
      <section className={card}>
        <div className="flex flex-wrap items-baseline justify-between gap-2"><h3 className="text-2xl">{t('company.members.title')}</h3><span className="text-[13px] text-muted">{t('company.members.count', { n: q.data.members.length, max: q.data.max_members })}</span></div>
        <ul className="mt-4 divide-y divide-line">
          {q.data.members.map((m) => (
            <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 py-3.5">
              <div className="min-w-0"><p className="font-medium"><bdi>{m.name || t('company.members.no_name')}</bdi>{m.is_me && <span className="ms-2 text-[12px] text-muted">({t('company.members.you')})</span>}</p>
                <p className="text-[13px] text-muted"><bdi dir="ltr">{m.phone}</bdi>{m.joined_at ? ` · ${t('company.members.since', { d: date(m.joined_at, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) })}` : ''}</p></div>
              <div className="flex items-center gap-2">
                {m.is_owner && <Badge tone="brass">{t('company.owner')}</Badge>}
                {manage && !m.is_owner && !m.is_me ? (
                  <Select label={t('company.members.role')} className="w-36 [&_label]:sr-only" value={m.role} disabled={changeRole.isPending} onChange={(e) => changeRole.mutate({ id: m.id, r: e.target.value as MemberRole })}>
                    {MEMBER_ROLES.map((r) => <option key={r} value={r}>{t(`company.role.${r}`)}</option>)}
                  </Select>
                ) : <Badge tone="sand">{t(`company.role.${m.role}`)}</Badge>}
                {canRemoveMember(m, company) && <button type="button" onClick={() => setRemoving(m)} className="inline-flex h-11 w-11 items-center justify-center rounded-full text-danger hover:bg-danger/10" aria-label={t('company.members.remove_label', { name: m.name ?? '' })}><Trash2 size={16} /></button>}
              </div>
            </li>
          ))}
        </ul>
        {!company.is_owner && <div className="mt-4 border-t border-line pt-4"><Button variant="ghost" size="sm" onClick={() => setLeaving(true)}><LogOut size={15} />{t('company.members.leave')}</Button></div>}
      </section>

      {manage && (
        <section className={card}>
          <h3 className="text-2xl">{t('company.members.invite_title')}</h3>
          <p className="mt-1 text-sm text-muted">{t('company.members.invite_text')}</p>
          <form className="mt-5 grid gap-3 sm:grid-cols-[minmax(0,1fr)_160px_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); setTried(true); if (!phoneBad && room && !invite.isPending) invite.mutate(); }} noValidate>
            <Input label={t('company.field.phone')} type="tel" inputMode="tel" prefix="+974" placeholder="5522 0011" value={phone} onChange={(e) => setPhone(e.target.value)} maxLength={20} error={tried && phoneBad ? t('company.err.phone') : undefined} />
            <Select label={t('company.members.role')} value={role} onChange={(e) => setRole(e.target.value as MemberRole)}>{MEMBER_ROLES.map((r) => <option key={r} value={r}>{t(`company.role.${r}`)}</option>)}</Select>
            <Button type="submit" loading={invite.isPending} disabled={!room}><Plus size={16} />{t('company.members.invite')}</Button>
          </form>
          <p className="mt-2 text-[12px] text-muted">{t(`company.role.${role}_text`)}</p>
          {!room && <div className="mt-3"><Alert tone="info">{t('company.members.full')}</Alert></div>}
          {q.data.invitations.length > 0 && (
            <div className="mt-6">
              <p className="eyebrow mb-2">{t('company.members.pending')}</p>
              <ul className="divide-y divide-line">
                {q.data.invitations.map((i) => (
                  <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div><p className="font-medium"><bdi dir="ltr">{i.phone}</bdi></p><p className="text-[13px] text-muted">{t(`company.role.${i.role}`)}{i.expires_at ? ` · ${t('company.members.expires', { d: date(i.expires_at, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) })}` : ''}</p></div>
                    <Button size="sm" variant="ghost" loading={revoke.isPending && revoke.variables === i.id} onClick={() => revoke.mutate(i.id)}>{t('company.members.revoke')}</Button>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </section>
      )}
      <ConfirmDialog open={!!removing} onClose={() => setRemoving(null)} title={t('company.members.remove_title', { name: removing?.name ?? '' })} body={t('company.members.remove_text')} confirmLabel={t('company.members.remove')} onConfirm={() => { if (removing) remove.mutate(removing.id); }} confirmDisabled={remove.isPending} />
      <ConfirmDialog open={leaving} onClose={() => setLeaving(false)} title={t('company.members.leave_title', { name: company.name })} body={t('company.members.leave_text')} confirmLabel={t('company.members.leave')} onConfirm={() => leave.mutate()} confirmDisabled={leave.isPending} />
    </div>
  );
}

function AccountPanel() {
  const { t, date } = useI18n();
  const q = useQuery({ queryKey: ['company-account'], queryFn: async () => (await get<{ data: CompanyAccount }>('/me/company/account')).data });
  if (q.isLoading) return <Skeleton className="h-72 rounded-[28px]" />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />;
  const a = q.data;
  const overdue = parseFloat(a.overdue.amount) > 0;
  const credit = parseFloat(a.credit.amount) > 0;
  const fawran = a.how_to_pay.fawran;
  const mobile = fawran?.alias_mobile ? fawranMobile(fawran.alias_mobile) : null;
  return (
    <div className="space-y-6">
      {overdue && <Alert tone="danger"><p className="font-semibold">{t('company.account.overdue_title', { amount: a.overdue.formatted })}</p><p className="mt-0.5">{t('company.account.overdue_text')}</p></Alert>}
      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label={credit ? t('company.account.credit') : t('company.account.balance')} value={credit ? a.credit.formatted : a.balance.formatted} tone={credit ? 'good' : undefined} />
        <Stat label={t('company.account.overdue')} value={a.overdue.formatted} tone={overdue ? 'bad' : undefined} />
        <Stat label={t('company.account.available')} value={a.available.formatted} sub={t('company.account.limit', { amount: a.credit_limit.formatted })} />
        <Stat label={t('company.account.terms')} value={t('company.account.terms_value', { days: a.terms_days })} sub={a.oldest_due ? t('company.account.oldest_due', { d: date(`${a.oldest_due}T12:00:00+03:00`, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) }) : undefined} />
      </section>
      {!a.on_account_enabled && <Alert tone="info">{t('company.account.on_account_off')}</Alert>}

      <section className={card}>
        <h3 className="flex items-center gap-2 text-2xl"><CalendarClock size={20} className="text-brass" aria-hidden />{t('company.account.open_orders')}</h3>
        {a.open_orders.length ? (
          <ul className="mt-4 divide-y divide-line">
            {a.open_orders.map((o) => (
              <li key={o.order_id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><Link to={`/orders/${o.order_id}`} className="font-medium text-brass-deep hover:underline"><bdi>{o.number}</bdi></Link>
                  <p className={cx('text-[13px]', o.overdue ? 'font-medium text-danger' : 'text-muted')}>{t(o.overdue ? 'company.account.was_due' : 'company.account.due', { d: date(`${o.due_date}T12:00:00+03:00`, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) })}</p></div>
                <span className="font-semibold tabular-nums">{o.left.formatted}</span>
              </li>
            ))}
          </ul>
        ) : <p className="mt-3 flex items-center gap-2 text-sm text-success"><BadgeCheck size={16} aria-hidden />{t('company.account.all_settled')}</p>}
      </section>

      <section className={card} data-testid="company-how-to-pay">
        <h3 className="flex items-center gap-2 text-2xl"><Landmark size={20} className="text-brass" aria-hidden />{t('company.account.how_to_pay')}</h3>
        <p className="mt-1 text-sm text-muted">{t('company.account.how_to_pay_text')}</p>
        {fawran && (mobile || fawran.iban) ? (
          <div className="mt-4 divide-y divide-line rounded-2xl border border-line bg-bg p-4">
            {mobile && <CopyRow label={t('fawran.mobile')} display={mobile.display} value={mobile.copy} />}
            {fawran.iban && <CopyRow label={t('fawran.iban')} display={groupIban(fawran.iban)} value={compactIban(fawran.iban)} mono />}
            {fawran.account_name && <CopyRow label={t('fawran.account_name')} display={fawran.account_name} value={fawran.account_name} ltr={false} />}
            {fawran.bank_name && <div className="py-3 last:pb-0"><p className="text-[12px] font-medium text-muted">{t('fawran.bank')}</p><p className="text-[15px] font-semibold"><bdi>{fawran.bank_name}</bdi></p></div>}
          </div>
        ) : <p className="mt-4 rounded-2xl bg-sand/60 p-4 text-sm text-ink-soft">{t('company.account.no_details')}</p>}
        <div className="mt-4 rounded-2xl border border-brass/40 bg-brass-tint/40 p-4">
          <CopyRow label={t('company.account.reference')} display={a.how_to_pay.reference} value={a.how_to_pay.reference} mono />
          <p className="mt-1 text-[13px] text-ink-soft">{a.how_to_pay.note}</p>
        </div>
      </section>
    </div>
  );
}

function Stat({ label, value, sub, tone }: { label: string; value: string; sub?: string; tone?: 'good' | 'bad' }) {
  return (
    <div className={cx('rounded-[24px] border p-5', tone === 'bad' ? 'border-danger/30 bg-danger/5' : tone === 'good' ? 'border-success/30 bg-success/5' : 'border-line bg-paper')}>
      <p className="eyebrow">{label}</p>
      <p className={cx('mt-2 font-display text-[clamp(26px,3vw,34px)] leading-none tabular-nums', tone === 'bad' && 'text-danger', tone === 'good' && 'text-success')}>{value}</p>
      {sub && <p className="mt-1.5 text-[13px] text-muted">{sub}</p>}
    </div>
  );
}

function StatementPanel({ company }: { company: CompanyInfo }) {
  const { t, date, locale } = useI18n();
  const toast = useToast();
  const months = useMemo(() => statementMonths(qatarMonth(Date.now()), 12), []);
  const [month, setMonth] = useState(months[0]);
  const [busy, setBusy] = useState<'en' | 'ar' | null>(null);
  const q = useQuery({ queryKey: ['company-statement', company.id, month], queryFn: async () => (await get<{ data: Statement }>('/me/company/statement', { month })).data, placeholderData: (p) => p });
  const monthLabel = (m: string) => date(`${m}-15T12:00:00+03:00`, { month: 'long', year: 'numeric', timeZone: 'Asia/Qatar' });
  const day = (d: string) => date(`${d}T12:00:00+03:00`, { day: 'numeric', month: 'short', timeZone: 'Asia/Qatar' });
  const download = async (lang: 'en' | 'ar') => {
    if (busy) return;
    setBusy(lang);
    try {
      const blob = await api<Blob>('/me/company/statement/pdf', { query: { month, lang }, blob: true });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = `AlBahar-statement-${company.cr_number}-${month}-${lang}.pdf`;
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 60_000);
    } catch (e) { toast.push(errText(e, t), 'error'); } finally { setBusy(null); }
  };
  const s = q.data;
  return (
    <section className={card} data-testid="company-statement">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div><h3 className="text-2xl">{t('company.statement.title')}</h3><p className="text-sm text-muted">{t('company.statement.text')}</p></div>
        <div className="flex flex-wrap items-end gap-2">
          <Select label={t('company.statement.month')} value={month} onChange={(e) => setMonth(e.target.value)} className="w-48">{months.map((m) => <option key={m} value={m}>{monthLabel(m)}</option>)}</Select>
          <Button variant="outline" onClick={() => void download(locale)} loading={busy === locale}><Download size={16} />{t('company.statement.pdf')}</Button>
          <Button variant="ghost" onClick={() => void download(locale === 'ar' ? 'en' : 'ar')} loading={busy !== null && busy !== locale}>{t(locale === 'ar' ? 'company.statement.pdf_en' : 'company.statement.pdf_ar')}</Button>
        </div>
      </div>
      {q.isLoading ? <Skeleton className="mt-6 h-48" /> : q.isError || !s ? <div className="mt-6"><ErrorState onRetry={() => void q.refetch()} /></div> : (
        <div className={cx('mt-6 transition-opacity', q.isFetching && 'opacity-60')}>
          <div className="grid gap-3 sm:grid-cols-4">
            <Fact icon={<FileText size={16} />} label={t('company.statement.opening')} value={s.opening_balance.formatted} />
            <Fact icon={<Plus size={16} />} label={t('company.statement.debits')} value={s.total_debits.formatted} />
            <Fact icon={<BadgeCheck size={16} />} label={t('company.statement.credits')} value={s.total_credits.formatted} />
            <Fact icon={<Wallet size={16} />} label={t('company.statement.closing')} value={s.closing_balance.formatted} />
          </div>
          {s.lines.length ? (
            <div className="mt-5 overflow-x-auto">
              <table className="w-full min-w-[560px] text-sm">
                <thead><tr className="border-b border-line text-start text-[12px] uppercase tracking-wide text-muted">
                  <th className="py-2 text-start font-medium">{t('company.statement.date')}</th><th className="py-2 text-start font-medium">{t('company.statement.item')}</th>
                  <th className="py-2 text-end font-medium">{t('company.statement.debit')}</th><th className="py-2 text-end font-medium">{t('company.statement.credit')}</th><th className="py-2 text-end font-medium">{t('company.statement.balance')}</th>
                </tr></thead>
                <tbody className="divide-y divide-line">
                  {s.lines.map((l, i) => (
                    <tr key={i}>
                      <td className="py-2.5 align-top text-muted">{day(l.date)}</td>
                      <td className="py-2.5 align-top"><span className="font-medium">{l.label}</span>{l.reference && <span className="text-muted"> · <bdi>{l.reference}</bdi></span>}{l.method_label && <span className="block text-[12px] text-muted">{l.method_label}</span>}</td>
                      <td className="py-2.5 text-end align-top tabular-nums">{l.direction === 'debit' ? l.amount.formatted : ''}</td>
                      <td className="py-2.5 text-end align-top tabular-nums text-success">{l.direction === 'credit' ? l.amount.formatted : ''}</td>
                      <td className="py-2.5 text-end align-top font-medium tabular-nums">{l.balance.formatted}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : <p className="mt-5 rounded-2xl bg-sand/60 p-4 text-center text-sm text-muted">{t('company.statement.empty')}</p>}
        </div>
      )}
    </section>
  );
}
