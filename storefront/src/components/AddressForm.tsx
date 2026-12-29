import { useEffect, useState, type FormEvent } from 'react';
import { ApiError, patch, post } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useI18n } from '../lib/i18n';
import type { Address } from '../lib/types';
import { latinDigits } from '../lib/format';
import { normalizePhone } from './AuthModal';
import { BluePlateFields } from './BluePlate';
import { plateNumber, type PlateField } from '../lib/bluePlate';
import { Alert, Button, Checkbox, Input, Textarea } from './ui';

/** `pinned`: the Save button row sticks to the bottom of the side window that holds the form. `onDirty` reports unsaved input. */
export function AddressForm({ initial, onSaved, onCancel, pinned, onDirty }: { initial?: Address; onSaved: (a: Address) => void; onCancel?: () => void; pinned?: boolean; onDirty?: (dirty: boolean) => void }) {
  const { t } = useI18n();
  const { user } = useAuth();
  const [v, setV] = useState({
    label: initial?.label ?? '', recipient_name: initial?.recipient_name ?? user?.name ?? '', recipient_phone: initial?.recipient_phone ?? user?.phone ?? '',
    zone_number: initial?.zone_number ?? '', street_number: initial?.street_number ?? '', building_number: initial?.building_number ?? '', unit_number: initial?.unit_number ?? '',
    area: initial?.area ?? '', landmark: initial?.landmark ?? '', instructions: initial?.instructions ?? '', is_default: initial?.is_default ?? false,
  });
  const [base] = useState(() => JSON.stringify(v));
  useEffect(() => { onDirty?.(JSON.stringify(v) !== base); }, [v, base, onDirty]);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<ApiError | null>(null);
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });
  const setPlate = (k: PlateField, value: string) => setV({ ...v, [k]: value });

  const submit = async (e: FormEvent) => {
    e.preventDefault(); if (busy) return; setBusy(true); setErr(null);
    try {
      const tr = (x: string) => x.trim() || null;
      // The plate numbers go without leading zeros ("045" → "45"), the way the server saves them; the unit keeps what was typed, in 0-9.
      const body = { ...v, zone_number: plateNumber(v.zone_number), street_number: plateNumber(v.street_number), building_number: plateNumber(v.building_number), recipient_name: v.recipient_name.trim(), recipient_phone: normalizePhone(v.recipient_phone), label: tr(v.label), unit_number: tr(latinDigits(v.unit_number)), area: tr(v.area), landmark: tr(v.landmark), instructions: tr(v.instructions) };
      const res = initial ? await patch<{ data: Address }>(`/me/addresses/${initial.id}`, body) : await post<{ data: Address }>('/me/addresses', body);
      onSaved(res.data);
    } catch (e2) { setErr(e2 instanceof ApiError ? e2 : null); } finally { setBusy(false); }
  };
  const f = (n: string) => err?.field(n);
  return (
    <form onSubmit={submit} className="space-y-4">
      {err && !Object.keys(err.errors).length && <Alert tone="danger">{err.message}</Alert>}
      <Input label={t('address.label')} value={v.label} onChange={set('label')} placeholder={t('address.label_ph')} maxLength={48} error={f('label')} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Input label={t('address.recipient')} required maxLength={120} value={v.recipient_name} onChange={set('recipient_name')} autoComplete="name" error={f('recipient_name')} />
        <Input label={t('address.phone')} required type="tel" maxLength={20} value={v.recipient_phone} onChange={set('recipient_phone')} inputMode="tel" autoComplete="tel" error={f('recipient_phone')} />
      </div>
      {/* The web form has no map pin, so the plate is how the driver finds the door: it stays required here (the app's pin makes it optional there). */}
      <BluePlateFields required value={{ zone_number: v.zone_number, street_number: v.street_number, building_number: v.building_number }} onChange={setPlate}
        errors={{ zone_number: f('zone_number'), street_number: f('street_number'), building_number: f('building_number') }} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Input label={t('address.unit')} maxLength={16} autoComplete="off" value={v.unit_number} onChange={set('unit_number')} placeholder={t('address.unit_ph')} error={f('unit_number')} />
        <Input label={t('address.area')} maxLength={120} autoComplete="address-level2" value={v.area} onChange={set('area')} error={f('area')} />
      </div>
      <Input label={t('address.landmark')} maxLength={255} autoComplete="off" value={v.landmark} onChange={set('landmark')} error={f('landmark')} />
      <Textarea label={t('address.instructions')} maxLength={500} value={v.instructions} onChange={set('instructions')} className="[&_textarea]:min-h-20" error={f('instructions')} />
      <Checkbox checked={v.is_default} onChange={(c) => setV({ ...v, is_default: c })}>{t('address.make_default')}</Checkbox>
      <div className={pinned ? 'sticky bottom-0 z-10 -mx-6 -mb-6 flex gap-3 border-t border-line bg-paper px-6 pt-4 pb-[max(16px,env(safe-area-inset-bottom))]' : 'flex gap-3 pt-1'}>
        <Button type="submit" loading={busy} block={pinned}>{pinned ? t('address.save') : t('action.save')}</Button>
        {onCancel && !pinned && <Button type="button" variant="ghost" onClick={onCancel}>{t('action.cancel')}</Button>}
      </div>
    </form>
  );
}
