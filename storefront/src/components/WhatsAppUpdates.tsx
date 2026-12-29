import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, MessageCircle } from 'lucide-react';
import { ApiError, get, put } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useWhatsAppUpdatesEnabled } from '../lib/appConfig';
import { consentBody, consentErrorKey, showAccountSwitch, showCheckoutOffer, type WhatsAppSource, type WhatsAppUpdatesStatus } from '../lib/whatsappUpdatesCore';
import { Switch } from './PushUI';
import { Button } from './ui';

const KEY = ['whatsapp-updates'];

/**
 * The customer's answer to "Order updates on WhatsApp" (docs/api/WHATSAPP_UPDATES.md). Asked only while the dashboard switch is on and
 * WhatsApp is connected (`whatsapp_updates_enabled` in /app-config): when it is off nothing is fetched and nothing shows.
 */
function useWhatsAppUpdates() {
  const enabled = useWhatsAppUpdatesEnabled();
  const { user } = useAuth();
  const qc = useQueryClient();
  const toast = useToast();
  const { t } = useI18n();
  const q = useQuery({
    queryKey: KEY, enabled: enabled && !!user, staleTime: 60_000, retry: 1,
    queryFn: async () => (await get<{ data: WhatsAppUpdatesStatus }>('/me/whatsapp-updates')).data,
  });
  const save = useMutation({
    mutationFn: async ({ on, source }: { on: boolean; source: WhatsAppSource }) => (await put<{ data: WhatsAppUpdatesStatus }>('/me/whatsapp-updates', consentBody(on, source))).data,
    onSuccess: (data) => qc.setQueryData(KEY, data),
    onError: (e) => toast.push(t(consentErrorKey(e instanceof ApiError ? e.code : undefined)), 'error'),
  });
  return { enabled: enabled && !!user, status: q.data, loading: q.isLoading, save };
}

/** Account → Notifications: one switch, the number it goes to, and the promise that it can be turned off any time. */
export function WhatsAppUpdatesCard() {
  const { t } = useI18n();
  const toast = useToast();
  const { enabled, status, save } = useWhatsAppUpdates();
  if (!enabled || !showAccountSwitch(status)) return null;
  const s = status!;
  const toggle = () => save.mutate({ on: !s.opted_in, source: 'store_account' }, { onSuccess: (d) => toast.push(t(d.opted_in ? 'wa_updates.toast_on' : 'wa_updates.toast_off')) });
  return (
    <section aria-labelledby="wa-title" className="rounded-[28px] border border-line bg-paper p-6" data-testid="wa-updates-card">
      <div className="flex items-start gap-4">
        <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-[#e7f6ec] text-[#128c4a]"><MessageCircle size={22} aria-hidden /></span>
        <div className="min-w-0 flex-1">
          <h2 id="wa-title" className="text-2xl leading-tight">{t('wa_updates.title')}</h2>
          <p id="wa-help" className="mt-1 text-sm text-ink-soft">{t('wa_updates.text')}</p>
        </div>
      </div>
      <Switch on={s.opted_in} busy={save.isPending} disabled={s.needs_phone && !s.opted_in} label={t('wa_updates.switch')} describedBy="wa-help wa-to" onToggle={toggle} />
      <p id="wa-to" className="mt-3 text-[13px] text-muted">{s.needs_phone ? t('wa_updates.needs_phone') : s.phone ? <>{t('wa_updates.sent_to_label')} <bdi dir="ltr">{s.phone}</bdi>. {t('wa_updates.off_any_time')}</> : t('wa_updates.off_any_time')}</p>
    </section>
  );
}

/** Checkout: a one-tap "yes" for customers who have not answered, never in the way of placing the order. */
export function WhatsAppCheckoutOffer({ className }: { className?: string }) {
  const { t } = useI18n();
  const { enabled, status, save } = useWhatsAppUpdates();
  const [said, setSaid] = useState(false);
  if (said && status?.opted_in) {
    return <p className={className} role="status" data-testid="wa-offer-done"><span className="flex items-start gap-2 text-[13px] text-success"><Check size={15} className="mt-0.5 shrink-0" aria-hidden />{t('wa_updates.offer_done')}</span></p>;
  }
  if (!showCheckoutOffer(enabled, status)) return null;
  return (
    <div className={`flex items-center gap-3 rounded-2xl border border-line bg-bg p-3.5 ${className ?? ''}`} data-testid="wa-offer">
      <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#e7f6ec] text-[#128c4a]"><MessageCircle size={18} aria-hidden /></span>
      <div className="min-w-0 flex-1 text-sm">
        <p className="font-semibold">{t('wa_updates.offer_title')}</p>
        <p className="text-[13px] text-ink-soft">{t('wa_updates.offer_text')}</p>
      </div>
      <Button type="button" size="sm" variant="outline" loading={save.isPending} onClick={() => save.mutate({ on: true, source: 'store_checkout' }, { onSuccess: () => setSaid(true) })}>{t('wa_updates.offer_yes')}</Button>
    </div>
  );
}
