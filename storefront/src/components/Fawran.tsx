import { useEffect, useId, useMemo, useRef, useState, type FormEvent, type ReactNode, type RefObject } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Check, CircleAlert, CircleCheck, Copy, Hourglass, ImagePlus, Landmark, MessageCircle, Send, ShieldCheck, X, XCircle } from 'lucide-react';
import { api, ApiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useNow } from '../lib/useNow';
import { useServerClockOffset } from '../lib/useServerClock';
import { LivePill } from '../lib/realtime';
import { cx, money } from '../lib/format';
import { plural } from '../lib/deals';
import { deadlineFormat, isolate, switchCopy, type OfflineMethod } from '../lib/payFallback';
import {
  amountDiffers, compactIban, draftProblems, fawranClock, fawranMobile, fawranStateOf, groupIban, hintDigits, MAX_BANK_REFERENCE, MAX_SENDER_BANK,
  MAX_SENDER_NAME, parseAmount, QATAR_BANKS, qatarLocalInput, readFawran, receiptProblem, REJECT_REASONS, rejectHintKey, REPORT_FIELDS, RECEIPT_MIMES, reportFailure,
  reportParts, serverFieldErrors, serverReported, stateView, type FawranInfo, type FawranState, type ReportDraft, type ReportField,
} from '../lib/fawran';
import type { OrderDetail } from '../lib/types';
import { Modal } from './Dialogs';
import { DrawerLink } from './drawerLink';
import { PushPrompt } from './PushUI';
import { Alert, Button, Input } from './ui';

/**
 * Fawran bank transfer (docs/api/FAWRAN.md) on the order page and in the order side window: one panel that follows `order.fawran.state`.
 *
 *  awaiting_transfer      Where to send the money (amount, Fawran mobile and/or IBAN, account name, order reference, each with a copy button),
 *                         the time left, then "I've sent the transfer", which opens the report form.
 *  awaiting_verification  "We received your transfer details": what the customer told us, and the order updating by itself (socket or poll).
 *  rejected               Why, what to do, send the details again, or pay another way while the items are still held.
 *  verified               A short success moment when it happens live, then a quiet "Paid by Fawran bank transfer".
 *  expired                The order was cancelled; whom to contact if the money was sent anyway.
 *
 * The pure rules (IBAN groups, the 4 digits, the amount, the receipt, the clock, the error words) are in lib/fawran.ts and tested there.
 */

export interface PayInsteadHandle { method: OfflineMethod | null; ask: (m: OfflineMethod, from?: HTMLElement | null) => void }

/* ───────────── what the customer sent, shown back while it is checked ───────────── */
/** The contract's `last_report` does not repeat the details sent: the page keeps them for this tab, so a reload still shows them. */
interface SentSummary { amount: string; name: string; hint: string; bank: string; reference: string; sentAt: string | null; receipt: boolean }
const memKey = (id: string) => `albahar.fawran.sent.${id}`;
function remember(id: string, s: SentSummary) { try { sessionStorage.setItem(memKey(id), JSON.stringify(s)); } catch { /* private mode */ } }
function recall(id: string): SentSummary | null {
  try { const v = sessionStorage.getItem(memKey(id)); return v ? (JSON.parse(v) as SentSummary) : null; } catch { return null; }
}

/* ───────────── copy to the clipboard ───────────── */
async function copyText(value: string): Promise<boolean> {
  try {
    if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(value); return true; }
  } catch { /* fall back below */ }
  // Older browsers and plain-http previews: a hidden field next to the button (inside any open window, so its focus trap allows it).
  const back = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  try {
    const ta = document.createElement('textarea');
    ta.value = value;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;';
    (back?.parentElement ?? document.body).appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    back?.focus({ preventScroll: true });
    return ok;
  } catch { return false; }
}

/** A value with its label and a copy button that says "Copied" for a moment (and tells a screen reader). */
export function CopyRow({ label, display, value, ltr = true, mono, big }: { label: string; display: ReactNode; value: string; ltr?: boolean; mono?: boolean; big?: boolean }) {
  const { t } = useI18n();
  const [done, setDone] = useState<'ok' | 'fail' | null>(null);
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => () => window.clearTimeout(timer.current), []);
  const copy = async () => {
    const ok = await copyText(value);
    setDone(ok ? 'ok' : 'fail');
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => setDone(null), ok ? 2200 : 6000);
  };
  return (
    <div className="py-3 first:pt-0 last:pb-0">
      <div className="flex items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[12px] font-medium text-muted">{label}</p>
          <p translate="no" className={cx('select-all font-semibold text-ink [overflow-wrap:anywhere]', big ? 'font-display text-[34px] leading-tight' : 'text-[15px]', mono && 'font-mono tracking-wide')}>
            {ltr ? <bdi dir="ltr">{display}</bdi> : <bdi>{display}</bdi>}
          </p>
        </div>
        <button type="button" onClick={() => void copy()} aria-label={t('fawran.copy_label', { label })}
          className={cx('inline-flex h-11 min-w-11 shrink-0 items-center justify-center gap-1.5 rounded-full border px-3.5 text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brass',
            done === 'ok' ? 'border-success/40 bg-success/10 text-success' : 'border-line bg-paper text-ink hover:border-primary')}>
          {done === 'ok' ? <Check size={15} aria-hidden /> : <Copy size={15} aria-hidden />}
          <span aria-hidden className="max-[359px]:sr-only">{done === 'ok' ? t('fawran.copied') : t('fawran.copy')}</span>
        </button>
      </div>
      {done === 'fail' && <p className="mt-1.5 text-[13px] text-danger">{t('fawran.copy_failed')}</p>}
      <span className="sr-only" role="status">{done === 'ok' ? t('fawran.copied_sr', { label }) : done === 'fail' ? t('fawran.copy_failed') : ''}</span>
    </div>
  );
}

/* ───────────── the clock ───────────── */
/** "27 minutes", "1 hour 5 minutes", "less than a minute", with the plural forms of each language. */
function useMinutesPhrase() {
  const { t, locale } = useI18n();
  return (minutes: number) => {
    if (minutes < 1) return t('deal.aria.lt_minute');
    const h = Math.floor(minutes / 60), m = minutes % 60;
    if (!h) return plural(t, locale, 'deal.aria.minute', m);
    const hours = plural(t, locale, 'deal.aria.hour', h);
    return m ? t('deal.aria.pair', { a: hours, b: plural(t, locale, 'deal.aria.minute', m) }) : hours;
  };
}

/**
 * The time left to report the transfer. Calm: the digits tick but are hidden from screen readers (who hear the minutes in words, and one
 * spoken notice at five minutes); the colour turns amber only for the last five minutes. When the time is up the order is read again.
 */
function Countdown({ due, startedAt, holdKey, offset, onOver }: {
  due: string; startedAt?: string | null; holdKey: 'fawran.clock.until' | 'fawran.rejected.hold'; offset: number; onOver: () => void
}) {
  const { t, date } = useI18n();
  // The server's time (the device clock corrected by `server_now`), so the countdown ends when the server's deadline does.
  const now = useNow() + offset;
  const c = fawranClock(due, now, startedAt);
  const words = useMinutesPhrase();
  const [notice, setNotice] = useState('');
  const said = useRef<string | null>(null);
  useEffect(() => {
    if (c.kind === 'over' && said.current !== 'over') { said.current = 'over'; setNotice(t('fawran.clock.over')); onOver(); }
    else if (c.urgent && said.current === null) { said.current = 'urgent'; setNotice(t('fawran.clock.aria', { t: words(c.minutes) })); }
  // Only the crossing of a threshold matters, not every tick.
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [c.kind, c.urgent]);
  useEffect(() => { said.current = null; setNotice(''); }, [due]);
  if (c.kind === 'none') return null;
  const at = isolate(date(due, deadlineFormat(due, now)));
  return (
    <div className={cx('rounded-2xl border px-4 py-3.5', c.urgent || c.kind === 'over' ? 'border-warning/40 bg-warning/8' : 'border-line bg-sand/50')} data-testid="fawran-clock">
      <div className="flex items-center justify-between gap-3">
        <p className="flex items-center gap-2 text-[13px] font-medium text-ink-soft">
          <Hourglass size={16} aria-hidden className={c.urgent ? 'text-warning' : 'text-brass-deep'} />
          {c.kind === 'over' ? t('fawran.clock.over') : t('fawran.clock.label')}
        </p>
        <p role="timer" aria-label={c.kind === 'over' ? t('fawran.clock.over') : t('fawran.clock.aria', { t: words(c.minutes) })}
          className={cx('font-display text-[28px] leading-none tabular-nums', c.urgent || c.kind === 'over' ? 'text-warning' : 'text-ink')}>
          <span aria-hidden dir="ltr">{c.kind === 'over' ? '00:00' : c.text}</span>
        </p>
      </div>
      {c.progress !== null && c.kind !== 'over' && (
        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-line/60" aria-hidden>
          <div className={cx('h-full rounded-full transition-[width] duration-1000 ease-linear', c.urgent ? 'bg-warning' : 'bg-brass')} style={{ width: `${Math.round(c.progress * 1000) / 10}%` }} />
        </div>
      )}
      <p className="mt-2.5 text-[13px] text-ink-soft">{c.kind === 'over' ? t('fawran.clock.over_text') : t(holdKey, { time: at })}</p>
      {holdKey === 'fawran.clock.until' && c.kind !== 'over' && <p className="mt-1 text-[13px] text-muted">{t('fawran.clock.what_then')}</p>}
      <span className="sr-only" role="status">{notice}</span>
    </div>
  );
}

/* ───────────── where to send it ───────────── */
function SendDetails({ info }: { info: FawranInfo }) {
  const { t } = useI18n();
  const mobile = info.pay_to.alias_mobile ? fawranMobile(info.pay_to.alias_mobile) : null;
  const iban = info.pay_to.iban;
  return (
    <div className="space-y-4">
      <div className="rounded-2xl border border-brass/40 bg-brass-tint/40 p-4">
        <CopyRow label={t('fawran.amount')} display={info.amount.formatted} value={info.amount.amount} big ltr={false} />
        <p className="mt-1 text-[13px] text-ink-soft">{t('fawran.amount_exact')}</p>
      </div>
      <div className="rounded-2xl border border-line bg-paper p-4">
        <p className="eyebrow mb-1">{t('fawran.pay_to')}</p>
        {mobile && iban && <p className="mb-2 text-[13px] text-muted">{t('fawran.either')}</p>}
        <div className="divide-y divide-line">
          {mobile && <CopyRow label={t('fawran.mobile')} display={mobile.display} value={mobile.copy} />}
          {iban && <CopyRow label={t('fawran.iban')} display={groupIban(iban)} value={compactIban(iban)} mono />}
          {info.pay_to.account_name && <CopyRow label={t('fawran.account_name')} display={info.pay_to.account_name} value={info.pay_to.account_name} ltr={false} />}
          {info.pay_to.bank_name && (
            <div className="py-3 last:pb-0">
              <p className="text-[12px] font-medium text-muted">{t('fawran.bank')}</p>
              <p className="text-[15px] font-semibold text-ink"><bdi>{info.pay_to.bank_name}</bdi></p>
            </div>
          )}
        </div>
      </div>
      {info.reference && (
        <div className="rounded-2xl border border-line bg-paper p-4">
          <CopyRow label={t('fawran.reference')} display={info.reference} value={info.reference} mono />
          <p className="mt-1 text-[13px] text-ink-soft">{t('fawran.reference_hint')}</p>
        </div>
      )}
    </div>
  );
}

/* ───────────── the report form ───────────── */
type Draft = Omit<ReportDraft, 'receipt'>;
const emptyDraft = (name: string, amount: string): Draft => ({ sender_name: name, sender_account_hint: '', sender_bank: '', bank_reference: '', reported_amount: amount, sent_at: '' });

function ReceiptPicker({ file, onChange, required, error, pickRef }: { file: File | null; onChange: (f: File | null) => void; required: boolean; error?: string; pickRef: RefObject<HTMLButtonElement> }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
  useEffect(() => () => { if (url) URL.revokeObjectURL(url); }, [url]);
  const id = useId();
  return (
    <div role="group" aria-labelledby={`${id}-l`} aria-describedby={`${id}-h${error ? ` ${id}-e` : ''}`}>
      <p id={`${id}-l`} className="mb-1 block text-[13px] font-medium text-ink-soft">{t('fawran.form.receipt')}</p>
      <p id={`${id}-h`} className="text-[13px] text-muted">{required ? t('fawran.form.receipt_required') : t('fawran.form.receipt_optional')} {t('fawran.form.receipt_rules')}</p>
      {file && url ? (
        <div className="mt-3 flex items-center gap-3 rounded-2xl border border-line bg-paper p-2.5">
          {/* A receipt of the wrong type cannot be drawn: its name is enough. */}
          {(RECEIPT_MIMES as readonly string[]).includes(file.type)
            ? <img src={url} alt={t('fawran.form.receipt_alt')} className="h-20 w-16 shrink-0 rounded-xl border border-line object-cover" />
            : <span className="flex h-20 w-16 shrink-0 items-center justify-center rounded-xl bg-sand text-muted"><CircleAlert size={20} aria-hidden /></span>}
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-medium" dir="auto">{file.name}</p>
            <p className="text-xs text-muted" dir="ltr">{file.size < 1024 * 1024 ? `${Math.max(1, Math.round(file.size / 1024))} KB` : `${(file.size / 1024 / 1024).toFixed(1)} MB`}</p>
          </div>
          <div className="flex shrink-0 flex-col gap-1 sm:flex-row">
            <Button ref={pickRef} type="button" variant="outline" className="px-4 text-[13px]" onClick={() => input.current?.click()}>{t('fawran.form.receipt_replace')}</Button>
            <Button type="button" variant="ghost-danger" className="px-4 text-[13px]" onClick={() => { onChange(null); requestAnimationFrame(() => pickRef.current?.focus()); }}><X size={15} aria-hidden />{t('fawran.form.receipt_remove')}</Button>
          </div>
        </div>
      ) : (
        <button ref={pickRef} type="button" onClick={() => input.current?.click()}
          className={cx('mt-3 flex min-h-24 w-full flex-col items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed px-4 py-4 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brass',
            error ? 'border-danger/60 text-danger' : 'border-line text-ink-soft hover:border-brass hover:text-ink')}>
          <ImagePlus size={22} aria-hidden />{t('fawran.form.receipt_add')}
        </button>
      )}
      <input ref={input} type="file" accept={RECEIPT_MIMES.join(',')} hidden data-testid="fawran-receipt-input" tabIndex={-1}
        onChange={(e) => { const f = e.target.files?.[0] ?? null; e.target.value = ''; if (f) onChange(f); }} />
      {error && <p id={`${id}-e`} role="alert" className="mt-1.5 text-[13px] text-danger">{error}</p>}
    </div>
  );
}

function ReportForm({ o, info, offset, draft, setDraft, file, setFile, onSent, onClosed }: {
  o: OrderDetail; info: FawranInfo; offset: number; draft: Draft; setDraft: (d: Draft) => void; file: File | null; setFile: (f: File | null) => void
  onSent: (summary: SentSummary) => void; onClosed: (key: string) => void
}) {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const words = useMinutesPhrase();
  const [attempted, setAttempted] = useState(false);
  const [serverErr, setServerErr] = useState<Partial<Record<ReportField, string>>>({});
  const [formError, setFormError] = useState('');
  const busy = useRef(false);
  const refs = useRef<Partial<Record<ReportField, HTMLElement | null>>>({});
  const pickRef = useRef<HTMLButtonElement>(null);
  const banks = useId();
  const nowMs = Date.now() + offset; // the server's time: "not in the future" and the picker's latest time follow it

  const problems = attempted ? draftProblems({ ...draft, receipt: file }, { requireReceipt: info.require_receipt, nowMs }) : {};
  const err = (f: ReportField): string | undefined => serverErr[f] ?? (problems[f] ? t(problems[f]!) : undefined);
  const set = (f: keyof Draft, v: string) => { setDraft({ ...draft, [f]: v }); if (serverErr[f]) setServerErr({ ...serverErr, [f]: undefined }); };
  const focus = (f: ReportField) => (f === 'receipt' ? pickRef.current : refs.current[f])?.focus();

  const send = useMutation({
    mutationFn: async () => {
      const form = new FormData();
      for (const [k, v] of reportParts({ ...draft, receipt: file })) form.append(k, v);
      if (file) form.append('receipt', file);
      // No Idempotency-Key: the contract does not name one, and a second report is refused by the server (409) while one is under review.
      const r = await api<{ data?: OrderDetail } & Partial<OrderDetail>>(`/orders/${o.id}/fawran-transfer`, { method: 'POST', form });
      return (r?.data ?? r) as OrderDetail | undefined;
    },
    onSuccess: (data) => {
      const sent = new Map(reportParts({ ...draft, receipt: null }));
      const amount = sent.get('reported_amount') ?? '';
      onSent({
        amount: parseAmount(amount) ? money(parseFloat(amount), info.amount.currency, locale) : amount,
        name: sent.get('sender_name') ?? '', hint: sent.get('sender_account_hint') ?? '', bank: sent.get('sender_bank') ?? '',
        reference: sent.get('bank_reference') ?? '', sentAt: sent.get('sent_at') ?? null, receipt: !!file,
      });
      // The answer is the order as it is now: show it at once, then read it again with its timeline.
      if (data && typeof data === 'object' && Array.isArray((data as OrderDetail).items)) qc.setQueryData(['order', o.id], data);
      void qc.invalidateQueries({ queryKey: ['order', o.id] });
      void qc.invalidateQueries({ queryKey: ['orders'] });
      void qc.invalidateQueries({ queryKey: ['timeline', o.id] });
    },
    onError: (e) => {
      const status = e instanceof ApiError ? e.status : -1;
      const code = e instanceof ApiError ? e.code : 'error';
      const f = reportFailure(status, code);
      if (f.refresh) void qc.invalidateQueries({ queryKey: ['order', o.id] });
      if (f.close) { onClosed(f.key); return; }
      if (status === 422 && e instanceof ApiError) {
        const fields = serverFieldErrors(e.errors);
        setServerErr(fields);
        const first = REPORT_FIELDS.find((x) => fields[x]);
        setFormError(first ? t('fawran.err.check_fields') : e.message || t(f.key));
        if (first) requestAnimationFrame(() => focus(first));
        return;
      }
      if (status === 429 && e instanceof ApiError) {
        const s = Number(e.body?.context?.seconds ?? e.body?.context?.retry_after);
        setFormError(Number.isFinite(s) && s > 0 ? t('fawran.err.busy_wait', { t: words(Math.ceil(s / 60)) }) : t(f.key));
        return;
      }
      setFormError(t(f.key));
    },
    onSettled: () => { busy.current = false; },
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (busy.current || send.isPending) return;
    setAttempted(true);
    const p = draftProblems({ ...draft, receipt: file }, { requireReceipt: info.require_receipt, nowMs: Date.now() + offset });
    const first = REPORT_FIELDS.find((f) => p[f]);
    if (first) { setFormError(t('fawran.err.check_fields')); focus(first); return; }
    setFormError('');
    busy.current = true;
    send.mutate();
  };
  const differs = amountDiffers(draft.reported_amount, info.amount.amount);
  // A picture of the wrong kind or too large is said at once, not only on sending.
  const pickedProblem = file ? receiptProblem(file, info.require_receipt) : null;
  const fieldRef = (f: ReportField) => (el: HTMLElement | null) => { refs.current[f] = el; };

  return (
    <form onSubmit={submit} noValidate className="space-y-5" data-testid="fawran-report-form" aria-busy={send.isPending}>
      <div className="-mt-2 space-y-1">
        <p className="text-sm font-medium text-ink"><bdi>{t('fawran.form.for', { n: o.number, amount: isolate(info.amount.formatted) })}</bdi></p>
        <p className="text-sm text-muted">{t('fawran.form.intro')}</p>
      </div>
      <Input ref={fieldRef('sender_name')} data-autofocus label={t('fawran.form.sender_name')} value={draft.sender_name} onChange={(e) => set('sender_name', e.target.value)}
        autoComplete="name" maxLength={MAX_SENDER_NAME} required aria-required error={err('sender_name')} />
      <Input ref={fieldRef('sender_account_hint')} label={t('fawran.form.hint4')} value={draft.sender_account_hint} onChange={(e) => set('sender_account_hint', hintDigits(e.target.value))}
        inputMode="numeric" pattern="[0-9]{4}" maxLength={4} autoComplete="off" dir="ltr" placeholder="••••" required aria-required
        className="[&_input]:max-w-40 [&_input]:font-mono [&_input]:text-lg [&_input]:tracking-[0.4em]" hint={t('fawran.form.hint4_help')} error={err('sender_account_hint')} />
      <div>
        <Input ref={fieldRef('reported_amount')} label={`${t('fawran.form.amount')} (${info.amount.currency})`} value={draft.reported_amount} onChange={(e) => set('reported_amount', e.target.value)}
          inputMode="decimal" autoComplete="off" dir="ltr" required aria-required className="[&_input]:max-w-52 [&_input]:tabular-nums" error={err('reported_amount')} />
        {differs && !err('reported_amount') && <p role="status" className="mt-1.5 flex items-start gap-1.5 text-[13px] text-warning"><CircleAlert size={15} aria-hidden className="mt-px shrink-0" />{t('fawran.form.amount_differs', { amount: isolate(info.amount.formatted) })}</p>}
      </div>
      <Input ref={fieldRef('sender_bank')} label={t('fawran.form.bank')} value={draft.sender_bank} onChange={(e) => set('sender_bank', e.target.value)}
        list={banks} maxLength={MAX_SENDER_BANK} autoComplete="off" error={err('sender_bank')} />
      <datalist id={banks}>{QATAR_BANKS.map((b) => <option key={b.en} value={locale === 'ar' ? b.ar : b.en} />)}</datalist>
      <Input ref={fieldRef('bank_reference')} label={t('fawran.form.reference')} value={draft.bank_reference} onChange={(e) => set('bank_reference', e.target.value)}
        maxLength={MAX_BANK_REFERENCE} autoComplete="off" autoCapitalize="characters" spellCheck={false} dir="ltr" className="[&_input]:font-mono" hint={t('fawran.form.reference_help')} error={err('bank_reference')} />
      <Input ref={fieldRef('sent_at')} type="datetime-local" label={t('fawran.form.sent_at')} value={draft.sent_at} onChange={(e) => set('sent_at', e.target.value)}
        max={qatarLocalInput(nowMs)} hint={t('fawran.form.sent_at_help')} error={err('sent_at')} className="[&_input]:max-w-72" />
      <ReceiptPicker file={file} onChange={(f) => { setFile(f); if (serverErr.receipt) setServerErr({ ...serverErr, receipt: undefined }); }} required={info.require_receipt}
        pickRef={pickRef} error={err('receipt') ?? (pickedProblem ? t(pickedProblem) : undefined)} />
      {/* "Check the details" goes once every marked field is fixed; any other message stays until the next send. */}
      {formError && (formError !== t('fawran.err.check_fields') || REPORT_FIELDS.some((f) => err(f))) && <Alert tone="danger">{formError}</Alert>}
      <Button type="submit" size="lg" block loading={send.isPending} disabled={send.isPending}><Send size={17} aria-hidden />{t('fawran.form.submit')}</Button>
    </form>
  );
}

/* ───────────── the states ───────────── */
function Shell({ tone, icon, eyebrow = true, title, text, children, headingRef, compact, testState }: {
  tone: 'brass' | 'warning' | 'success' | 'danger' | 'muted'; icon: ReactNode; eyebrow?: boolean; title: string; text?: ReactNode; children?: ReactNode
  headingRef: RefObject<HTMLHeadingElement>; compact?: boolean; testState: FawranState
}) {
  const { t } = useI18n();
  const id = useId();
  const H = compact ? 'h3' : 'h2';
  const ring = { brass: 'border-brass/40', warning: 'border-warning/35', success: 'border-success/35', danger: 'border-danger/35', muted: 'border-line' }[tone];
  const disc = { brass: 'bg-brass-tint text-brass-deep', warning: 'bg-warning/12 text-warning', success: 'bg-success/12 text-success', danger: 'bg-danger/10 text-danger', muted: 'bg-sand text-muted' }[tone];
  return (
    <section className={cx('rise rounded-3xl border bg-paper shadow-soft', ring, compact ? 'p-5' : 'p-5 sm:p-7')} data-testid="fawran-panel" data-state={testState} aria-labelledby={id}>
      <div className="flex items-start gap-4">
        <span className={cx('flex h-12 w-12 shrink-0 items-center justify-center rounded-full', disc)} aria-hidden>{icon}</span>
        <div className="min-w-0 flex-1">
          {eyebrow && <p className="eyebrow flex items-center gap-1.5"><Landmark size={13} aria-hidden />{t('fawran.eyebrow')}</p>}
          <H ref={headingRef} id={id} tabIndex={-1} className={cx('mt-1 font-display leading-tight outline-none', compact ? 'text-2xl' : 'text-[clamp(26px,3.4vw,34px)]')}>{title}</H>
          {text && <p className="mt-1.5 text-[15px] text-ink-soft">{text}</p>}
        </div>
      </div>
      {children && <div className="mt-5">{children}</div>}
    </section>
  );
}

function StepHead({ n, title, done }: { n: number; title: string; done?: boolean }) {
  return (
    <h4 className="mb-3 flex items-center gap-2.5 text-[15px] font-semibold text-ink">
      <span aria-hidden className={cx('flex h-7 w-7 items-center justify-center rounded-full text-[13px] font-semibold', done ? 'bg-success text-white' : 'bg-primary text-on-primary')}>{done ? <Check size={14} /> : n}</span>
      {title}
    </h4>
  );
}

/** The three steps of a payment under review: sent, being confirmed with the bank (now), the order prepared. */
function Track() {
  const { t } = useI18n();
  const steps = [{ k: 'fawran.track.sent', s: 'done' }, { k: 'fawran.track.checking', s: 'now' }, { k: 'fawran.track.preparing', s: 'next' }] as const;
  return (
    <ol aria-label={t('fawran.track.label')} className="grid gap-2.5 sm:grid-cols-3">
      {steps.map((x) => (
        <li key={x.k} aria-current={x.s === 'now' ? 'step' : undefined} className={cx('flex items-center gap-2.5 rounded-2xl border px-3.5 py-3 text-[13px] font-medium',
          x.s === 'done' ? 'border-success/30 bg-success/8 text-success' : x.s === 'now' ? 'border-warning/35 bg-warning/8 text-ink' : 'border-line text-muted')}>
          <span aria-hidden className={cx('flex h-6 w-6 shrink-0 items-center justify-center rounded-full', x.s === 'done' ? 'bg-success text-white' : x.s === 'now' ? 'fawran-wait bg-warning text-white' : 'border border-line')}>
            {x.s === 'done' ? <Check size={13} /> : x.s === 'now' ? <Hourglass size={12} /> : null}
          </span>
          {t(x.k)}
        </li>
      ))}
    </ol>
  );
}

function SentDetails({ o, info }: { o: OrderDetail; info: FawranInfo }) {
  const { t, date, locale } = useI18n();
  // The server's record of what was reported comes first; what this browser sent is only for a server that does not say.
  const r = info.last_report;
  const mem = serverReported(r) ? null : recall(o.id);
  const amount = r?.reported_amount
    ? (typeof r.reported_amount === 'object' ? r.reported_amount.formatted : money(parseFloat(r.reported_amount), info.amount.currency, locale))
    : mem?.amount ?? '';
  const name = r?.sender_name ?? mem?.name ?? '';
  const hint = r?.sender_account_hint ?? mem?.hint ?? '';
  const bank = r?.sender_bank ?? mem?.bank ?? '';
  const ref = r?.bank_reference ?? mem?.reference ?? '';
  const sentAt = r?.sent_at ?? mem?.sentAt ?? null;
  const receipt = r?.has_receipt ?? mem?.receipt ?? false;
  const rows: [string, ReactNode][] = [];
  if (amount) rows.push([t('fawran.verify.amount'), <bdi key="a">{amount}</bdi>]);
  if (name || hint) rows.push([t('fawran.verify.from'), <bdi key="f">{name && hint ? t('fawran.verify.from_value', { name: isolate(name), hint: isolate(hint) }) : name || hint}</bdi>]);
  if (bank) rows.push([t('fawran.bank'), <bdi key="b">{bank}</bdi>]);
  if (ref) rows.push([t('fawran.verify.reference'), <bdi key="r" dir="ltr" className="font-mono">{ref}</bdi>]);
  if (sentAt) rows.push([t('fawran.verify.sent_at'), date(sentAt)]);
  if (receipt) rows.push([t('fawran.verify.receipt'), <span key="c" className="inline-flex items-center gap-1 text-success"><Check size={14} aria-hidden />{t('fawran.verify.receipt_attached')}</span>]);
  if (!rows.length) return null;
  return (
    <div className="rounded-2xl border border-line bg-sand/40 p-4">
      <p className="eyebrow mb-2">{t('fawran.verify.you_told')}</p>
      <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
        {rows.map(([k, v]) => (
          <div key={k} className="contents">
            <dt className="text-muted">{k}</dt>
            <dd className="font-medium text-ink [overflow-wrap:anywhere]">{v}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}

/* ───────────── the panel ───────────── */
const dangerLabel = 'text-[11px] font-semibold uppercase tracking-[0.18em] text-danger';
export function FawranPanel({ o, compact, payInstead }: { o: OrderDetail; compact?: boolean; payInstead: PayInsteadHandle }) {
  const { t, date } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const qc = useQueryClient();
  const state = fawranStateOf(o);
  const info = readFawran(o);
  const offset = useServerClockOffset(o.id, info?.server_now);
  const heading = useRef<HTMLHeadingElement>(null);
  const switchBtn = useRef<HTMLButtonElement>(null);
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState<Draft>(() => emptyDraft(user?.name ?? '', info?.amount.amount ?? ''));
  const [file, setFile] = useState<File | null>(null);
  const [notice, setNotice] = useState('');
  const [announce, setAnnounce] = useState('');
  const [celebrate, setCelebrate] = useState(false);
  const focusNext = useRef(false);
  const prev = useRef<FawranState | null>(state);
  const L = compact ? DrawerLink : Link;

  // A change of state while the page is open (the team confirmed or refused the transfer, the time ran out) is said aloud, and a confirmed
  // transfer gets its moment. Focus moves only after the customer's own action (sending the form), to the new heading.
  useEffect(() => {
    if (state === prev.current) return;
    const was = prev.current;
    prev.current = state;
    if (!state) return;
    setAnnounce(t(stateView(state).announce));
    if (state === 'verified' && was) setCelebrate(true);
    if (state !== 'awaiting_transfer' && state !== 'rejected') setNotice('');
    if (focusNext.current) { focusNext.current = false; requestAnimationFrame(() => heading.current?.focus()); }
  }, [state, t]);

  if (!state) return null;
  const view = stateView(state);
  const refresh = () => void qc.invalidateQueries({ queryKey: ['order', o.id] });
  const H = compact ? 'h3' : 'h2';
  const help = (
    <L to="/account/support" className="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-sm font-medium text-brass-deep hover:bg-sand hover:underline">
      <MessageCircle size={15} aria-hidden />{t('fawran.contact')}
    </L>
  );
  const switchOption = payInstead.method ? (
    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-line px-4 py-2.5">
      <span className="text-sm text-ink-soft">{t('fawran.switch_intro')}</span>
      <Button ref={switchBtn} type="button" variant="ghost" className="-me-3 px-4 text-brass-deep" data-testid="fawran-switch"
        onClick={() => payInstead.ask(payInstead.method!, switchBtn.current)}>{t(switchCopy(payInstead.method).action)}</Button>
    </div>
  ) : null;
  // The details typed stay while the window is closed and opened again; the amount and the name are filled in the first time.
  const openForm = () => {
    if (info && (!draft.reported_amount || !draft.sender_name)) setDraft({ ...draft, reported_amount: draft.reported_amount || info.amount.amount, sender_name: draft.sender_name || user?.name || '' });
    setNotice('');
    setOpen(true);
  };

  let body: ReactNode;
  if (!info) {
    // Without the block (an older server): only the words of the state.
    body = (
      <Shell tone={view.tone} compact={compact} headingRef={heading} testState={state} title={t(view.title)} text={t(view.text)}
        icon={state === 'verified' ? <CircleCheck size={24} /> : state === 'rejected' || state === 'expired' ? <XCircle size={24} /> : <Landmark size={22} />}>
        {help}
      </Shell>
    );
  } else if (state === 'awaiting_transfer') {
    const closed = !info.can_report;
    body = (
      <Shell tone="brass" compact={compact} headingRef={heading} testState={state} icon={<Landmark size={22} />} title={t('fawran.send.title')} text={t('fawran.send.text')}>
        <div className="space-y-6">
          {notice && <Alert tone="danger">{notice}</Alert>}
          {closed ? (
            <div className="space-y-3">
              <Alert tone="warning">{t('fawran.err.window_passed')}</Alert>
              {help}
            </div>
          ) : (
            <>
              {info.report_due_at && <Countdown key={info.report_due_at} due={info.report_due_at} startedAt={o.placed_at} holdKey="fawran.clock.until" offset={offset} onOver={refresh} />}
              <div>
                <StepHead n={1} title={t('fawran.step.send')} />
                <SendDetails info={info} />
              </div>
              <div>
                <StepHead n={2} title={t('fawran.step.tell')} />
                <Button size="lg" block onClick={openForm} data-testid="fawran-sent"><Send size={17} aria-hidden />{t('fawran.sent_cta')}</Button>
                <p className="mt-2.5 text-[13px] text-muted">{info.require_receipt ? t('fawran.sent_hint') : t('fawran.sent_hint_optional')}</p>
              </div>
              {switchOption}
            </>
          )}
        </div>
      </Shell>
    );
  } else if (state === 'awaiting_verification') {
    body = (
      <Shell tone="warning" compact={compact} headingRef={heading} testState={state} icon={<ShieldCheck size={24} />} title={t('fawran.verify.title')} text={t('fawran.verify.text')}>
        <div className="space-y-4">
          <Track />
          {info.last_report?.submitted_at && <p className="text-[13px] text-muted">{t('fawran.verify.sent_on', { when: isolate(date(info.last_report.submitted_at)) })}</p>}
          <SentDetails o={o} info={info} />
          <div className="flex flex-wrap items-center gap-2 text-[13px] text-ink-soft"><span>{t('fawran.verify.safe')}</span><LivePill /></div>
          {!compact && <PushPrompt />}
        </div>
      </Shell>
    );
  } else if (state === 'rejected') {
    const r = info.last_report;
    const code = r?.reject_reason ?? null;
    const reason = r?.reject_reason_label || t(`fawran.reason.${code && (REJECT_REASONS as readonly string[]).includes(code) ? code : 'other'}`);
    body = (
      <Shell tone="danger" compact={compact} headingRef={heading} testState={state} icon={<XCircle size={24} />} title={t('fawran.rejected.title')} text={t('fawran.rejected.text')}>
        <div className="space-y-5">
          {notice && <Alert tone="danger">{notice}</Alert>}
          <dl className="space-y-3 rounded-2xl border border-danger/25 bg-danger/5 p-4 text-sm">
            <div><dt className={dangerLabel}>{t('fawran.rejected.reason')}</dt><dd className="mt-1 font-semibold text-ink" dir="auto">{reason}</dd></div>
            {r?.review_note && <div><dt className={dangerLabel}>{t('fawran.rejected.note')}</dt><dd className="mt-1 text-ink [overflow-wrap:anywhere]" dir="auto">“{r.review_note}”</dd></div>}
          </dl>
          <div>
            <p className="mb-1 text-[13px] font-semibold text-ink">{t('fawran.rejected.next')}</p>
            <p className="text-sm text-ink-soft">{t(rejectHintKey(code), { amount: isolate(info.amount.formatted) })}</p>
          </div>
          {info.can_report ? (
            <div className="space-y-3">
              {info.report_due_at && <Countdown key={info.report_due_at} due={info.report_due_at} holdKey="fawran.rejected.hold" offset={offset} onOver={refresh} />}
              <Button size="lg" block onClick={openForm} data-testid="fawran-again"><Send size={17} aria-hidden />{t('fawran.rejected.again')}</Button>
              <details className="group rounded-2xl border border-line">
                <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 px-4 py-2.5 text-sm font-medium text-ink [&::-webkit-details-marker]:hidden">
                  {t('fawran.pay_to')}<span aria-hidden className="text-lg leading-none text-muted transition-transform group-open:rotate-45">+</span>
                </summary>
                <div className="px-4 pb-4"><SendDetails info={info} /></div>
              </details>
            </div>
          ) : <Alert tone="warning">{t('fawran.rejected.closed')}</Alert>}
          {switchOption}
          {help}
        </div>
      </Shell>
    );
  } else if (state === 'verified') {
    body = celebrate ? (
      <section className="rise flex flex-col items-center rounded-3xl border border-success/30 bg-[linear-gradient(135deg,color-mix(in_srgb,var(--success)_10%,var(--paper)),var(--paper))] px-6 py-10 text-center shadow-soft"
        data-testid="fawran-panel" data-state={state} aria-labelledby="fawran-h-verified">
        <span className="fawran-pop flex h-20 w-20 items-center justify-center rounded-full bg-success text-white" aria-hidden>
          <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round"><path className="fawran-draw" d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        </span>
        <H ref={heading} id="fawran-h-verified" tabIndex={-1} className="mt-5 font-display text-[clamp(28px,4vw,40px)] leading-tight outline-none">{t('fawran.done.title')}</H>
        <p className="mt-2 max-w-md text-ink-soft">{t('fawran.done.text')}</p>
        <p className="mt-3 text-sm font-medium text-success"><bdi>{info.amount.formatted}</bdi> · {t('fawran.done.compact')}</p>
      </section>
    ) : (
      <div className="flex flex-wrap items-center gap-2.5 rounded-2xl border border-success/30 bg-success/8 px-4 py-3 text-sm text-success" data-testid="fawran-panel" data-state={state}>
        <CircleCheck size={18} aria-hidden /><span className="font-medium">{t('fawran.done.compact')}</span><span className="text-ink-soft">· <bdi>{info.amount.formatted}</bdi></span>
      </div>
    );
  } else {
    body = (
      <Shell tone="muted" compact={compact} headingRef={heading} testState={state} icon={<XCircle size={24} />} title={t('fawran.expired.title')} text={t('fawran.expired.text')}>
        <div className="space-y-2">
          <p className="text-sm text-ink-soft">{t('fawran.expired.paid')}</p>
          {help}
        </div>
      </Shell>
    );
  }

  return (
    <>
      {/* One region for every state, there before it changes, so a screen reader hears the change. */}
      <span className="sr-only" role="status" aria-live="polite">{announce}</span>
      {body}
      {info && (state === 'awaiting_transfer' || state === 'rejected') && (
        <Modal open={open} onClose={() => setOpen(false)} title={t('fawran.form.title')} wide>
          <ReportForm o={o} info={info} offset={offset} draft={draft} setDraft={setDraft} file={file} setFile={setFile}
            onSent={(sent) => {
              remember(o.id, sent);
              toast.push(t('fawran.sent_toast'));
              setDraft(emptyDraft(draft.sender_name, info.amount.amount)); setFile(null); setNotice('');
              focusNext.current = true; setOpen(false);
            }}
            onClosed={(key) => { setNotice(t(key)); setOpen(false); refresh(); }} />
        </Modal>
      )}
    </>
  );
}
