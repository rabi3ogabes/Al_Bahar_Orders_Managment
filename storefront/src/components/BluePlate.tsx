import { useId } from 'react';
import { useI18n } from '../lib/i18n';
import { cx } from '../lib/format';
import { PLATE_FIELDS, PLATE_MAX, plateDigits, plateLine, plateOutOfRange, type BluePlate as Plate, type PlateField } from '../lib/bluePlate';

/**
 * Qatar's blue building plate (docs/api/BLUE_PLATE.md): three small number boxes drawn like the plate on the wall, so the customer copies
 * what they see. Arabic digits are turned into 0-9 as they are typed; each box says its range when the number cannot be right.
 */
export function BluePlateFields({ value, onChange, errors, required }: {
  value: Record<PlateField, string>; onChange: (field: PlateField, v: string) => void; errors?: Partial<Record<PlateField, string | undefined>>; required?: boolean;
}) {
  const { t } = useI18n();
  const id = useId();
  const label: Record<PlateField, string> = { zone_number: t('address.zone'), street_number: t('address.street'), building_number: t('address.building') };
  const messages = PLATE_FIELDS.map((f) => errors?.[f] ?? (plateOutOfRange(value[f], f) ? t('address.plate_range', { field: label[f], max: PLATE_MAX[f] }) : null)).filter(Boolean) as string[];
  return (
    <fieldset aria-describedby={`${id}-hint`} data-testid="blue-plate">
      <legend className="mb-1.5 flex items-center gap-2 text-[13px] font-medium text-ink-soft">{t('address.plate_title')}{!required && <span className="font-normal text-muted">{t('address.optional')}</span>}</legend>
      <p id={`${id}-hint`} className="mb-3 text-[13px] text-muted">{t('address.plate_hint')}</p>
      {/* The plate reads the same way in both languages (zone first), like the real one on the wall. */}
      <div dir="ltr" className="rounded-2xl bg-[#1f4e9c] p-1.5 shadow-[inset_0_1px_0_rgba(255,255,255,0.25)]">
        <div className="grid grid-cols-3 divide-x divide-white/40 rounded-xl border-2 border-white/90">
          {PLATE_FIELDS.map((f) => {
            const bad = !!errors?.[f] || plateOutOfRange(value[f], f);
            return (
              <label key={f} className="flex flex-col items-center px-2 pt-2 pb-2.5 text-white">
                <span className="text-[11px] font-medium uppercase tracking-[0.12em] text-white/85" dir="auto">{label[f]}</span>
                <input
                  inputMode="numeric" autoComplete="off" enterKeyHint="next" required={required}
                  aria-invalid={bad} aria-label={`${label[f]} (1–${PLATE_MAX[f]})`} placeholder={'—'}
                  value={value[f]} onChange={(e) => onChange(f, plateDigits(e.target.value, f))}
                  className={cx('mt-1 h-11 w-full min-w-0 rounded-lg bg-white/10 text-center font-sans text-[22px] font-semibold tabular-nums text-white placeholder:text-white/40 focus:bg-white/20 focus:outline-none focus:ring-2 focus:ring-white/80', bad && 'ring-2 ring-[#ffb4a8]')}
                />
              </label>
            );
          })}
        </div>
      </div>
      {messages.length > 0 && <ul className="mt-2 space-y-1" role="alert">{messages.map((m) => <li key={m} className="text-[13px] text-danger">{m}</li>)}</ul>}
    </fieldset>
  );
}

/** "Zone 45 · Street 820 · Building 12" on a small blue chip, for the order page. Nothing when the address has no plate. */
export function BluePlateLine({ plate, className }: { plate: Plate | null | undefined; className?: string }) {
  const { t } = useI18n();
  const text = plateLine(plate, { zone: t('address.zone'), street: t('address.street'), building: t('address.building'), unit: t('address.unit_short') });
  if (!text) return null;
  return (
    <p className={cx('inline-flex max-w-full items-center gap-2 rounded-xl bg-[#1f4e9c] px-3 py-1.5 text-[13px] font-medium text-white tabular-nums', className)} data-testid="blue-plate-line">
      <span className="h-3.5 w-1 shrink-0 rounded-full bg-white/80" aria-hidden />
      <span className="sr-only">{t('address.plate_title')}: </span><bdi>{text}</bdi>
    </p>
  );
}
