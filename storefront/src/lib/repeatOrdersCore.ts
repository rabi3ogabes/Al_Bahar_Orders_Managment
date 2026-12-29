// Repeat orders («طلب متكرر», subscribe & save): the pure rules the store follows (tests/repeat-orders.test.mjs). No imports, so it runs in plain node.
// The server decides everything that matters (prices, the saving, what can be paid how, the dates); these only shape what the customer sees and sends.

export interface RepeatMoney { amount: string; currency: string; formatted: string }
export type RepeatStatus = 'active' | 'paused' | 'cancelled';
export type SlotWindow = 'any' | 'morning' | 'afternoon' | 'evening';
export type FulfillmentType = 'delivery' | 'pickup';

/** What the store offers (`GET /repeat-orders/config`). */
export interface RepeatConfig {
  enabled: boolean; discount_percent: number; frequencies: number[]; windows: SlotWindow[];
  reminder_time: string; place_time: string; max_per_customer: number;
}

/** Until the server has answered: off, so nothing is offered that the owner has not switched on. */
export const DEFAULT_REPEAT_CONFIG: RepeatConfig = {
  enabled: false, discount_percent: 0, frequencies: [1, 2, 4, 6, 8], windows: ['any', 'morning', 'afternoon', 'evening'], reminder_time: '18:00', place_time: '08:00', max_per_customer: 5,
};

export interface RepeatLine {
  variant_id: string; product_id: string; name: string; variant_name: string | null; sku: string | null; image_url: string | null;
  quantity: number; unit_price: RepeatMoney | null; line_total: RepeatMoney | null; available: boolean;
}
export interface RepeatEstimate { subtotal: RepeatMoney; repeat_saving: RepeatMoney; other_discounts: RepeatMoney; delivery_fee: RepeatMoney; total: RepeatMoney; discount_percent: number }
export interface PayChoice { code: string; available: boolean; reason: string | null }
export interface RepeatPreview {
  estimate: RepeatEstimate; payment_methods: PayChoice[]; unavailable: { variant_id: string; name: string; requested: number; available: number }[];
  warnings: { code: string; message: string }[]; next_dates: string[];
}
export interface RepeatRun {
  date: string; status: 'placed' | 'partial' | 'skipped' | 'failed'; status_label: string; reason: string | null; reason_label: string | null;
  order: { id: string; number: string } | null; missing: { name: string; requested: number; placed: number }[]; total: RepeatMoney | null;
}
export interface RepeatPlan {
  id: string; status: RepeatStatus; status_label: string; frequency_weeks: number; frequency_label: string;
  next_date: string; next_date_label: string; next_dates: string[]; fulfillment_type: FulfillmentType; slot_window: SlotWindow; slot_window_label: string;
  address: { id: string; label: string | null; line: string } | null; branch: { id: string; name: string } | null;
  payment_method: string; payment_method_label: string; discount_percent: number; items: RepeatLine[];
  estimate: { items_total: RepeatMoney; saving: RepeatMoney; total_before_delivery: RepeatMoney; last_total: RepeatMoney | null };
  paused_reason: string | null; attention: string | null; consecutive_failures: number;
  last_order: { id: string; number: string; status: string; placed_at: string } | null; can_edit: boolean; created_at: string; history?: RepeatRun[];
}
export interface RepeatDraft extends RepeatConfig {
  items: RepeatLine[]; skipped: { name: string }[]; fulfillment_type: FulfillmentType; address_id: string | null; branch_id: string | null;
  payment_method: string | null; frequency_weeks: number; start_date: string; slot_window: SlotWindow; source: 'order' | 'cart' | 'items'; source_order_id: string | null;
  addresses: { id: string; label: string | null; line: string; is_default: boolean }[]; pickup_branches: { id: string; name: string }[]; preview: RepeatPreview;
}

/** The set-up / edit sheet's state. */
export interface RepeatForm {
  items: { variant_id: string; quantity: number; name: string; image_url: string | null; variant_name: string | null }[];
  frequency_weeks: number; start_date: string; fulfillment_type: FulfillmentType; address_id: string | null; branch_id: string | null;
  slot_window: SlotWindow; payment_method: string | null; source_order_id?: string | null;
}

export const formFromDraft = (d: RepeatDraft): RepeatForm => ({
  items: d.items.map((l) => ({ variant_id: l.variant_id, quantity: l.quantity, name: l.name, image_url: l.image_url, variant_name: l.variant_name })),
  frequency_weeks: d.frequency_weeks, start_date: d.start_date, fulfillment_type: d.fulfillment_type, address_id: d.address_id, branch_id: d.branch_id,
  slot_window: d.slot_window, payment_method: d.payment_method, source_order_id: d.source_order_id,
});

export const formFromPlan = (p: RepeatPlan): RepeatForm => ({
  items: p.items.map((l) => ({ variant_id: l.variant_id, quantity: l.quantity, name: l.name, image_url: l.image_url, variant_name: l.variant_name })),
  frequency_weeks: p.frequency_weeks, start_date: p.next_date, fulfillment_type: p.fulfillment_type, address_id: p.address?.id ?? null, branch_id: p.branch?.id ?? null,
  slot_window: p.slot_window, payment_method: p.payment_method,
});

/** Tomorrow in Qatar (the earliest first date), as Y-m-d. */
export function tomorrowInQatar(now: Date = new Date()): string {
  const qatar = new Date(now.getTime() + 3 * 3600_000); // Qatar keeps UTC+3 all year
  qatar.setUTCDate(qatar.getUTCDate() + 1);
  return qatar.toISOString().slice(0, 10);
}

/** The first date plus the two after it, as the customer will see them. */
export function upcomingDates(start: string, weeks: number, count = 3): string[] {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(start) || !(weeks > 0)) return [];
  const d = new Date(`${start}T00:00:00Z`);
  return Array.from({ length: count }, (_, i) => new Date(d.getTime() + i * weeks * 7 * 86400_000).toISOString().slice(0, 10));
}

/** What still stops the sheet from being saved, as locale keys (empty: ready). */
export function formProblems(f: RepeatForm, today: string = tomorrowInQatar(), originalNext?: string): string[] {
  const out: string[] = [];
  if (!f.items.some((i) => i.quantity > 0)) out.push('repeat.err.no_items');
  if (f.fulfillment_type === 'delivery' && !f.address_id) out.push('repeat.err.address');
  if (f.fulfillment_type === 'pickup' && !f.branch_id) out.push('repeat.err.branch');
  if (!f.payment_method) out.push('repeat.err.payment');
  // An untouched date while editing is fine even when it is close (the server keeps it); a new one must be tomorrow or later.
  if (!/^\d{4}-\d{2}-\d{2}$/.test(f.start_date) || (f.start_date < today && f.start_date !== originalNext)) out.push('repeat.err.date');
  return out;
}

/**
 * The body `POST /me/repeat-orders` and `PATCH /me/repeat-orders/{id}` take. When editing, the next date is sent only if the customer moved it
 * (`originalNext`), so an untouched date that is already close never blocks other changes.
 */
export function bodyOf(f: RepeatForm, edit = false, originalNext?: string): Record<string, unknown> {
  return {
    items: f.items.filter((i) => i.quantity > 0).map((i) => ({ variant_id: i.variant_id, quantity: Math.min(999, Math.max(1, Math.round(i.quantity))) })),
    frequency_weeks: f.frequency_weeks, fulfillment_type: f.fulfillment_type,
    address_id: f.fulfillment_type === 'delivery' ? f.address_id : null, branch_id: f.fulfillment_type === 'pickup' ? f.branch_id : null,
    slot_window: f.fulfillment_type === 'delivery' ? f.slot_window : 'any', payment_method: f.payment_method,
    ...(edit ? (f.start_date !== originalNext ? { next_date: f.start_date } : {}) : { start_date: f.start_date, source_order_id: f.source_order_id ?? undefined }),
  };
}

/** The payment choices worth showing: those the checkout offers for this order (Fawran only when the server lists it). */
export const payChoices = (preview: RepeatPreview | null | undefined): PayChoice[] => (preview?.payment_methods ?? []).filter((m) => m.available);

/** The buttons a plan card shows, in order. */
export function planActions(p: Pick<RepeatPlan, 'status' | 'can_edit'>): ('edit' | 'skip' | 'pause' | 'resume' | 'cancel')[] {
  if (p.status === 'cancelled') return [];
  const all: ('edit' | 'skip' | 'pause' | 'resume' | 'cancel')[] = p.status === 'active' ? ['edit', 'skip', 'pause', 'cancel'] : ['edit', 'resume', 'cancel'];
  return p.can_edit ? all : all.filter((a) => a !== 'edit');
}

export const statusTone = (s: RepeatStatus): 'success' | 'warning' | 'sand' => (s === 'active' ? 'success' : s === 'paused' ? 'warning' : 'sand');

/** The frequency as a locale key and its variables ("Every week" / "Every 4 weeks"). */
export const frequencyKey = (weeks: number): [string, Record<string, number>] => (weeks === 1 ? ['repeat.every_week', {}] : ['repeat.every_n_weeks', { n: weeks }]);

/** Where a "Repeat this order" button belongs: the feature is on and the order had something in it that was not cancelled. */
export const canRepeatOrder = (cfg: RepeatConfig, o: { status: string; items?: { quantity: number }[] } | null | undefined): boolean =>
  !!cfg.enabled && !!o && o.status !== 'cancelled' && (o.items ?? []).some((i) => i.quantity > 0);
