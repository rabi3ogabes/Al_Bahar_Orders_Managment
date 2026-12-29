// "Running low?" («قرب يخلص؟»): the pure rules of the one-tap "Reorder these" screen (tests/running-low.test.mjs). No imports, so it runs in plain node.

/** The product as the catalogue presents it (the fields the screen uses). */
export interface LowCard {
  id: string; slug: string; name: string; brand?: { id: string; name: string } | null; image?: { url: string; thumb_url?: string | null; alt?: string | null } | null;
  price?: { final: { amount: string; currency: string; formatted: string } };
}
export interface LowItem {
  product: LowCard; variant_id: string | null; quantity: number; last_ordered_on: string; due_on: string; days_left: number; due_label: string;
  basis: 'learned' | 'product' | 'category'; interval_days: number; available: boolean; note: string | null;
}
export interface LowScreen { items: LowItem[]; can_repeat: boolean; all_muted: boolean }
export interface LowPreferences { all_muted: boolean; muted_products: { product_id: string; name: string }[] }
export const DEFAULT_LOW_PREFS: LowPreferences = { all_muted: false, muted_products: [] };
export interface ReorderResult { added: number; skipped: { variant_id: string; name: string; reason: string }[] }

/** The reminder id a notification or link carried (`?r=`), if it looks like one. */
export function reminderIdFrom(search: string): string | null {
  const r = new URLSearchParams(search).get('r');
  return r && /^[0-9a-f-]{36}$/i.test(r) ? r : null;
}

/** Which rows start ticked: everything that can be bought now. */
export const initialPicks = (items: readonly LowItem[]): Record<string, number> =>
  Object.fromEntries(items.filter((i) => i.available && i.variant_id).map((i) => [i.variant_id as string, Math.max(1, i.quantity)]));

/** The body for `POST /me/running-low/reorder`: the ticked rows with their quantities (1–99). */
export function reorderBody(picks: Record<string, number>, reminderId: string | null): { items: { variant_id: string; quantity: number }[]; reminder_id?: string } {
  const items = Object.entries(picks).filter(([, q]) => q > 0).slice(0, 12).map(([variant_id, q]) => ({ variant_id, quantity: Math.min(99, Math.max(1, Math.round(q))) }));
  return reminderId ? { items, reminder_id: reminderId } : { items };
}

/** "Due in 3 days" / "Due today" / "Probably finished": a locale key and its variables. */
export function dueKey(daysLeft: number): [string, Record<string, number>] {
  if (daysLeft < 0) return ['low.overdue', {}];
  if (daysLeft === 0) return ['low.due_today', {}];
  return daysLeft === 1 ? ['low.due_tomorrow', {}] : ['low.due_in', { n: daysLeft }];
}

/** Why the store thinks so, as a locale key ("You usually buy it every 14 days"). */
export const basisKey = (b: LowItem['basis']): string => (b === 'learned' ? 'low.basis.learned' : 'low.basis.typical');

/** After "Reorder these": the toast's locale key and variables. */
export function reorderOutcome(r: ReorderResult, separator = ', '): { key: string; vars: Record<string, string | number>; tone: 'success' | 'info' } {
  if (r.added === 0) return { key: 'low.added_none', vars: {}, tone: 'info' };
  if (r.skipped.length) return { key: 'low.added_some', vars: { n: r.added, names: r.skipped.map((s) => s.name).filter(Boolean).join(separator) }, tone: 'info' };
  return { key: 'low.added_all', vars: { n: r.added }, tone: 'success' };
}
