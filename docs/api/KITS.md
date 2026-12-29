# Ready-made kits («باقات جاهزة»): contract for server, dashboard, web store and apps

A **kit** is a hand-picked set of home essentials (kitchen, cleaning, laundry, home goods) sold together at one better price:
"Kitchen starter kit: 2 pans, a dish rack and a set of towels, save 15%". The customer adds the kit in one tap; the branch
packs its lines together; the invoice shows the kit and what it saved.

Arabic name in the product: **الباقات الجاهزة** (one kit: **باقة**). Server strings live in `lang/{en,ar}/kits.php`.

## 1. Words and rules (read first)

* **Kit** = names and description per language, pictures, a list of **components** (product variant + quantity per kit),
  a **price rule**, optional dates, an optional limit per customer, "show on home", active.
* **Price rule** (`pricing_type`):
  * `fixed`: the kit costs `price`, but never more than buying the components one by one at the branch (if a branch's
    prices make the components cheaper, the components' total is charged and the kit shows no saving there).
  * `percent`: the components' total at the branch less `percent_off` (1 to 90), rounded half-up to the cent.
* **Saving** = components' total − kit price, at the branch's current prices. `saving_percent` is the whole percent,
  rounded down. Clients say "Save 12%" when the percent is at least 1, else "Save QAR 0.50", else nothing.
* **Where a kit can be bought**: a branch must hold every component in the quantity the kit needs. A disabled branch never
  counts. With no branch chosen, the best active branch is used. A kit is never split between branches.
* **Limit per customer** (`per_customer_limit`, empty = none): counted from the kits of the customer's orders that were not
  cancelled. It is checked in the cart, in the quote, and again under a lock when the order is placed, so two orders placed at
  the same moment cannot both pass it.
* **No double discount**: the component lines of a kit are kept away from deals and promotions. The kit price is the price.
  Free-delivery coupons still waive delivery.
* **Money** is the usual `{amount, currency, formatted}`. **Time** is ISO-8601 with the Qatar offset.

### Data (migration `2026_12_30_300000_create_kits.php`)

* `kits`: `id`, `slug` (unique), `name_en/ar`, `description_en/ar`, `images` (jsonb, first = cover), `pricing_type`,
  `price`, `percent_off`, `starts_at`, `ends_at`, `per_customer_limit`, `is_active` (default false), `show_on_home`,
  `sort_order`, `created_by`, timestamps.
* `kit_items`: `kit_id`, `product_id`, `product_variant_id`, `quantity`, `sort_order`. Unique (`kit_id`, `product_variant_id`).
* `cart_kits`: one line per kit in a cart (`quantity` = number of kits, `price_at_add` to say "the price changed").
* `kit_sales`: one row per kit bought in an order (`bundle_id` unique, `quantity`, `components_total`, `kit_total`, `savings`).
* `order_items` gains `bundle_id`, `kit_id`, `kit_name_en/ar`, `kit_quantity`, `kit_component_quantity`, `kit_discount`
  (this line's share of the kit saving, already part of `discount_amount`).

## 2. Catalog API (public)

`GET /api/v1/kits` with `branch_id` (uuid, optional), `home=1` (only kits marked "show on home"), `category` (id or slug:
kits that hold a product of that category), `product_id` (uuid: kits that hold that product), `limit` (1 to 50, default 12).
Answers `{data: Kit[]}`, only kits that are active and inside their dates, in the dashboard order.

`GET /api/v1/kits/{idOrSlug}` with `branch_id` answers `{data: Kit}` with the full description; 404 `not_found` when the
kit does not exist, is switched off or is outside its dates.

```json
{
  "id": "uuid", "slug": "kitchen-starter", "name": "Kitchen starter kit", "description": "…",
  "image_url": "https://…", "images": ["https://…"],
  "items": [{"product_id": "uuid", "slug": "non-stick-pan", "variant_id": "uuid", "name": "Non-stick pan",
             "variant_name": "28 cm", "image_url": "https://…", "quantity": 2, "unit_price": {"amount": "30.00", "currency": "QAR", "formatted": "QAR 30.00"},
             "rating": {"average": 4.5, "count": 12}}],
  "items_count": 3,
  "price": {…}, "components_total": {…}, "saving": {…}, "saving_percent": 12, "pricing_type": "percent",
  "available": true, "available_quantity": 5,
  "limit": {"per_customer": 2, "left": 2},
  "starts_at": null, "ends_at": "2027-01-31T23:59:00+03:00",
  "share_url": "https://…/kits/kitchen-starter"
}
```

`available_quantity` is the most kits the branch can put together now, within the per-line maximum and what the customer may
still buy. `limit.left` is null for a guest or when there is no limit. When kits are switched off in the settings, the list is
empty and a kit page is 404.

## 3. Cart API (signed-in customer)

* `POST /api/v1/cart/kits` `{kit_id, quantity?}` adds kits (to the existing line of that kit, if there is one). Answers 201 with the cart.
* `PATCH /api/v1/cart/kits/{id}` `{quantity}` (1 to the per-line maximum). Answers the cart.
* `DELETE /api/v1/cart/kits/{id}`. Answers the cart.

Errors are plain sentences in the customer's language, never SQL: `kit_unavailable` (404, the kit or the cart line is not
there, or kits are switched off), `kit_quantity` (422, over the per-line maximum), `kit_limit` (422, with `limit` and
`left`), `insufficient_stock` (422, with `available`).

The cart (`GET /cart` and every cart answer) gains:

* `kits[]`: `{id, kit_id, kit (the kit card), quantity, unit_price, line_total, saving, available, issue, price_changed}`.
  `issue` is `unavailable` | `limit` | `insufficient_stock` | null. A line with an issue holds checkout back.
* `kit_savings`: what the kits of the cart save in all.
* `items_count` counts kits too, so the badge is right. A cart with only kits is not empty.

## 4. Quote and checkout

`QuoteService` calls `KitQuoter` at three points:

1. **begin**: reads the cart's kits, says plainly why one cannot be bought (switched off, not on sale, a component no
   longer sold, over the limit), and adds the units of every component to what the branch allocator must find.
2. **assign**: after the allocator chose branches, each kit goes **whole** to one branch that holds all of its components.
   A kit no branch can hold whole is reported as `kit_unavailable`.
3. **lines**: builds the component lines at that branch's prices and shares the kit saving over them in proportion to what
   each line costs (largest remainder: the shares add up to the saving to the cent, and no line gets more than its own cost).

`totals.kit_savings` is part of the quote. Placing the order saves the component lines with their kit columns and one
`kit_sales` row per kit. The limit is checked again under a lock per customer and kit; on a race nothing is placed and the
answer is 409 `kit_limit` with the `kit_id`.
Cancelling an order gives its kits back to the customer's allowance.

## 5. Orders, invoices, branch and driver apps

* Order detail: every line of a kit carries `kit: {bundle_id, kit_id, name, kits, per_kit, saving}`; the order carries
  `kits[]: {bundle_id, kit_id, name, kits, items, saving, total}`. Clients group the lines of one bundle under the kit's
  name at the place of its first line, with what it saved.
* The invoice (PDF and web) shows a "Kit: …" heading over its lines and the saving.
* The dashboard order page and the branch / driver item lists (`GET /admin/dispatch/...` item rows carry the same `kit`
  block) show the lines of a kit together with "Pack these together as one kit."
* Missing items and adjustments work line by line as before (each component line carries its share of the kit saving in its
  discount).

## 6. Dashboard (Marketing > Ready-made kits)

The list shows each kit's state (`live`, `scheduled`, `off`, `ended`), price, saving and sales. The editor has names and
descriptions (English and Arabic), pictures, components (search a product variant, set its quantity), the price rule with a
live "the customer saves …" example, dates, limit per customer, "show on home" and "active". Saving checks that the kit has
at least two units in all and that every component still exists; `percent_off` is 1 to 90. A kit that was sold cannot be
deleted (`kit_has_sales`: switch it off instead). Every change is in the audit log.

## 7. Settings and permissions

Settings > Checkout:

| Key | Default | Meaning |
| --- | --- | --- |
| `kits.enabled` | on | Kits are shown and sold. Off hides them everywhere; carts keep their lines, shown as unavailable until removed. |
| `kits.max_per_line` | 10 (1 to 20) | The most kits of one kind in one cart line. |

Permissions (PermissionRegistry, English and Arabic labels): `kits.view`, `kits.create`, `kits.edit`, `kits.delete`.
Marketing managers get `kits.*`. Kits are an admin-only module: branch staff do not edit them.

## 8. Clients

* **Web store**: home shelf ("Ready-made kits, better together"), category and product shelves, `/kits` and `/kits/{slug}`,
  cart and drawer kit lines with the saving, checkout summary, order page kit groups. Pure logic in `src/lib/kitsCore.ts`.
* **Customer app**: the same shelves, `/kits` and `/kits/{slug}` (also `albahar://kits/{slug}`), the cart's kit lines and
  savings row, kit groups on the order page. Models in `lib/features/kits/domain/kit_models.dart`.
* **Branch and driver apps**: kit lines grouped in the parcel's item list.

## 9. Tests

`tests/Feature/Kits/KitsTest.php`, `KitAdminTest.php` (pricing, availability, cart, quote, limits under a race, invoice,
dashboard), `storefront/tests/kits.test.mjs`, `mobile/test/features/kits/*`, `mobile/test/ops/kits_and_ratings_ops_test.dart`.
