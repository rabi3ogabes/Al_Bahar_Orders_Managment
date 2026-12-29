import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Banknote, Link2, Loader2, Store } from 'lucide-react';
import { ApiError, post, uuid } from '../lib/api';
import { cx } from '../lib/format';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { canSharePayLink, deadlineFormat, deliverLink, intentKeys, isolate, linkFresh, offlineMethod, switchCopy, switchToastKey, type OfflineMethod, type PayLink, type ShareDeps, type SwitchFrom } from '../lib/payFallback';
import { fawranSwitchMethod, readFawran } from '../lib/fawran';
import { useServerClockOffset } from '../lib/useServerClock';
import type { OrderDetail, PaymentSwitchResult } from '../lib/types';
import { ConfirmDialog } from './Dialogs';
import { Button } from './ui';

/** The browser's ways to hand a link over. The hidden field for the old copy command goes inside `host` so an open window's focus trap keeps it. */
function browserShare(host: HTMLElement | null): ShareDeps {
  const nav = typeof navigator !== 'undefined' ? navigator : undefined;
  return {
    share: nav?.share ? (d) => nav.share(d) : undefined,
    canShare: nav?.canShare ? (d) => nav.canShare(d) : undefined,
    writeText: nav?.clipboard?.writeText ? (s) => nav.clipboard.writeText(s) : undefined,
    legacyCopy: (s) => {
      const field = document.createElement('textarea');
      field.value = s;
      field.setAttribute('readonly', '');
      field.setAttribute('aria-hidden', 'true');
      Object.assign(field.style, { position: 'fixed', insetBlockStart: '0', opacity: '0', pointerEvents: 'none' });
      (host ?? document.body).appendChild(field);
      field.select();
      try { return document.execCommand('copy'); } finally { field.remove(); }
    },
  };
}

/**
 * After a card payment did not go through, under "Pay now": "Pay on delivery instead" (or "Pay at the showroom instead" for a pickup order)
 * behind a confirmation, and "Share a payment link" to pay from another device or let someone else pay. The server decides what is offered
 * (`offline_switch`, `can_share_payment_link`); both disappear once the order is no longer waiting for its payment.
 *
 * Returns the options (render them inside the unpaid block, under the primary pay button) and the dialog (render it unconditionally: it must
 * outlive the block, which disappears the moment the order is switched).
 *
 * A Fawran order (docs/api/FAWRAN.md) uses the same switch, offered by `fawran.can_switch_to`: its panel draws its own button from `method`
 * and `ask`, and the question says not to send a transfer. No payment link there (that is a card payment).
 */
export function usePayInstead(id: string, o: OrderDetail | undefined, { compact = false }: { compact?: boolean } = {}): { options: ReactNode; dialog: ReactNode; method: OfflineMethod | null; ask: (m: OfflineMethod, from?: HTMLElement | null) => void } {
  const { t, date } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const hintId = useId();
  const now = Date.now();
  const via: SwitchFrom = o?.payment_method === 'fawran' ? 'fawran' : 'card';
  // A Fawran deadline is the server's: its clock (`fawran.server_now`) decides whether the switch is still open.
  const offset = useServerClockOffset(via === 'fawran' ? id : null, o && via === 'fawran' ? readFawran(o)?.server_now : null);
  const method = !o ? null : via === 'fawran' ? fawranSwitchMethod(o, now + offset) : offlineMethod(o, now);
  const shareable = !!o && via === 'card' && canSharePayLink(o, now);

  /* ── Pay on delivery / at the showroom instead ── */
  const [asking, setAsking] = useState(false);
  const [asked, setAsked] = useState<OfflineMethod>('cod'); // kept while the dialog animates out
  const trigger = useRef<HTMLButtonElement>(null);
  // The button that asked (this block's, or the Fawran panel's): focus goes back to it, or to its window or page once it is gone.
  const opener = useRef<HTMLElement | null>(null);
  const home = useRef<HTMLElement | null>(null);
  const [refused, setRefused] = useState(false);
  // One key per intent ("this order, this method"): a double tap or a retry after a lost answer sends the same key.
  const keys = useRef(intentKeys(uuid));
  const toOffline = useMutation({
    mutationFn: async (m: OfflineMethod) => (await post<{ data: PaymentSwitchResult }>(`/orders/${id}/payment-method`, { payment_method: m }, { 'Idempotency-Key': keys.current.for(`${id}:${m}`) })).data,
    onSuccess: (r, m) => {
      keys.current.done();
      qc.setQueryData(['order', id], r.order);
      void qc.invalidateQueries({ queryKey: ['timeline', id] });
      void qc.invalidateQueries({ queryKey: ['orders'] });
      toast.push(t(switchToastKey(r.outcome, m, via)));
    },
    // 409: a definitive no (the order moved on, or the method is not offered any more). Trying again cannot help; closing shows the order as it is now.
    onError: (e) => { if (e instanceof ApiError && e.status === 409) setRefused(true); },
  });
  const ask = (m: OfflineMethod, from?: HTMLElement | null) => {
    // Once the order is switched this button is gone: focus then goes to the window or page it was in.
    opener.current = from ?? trigger.current;
    home.current = opener.current?.closest<HTMLElement>('[role="dialog"], main') ?? null;
    toOffline.reset();
    setRefused(false);
    setAsked(m);
    setAsking(true);
  };
  const closeAsk = () => {
    setAsking(false);
    if (refused) { setRefused(false); void qc.invalidateQueries({ queryKey: ['order', id] }); }
  };
  const copy = switchCopy(asked, via);
  // "QAR 4,250.00" never breaks across lines.
  const amount = (o?.totals.grand_total?.formatted ?? '').replace(/\s/g, '\u00a0');

  /* ── Share a payment link ── */
  const [link, setLink] = useState<PayLink | null>(null);
  const [linkError, setLinkError] = useState('');
  const [manual, setManual] = useState(false);
  const box = useRef<HTMLDivElement>(null);
  const field = useRef<HTMLInputElement>(null);
  const sharing = useRef(false);
  const makeLink = useMutation({ mutationFn: async () => (await post<{ data: PayLink }>(`/orders/${id}/payment-link`, {})).data });
  useEffect(() => { if (manual) field.current?.select(); }, [manual]);
  useEffect(() => { setLink(null); setManual(false); setLinkError(''); setAsking(false); }, [id]);

  const share = async () => {
    if (sharing.current) return;
    sharing.current = true;
    setLinkError('');
    try {
      // A link fetched a moment ago is handed out straight away, still inside the tap (some browsers allow the share sheet only then).
      const reused = linkFresh(link, Date.now());
      let l: PayLink;
      if (reused) l = link;
      else {
        try { l = await makeLink.mutateAsync(); setLink(l); } catch (e) {
          setLinkError(e instanceof ApiError ? e.message : t('error.generic'));
          if (e instanceof ApiError && e.status === 409) void qc.invalidateQueries({ queryKey: ['order', id] });
          return;
        }
      }
      const r = await deliverLink(l.url, t('order.pay_link.share_title', { n: o?.number ?? '' }), browserShare(box.current));
      if (r === 'copied') toast.push(t('order.pay_link.copied'));
      // Nothing could take it (the browser wanted a fresh tap): the next tap shares the link already in hand; failing that, it is shown to copy by hand.
      else if (r === 'failed') { if (reused) setManual(true); else toast.push(t('order.pay_link.ready'), 'info'); }
    } finally { sharing.current = false; }
  };
  const due = link?.expires_at ?? o?.payment_due_at ?? null;
  const hint = due ? t('order.pay_link.until', { time: isolate(date(due, deadlineFormat(due, now))) }) : t('order.pay_link.note');

  const options = method || shareable ? (
    <div className={cx('mt-3 flex flex-col gap-2 border-t border-warning/20 pt-3', !compact && 'sm:items-end')} data-testid="pay-instead">
      {method && (
        <Button ref={trigger} variant="outline" className={cx('w-full', !compact && 'sm:w-auto')} onClick={() => ask(method)} data-testid="pay-instead-switch">
          {method === 'cod' ? <Banknote size={16} aria-hidden /> : <Store size={16} aria-hidden />}{t(switchCopy(method).action)}
        </Button>
      )}
      {shareable && (
        <div ref={box} className={cx('flex flex-col items-center gap-1 text-center', !compact && 'sm:items-end sm:text-end')}>
          {/* A text button (the third choice): brass text, a tint on hover, 44px tall, the global brass focus ring. */}
          <button type="button" disabled={makeLink.isPending} aria-busy={makeLink.isPending || undefined} aria-describedby={hintId} onClick={() => void share()} data-testid="pay-link-share"
            className="inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-4 text-sm font-medium tracking-wide text-brass-deep underline-offset-4 transition-colors duration-200 hover:bg-brass-tint/70 hover:underline disabled:cursor-wait disabled:opacity-60">
            {makeLink.isPending ? <Loader2 size={16} className="animate-spin" aria-hidden /> : <Link2 size={16} aria-hidden />}{t('order.pay_link.share')}
          </button>
          <p id={hintId} className="max-w-sm text-xs leading-relaxed text-muted">{hint}</p>
          {linkError && <p role="alert" className="text-sm text-danger">{linkError}</p>}
          {manual && link && (
            <input ref={field} readOnly value={link.url} dir="ltr" aria-label={t('order.pay_link.field')} onFocus={(e) => e.currentTarget.select()}
              className="mt-1 h-11 w-full rounded-2xl border border-line bg-paper px-4 text-sm text-ink focus:border-brass focus:outline-none focus:ring-2 focus:ring-brass/25" />
          )}
        </div>
      )}
    </div>
  ) : null;

  const dialog = (
    <ConfirmDialog open={asking} onClose={closeAsk} destructive={false}
      title={t(copy.title)} body={t(copy.body, { amount: isolate(amount) })}
      confirmLabel={toOffline.isPending ? t('order.pay_instead.confirming') : t(copy.confirm)} confirmDisabled={refused}
      returnFocus={() => (opener.current?.isConnected ? null : home.current)}
      onConfirm={async () => { await toOffline.mutateAsync(asked); closeAsk(); }} />
  );

  return { options, dialog, method, ask };
}
