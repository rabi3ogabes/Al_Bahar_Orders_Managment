// Qatar's blue plate (docs/api/BLUE_PLATE.md): zone 1–99, street 1–999, building 1–9999. The same rules as the server and the app.
// Pure (no imports) so it runs in plain node tests (tests/blue-plate.test.mjs).

export type PlateField = 'zone_number' | 'street_number' | 'building_number';
export interface BluePlate { zone: string | null; street: string | null; building: string | null; unit: string | null; text: string }

export const PLATE_MAX: Record<PlateField, number> = { zone_number: 99, street_number: 999, building_number: 9999 };
export const PLATE_FIELDS: PlateField[] = ['zone_number', 'street_number', 'building_number'];

/** Arabic-Indic and Persian digits become 0-9; anything that is not a digit goes; never longer than the largest number allows. */
export function plateDigits(input: string, field: PlateField): string {
  const latin = input.replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x660)).replace(/[\u06f0-\u06f9]/g, (c) => String(c.charCodeAt(0) - 0x6f0));
  return latin.replace(/\D/g, '').slice(0, String(PLATE_MAX[field]).length + 2); // room for leading zeros the server drops
}

/** The number the server will store: no leading zeros ("0045" → "45"), or '' when empty. */
export const plateNumber = (v: string): string => (v === '' ? '' : v.replace(/^0+(?=\d)/, ''));

/** Is this number out of its range? '' is fine (the plate is optional where a map pin is given). */
export function plateOutOfRange(v: string, field: PlateField): boolean {
  if (v === '') return false;
  const n = Number(plateNumber(v));
  return !Number.isInteger(n) || n < 1 || n > PLATE_MAX[field];
}

/** Which of the three numbers are missing once one of them is typed (a zone alone finds no door). */
export function plateMissing(v: Record<PlateField, string>): PlateField[] {
  const any = PLATE_FIELDS.some((f) => v[f] !== '');
  return any ? PLATE_FIELDS.filter((f) => v[f] === '') : [];
}

/** Is the plate complete and in range? */
export const plateComplete = (v: Record<PlateField, string>): boolean => PLATE_FIELDS.every((f) => v[f] !== '' && !plateOutOfRange(v[f], f));

/** "Zone 45 · Street 820 · Building 12" in the reader's words, from an address or the server's `blue_plate`. */
export function plateLine(p: { zone?: string | null; street?: string | null; building?: string | null; unit?: string | null } | null | undefined, words: { zone: string; street: string; building: string; unit: string }): string {
  if (!p) return '';
  return ([['zone', p.zone], ['street', p.street], ['building', p.building], ['unit', p.unit]] as const)
    .filter(([, v]) => v != null && String(v).trim() !== '').map(([k, v]) => `${words[k]} ${v}`).join(' · ');
}
