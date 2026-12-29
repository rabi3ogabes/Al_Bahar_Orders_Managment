// Ready-made kits («باقات جاهزة», docs/api/KITS.md): the pure rules the store follows (tests/kits.test.mjs). No imports, so it runs in plain node.

export interface KitMoney { amount: string; currency: string; formatted: string }
export interface KitItem {
  product_id: string; slug: string; variant_id: string; name: string; variant_name: string | null; image_url: string | null; quantity: number
  unit_price: KitMoney; rating?: { average: number; count: number }
}
/** A kit as `GET /kits` and `GET /kits/{slug}` send it. */
export interface Kit {
  id: string; slug: string; name: string; description?: string; image_url: string | null; images: string[]; items: KitItem[]; items_count: number
  price: KitMoney; components_total: KitMoney; saving: KitMoney; saving_percent: number; pricing_type: 'fixed' | 'percent'
  available: boolean; available_quantity: number; limit: { per_customer: number | null; left: number | null }
  starts_at: string | null; ends_at: string | null; share_url?: string
}
/** One kit line of the cart (`cart.kits[]`). */
export interface CartKit {
  id: string; kit_id: string; kit: Kit | null; quantity: number; unit_price: KitMoney; line_total: KitMoney; saving: KitMoney
  available: boolean; issue: 'unavailable' | 'limit' | 'insufficient_stock' | null; price_changed: boolean
}
/** `items[].kit` of an order: the kit a line was bought in. */
export interface OrderLineKit { bundle_id: string; kit_id: string | null; name: string; kits: number; per_kit: number; saving: KitMoney }
/** `kits[]` of an order: one entry per kit bought. */
export interface OrderKit { bundle_id: string; kit_id: string | null; name: string; kits: number; item_ids: string[]; saving: KitMoney; total: KitMoney }

export const kitPath = (k: Pick<Kit, 'slug' | 'id'>): string => `/kits/${k.slug || k.id}`;

/** What the kit card says about the saving: the percent when it is a whole number worth showing, else the money; nothing when there is no saving. */
export function savingLabel(k: Pick<Kit, 'saving' | 'saving_percent'>): { kind: 'percent'; value: number } | { kind: 'money'; value: string } | null {
  const amount = Number(k.saving?.amount);
  if (!Number.isFinite(amount) || amount <= 0) return null;
  return k.saving_percent >= 1 ? { kind: 'percent', value: Math.round(k.saving_percent) } : { kind: 'money', value: k.saving.formatted };
}

/** Where the "Add kit" button stands: sold out at the chosen branch, the customer's own limit reached, or free to add. */
export function kitState(k: Pick<Kit, 'available' | 'available_quantity' | 'limit'>, inCart = 0): 'available' | 'sold_out' | 'limit_reached' {
  if (k.limit?.left !== null && k.limit?.left !== undefined && k.limit.left - inCart <= 0) return 'limit_reached';
  if (!k.available || k.available_quantity - inCart <= 0) return 'sold_out';
  return 'available';
}

/** The most kits the stepper offers: what the branch can put together, within the customer's limit, less what is already in the cart (at least 0). */
export const maxKits = (k: Pick<Kit, 'available_quantity' | 'limit'>, inCart = 0): number =>
  Math.max(0, Math.min(k.available_quantity, k.limit?.left ?? Number.POSITIVE_INFINITY) - inCart);

export type OrderRow<I> = { kind: 'item'; item: I } | { kind: 'kit'; bundleId: string; name: string; kits: number; saving: KitMoney | null; items: I[] };

/**
 * The lines of an order (or of one fulfilment) as the customer reads them: the products of each kit together under the kit's name, where the first of
 * them stood; everything else as it came. `kits` (the order's own list) gives each kit its saving as the server wrote it.
 */
export function groupOrderItems<I extends { id: string; kit?: OrderLineKit | null }>(items: readonly I[], kits: readonly OrderKit[] = []): OrderRow<I>[] {
  const out: OrderRow<I>[] = [];
  const open = new Map<string, Extract<OrderRow<I>, { kind: 'kit' }>>();
  for (const item of items) {
    const k = item.kit;
    if (!k?.bundle_id) { out.push({ kind: 'item', item }); continue; }
    let row = open.get(k.bundle_id);
    if (!row) {
      const info = kits.find((x) => x.bundle_id === k.bundle_id);
      const saving = info?.saving ?? null;
      row = { kind: 'kit', bundleId: k.bundle_id, name: info?.name || k.name, kits: info?.kits ?? k.kits, saving: saving && Number(saving.amount) > 0 ? saving : null, items: [] };
      open.set(k.bundle_id, row);
      out.push(row);
    }
    row.items.push(item);
  }
  return out;
}

/** How many pieces the cart holds: products plus kits (a kit counts as one, as the server's `items_count` does). */
export const cartCount = (lineQty: number, kits: readonly Pick<CartKit, 'quantity'>[] | undefined): number =>
  lineQty + (kits ?? []).reduce((n, k) => n + k.quantity, 0);
