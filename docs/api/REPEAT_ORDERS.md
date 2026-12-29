# Repeat orders (طلب متكرر)

"Subscribe & save" for household essentials: the customer picks items, how often (every 1, 2, 4, 6 or 8 weeks), the first date, where it
goes (a delivery address and a preferred time of day, or a pickup branch) and how it is paid. The day before each date they get a reminder
(push + in-app) with **Skip** and **Change**; on the day the server places the order **as the customer**, through the normal quote → place
checkout, at that day's prices, with the repeat saving as its own line on the order and the invoice.

This document is the contract shared by the server, the dashboard, the web store, the customer app and the staff app.

## 1. Settings (Dashboard → Settings → Repeat orders)

| Key | Default | Range | Meaning |
|---|---|---|---|
| `repeat_orders.enabled` | **off** | on / off | The whole feature. Off: every customer endpoint below answers 404 `repeat_orders_off`, the apps and the store hide every entry point, and the scheduler does nothing (plans are kept). |
| `repeat_orders.discount_percent` | 5 | 0 – 30 | Saving on every repeat order. 0 turns the saving off (the feature still works). Applied only to orders a plan places. |
| `repeat_orders.reminder_time` | 18:00 | HH:MM (Qatar) | The reminder goes out the day before, from this time. |
| `repeat_orders.place_time` | 08:00 | HH:MM (Qatar) | The order is placed on the day, from this time. |
| `repeat_orders.max_failures` | 2 | 1 – 5 | A plan that could not be placed this many dates in a row is paused, and the customer is told. |
| `repeat_orders.price_change_percent` | 10 | 1 – 100 | The reminder mentions the total when today's estimate differs from the last one by more than this. |
| `repeat_orders.max_per_customer` | 5 | 1 – 20 | Active + paused plans per customer. |

Customer messages are the events `repeat_order.reminder`, `repeat_order.placed`, `repeat_order.skipped`, `repeat_order.paused` and
`repeat_order.cancelled` (category **transactional**, channels push + in-app). Each can be switched off per event and channel in
Dashboard → Notifications, like every other event. Card orders keep the existing "pay by link" message (push / SMS) when they are placed.

## 2. Rules

- **Placing** goes through `QuoteService` and `CheckoutService` exactly like the customer's own checkout, with the idempotency key
  `repeat:{plan_id}:{date}`. A unique row per plan and date (`repeat_order_runs`) and a lock per plan make a second scheduler pass, or a second
  server, harmless: **one order per plan and date, ever**.
- **Prices** are that day's. Limited deal prices, coupons and loyalty points are not used (they are for orders the customer places by hand);
  automatic promotions are, and the repeat saving is a percentage of what each line still costs after them (owner decision, see section 7).
  The options are built on the server (`RepeatOrderQuoter`): a client can never send `repeat_discount_percent` to the checkout.
- **Unavailable items**: the rest is placed and the customer is told what was left out. **Nothing available**, or the chosen payment method no
  longer offered, or the address no longer delivered to: the date is skipped, the customer is told, and after `max_failures` dates in a row the
  plan is paused (`paused_reason = failures`).
- **Payment**: only methods the quote offers for that order. Card (`sadad`) orders are placed as "waiting for payment" and the customer gets the
  existing payment link. `fawran` is offered only when the quote lists it (see FAWRAN.md); it follows the Fawran rules after placing.
- **Time of day** (delivery): `any | morning (< 12:00) | afternoon (12:00 – 17:00) | evening (≥ 17:00)`. When the branch works with delivery
  times, the first free time in that window is booked; otherwise the order goes as a standard delivery.
- **Missed dates** (the scheduler did not run all day) are recorded as skipped and never placed late.
- **Never**: a paid order is never changed back to unpaid, and the payment method of a paid or delivered order is never changed. Customers never
  see exception or SQL text: every refusal is a `code` and a translated `message`.

## 3. Customer API

All under `/api/v1`. `{id}` is a UUID. Errors are `{ "code": "...", "message": "..." }`.

| Method | Path | |
|---|---|---|
| GET | `repeat-orders/config` | Public. `{enabled, discount_percent, frequencies: [1,2,4,6,8], windows: [any,morning,afternoon,evening], reminder_time, place_time, max_per_customer}`. |
| GET | `me/repeat-orders` | The customer's plans (active first, then paused, then cancelled). |
| GET | `me/repeat-orders/draft` | A filled-in set-up sheet. One of: `order_id={uuid}` (from a past order), `source=cart` (from the cart), `source=items&items[0][variant_id]=…&items[0][quantity]=…` (a few chosen items, e.g. from "Running low?"). |
| POST | `me/repeat-orders/preview` | Today's estimate for a sheet (same body as create). |
| POST | `me/repeat-orders` | Create (201). |
| GET | `me/repeat-orders/{id}` | One plan with `history` (its last dates). |
| PATCH | `me/repeat-orders/{id}` | Change items, quantities, frequency, `next_date`, address / branch, time of day, payment method. Send `next_date` only when the customer moved it. |
| POST | `me/repeat-orders/{id}/skip` | Skip the next date (the plan moves on by its frequency). |
| POST | `me/repeat-orders/{id}/pause` | Pause. |
| POST | `me/repeat-orders/{id}/resume` | Resume (the next date is moved to the first one from tomorrow on). |
| POST | `me/repeat-orders/{id}/cancel` | Cancel (final; orders already placed are not touched). |

**Create / update body**

```json
{
  "items": [{ "variant_id": "uuid", "quantity": 2 }],
  "frequency_weeks": 2,
  "start_date": "2027-01-14",
  "fulfillment_type": "delivery",
  "address_id": "uuid",
  "branch_id": null,
  "slot_window": "morning",
  "payment_method": "cod",
  "source_order_id": "uuid"
}
```

`start_date` is required on create and must be tomorrow or later (Qatar). For `pickup`, send `branch_id` (a branch with pickup on) and no
address. At most 30 lines, quantity 1 – 999.

**Plan**

```json
{
  "id": "uuid", "status": "active", "status_label": "Active",
  "frequency_weeks": 2, "frequency_label": "Every 2 weeks",
  "next_date": "2027-01-14", "next_date_label": "Thursday 14 January", "next_dates": ["2027-01-14", "2027-01-28", "2027-02-11"],
  "fulfillment_type": "delivery", "slot_window": "morning", "slot_window_label": "Morning",
  "address": { "id": "uuid", "label": "Home", "line": "Zone 66, Street 850" },
  "branch": { "id": "uuid", "name": "West Bay" },
  "payment_method": "cod", "payment_method_label": "Cash on delivery",
  "discount_percent": 5,
  "items": [{ "variant_id": "uuid", "product_id": "uuid", "name": "...", "variant_name": null, "image_url": "...", "quantity": 2,
              "unit_price": {"amount": "12.00", "currency": "QAR", "formatted": "QAR 12.00"}, "line_total": {...}, "available": true }],
  "estimate": { "items_total": {...}, "saving": {...}, "total_before_delivery": {...}, "last_total": {...} },
  "paused_reason": null, "attention": null, "consecutive_failures": 0,
  "last_order": { "id": "uuid", "number": "AB2601234", "status": "processing", "placed_at": "..." },
  "can_edit": true, "created_at": "...",
  "history": [{ "date": "2027-01-14", "status": "placed", "status_label": "Placed", "reason": null, "reason_label": null,
                "order": { "id": "uuid", "number": "..." }, "missing": [{ "name": "..." }] }]
}
```

`history` is only in `GET me/repeat-orders/{id}`. `attention` is a ready-to-show sentence when the plan needs the customer (e.g. paused after
failed dates, address removed).

**Preview** `{ estimate: {subtotal, repeat_saving, other_discounts, delivery_fee, total, discount_percent}, payment_methods: [{code, available, reason}], unavailable: [{variant_id, name, requested, available}], warnings: [string], next_dates: [...] }`.
Show only `payment_methods` with `available: true`.

**Draft** = the sheet's fields (`items`, `frequency_weeks`, `start_date`, `fulfillment_type`, `address_id`, `branch_id`, `slot_window`,
`payment_method`, `source`, `source_order_id`) + `skipped: [{name}]` (lines that can no longer be bought), `addresses: [{id, label, line, is_default}]`,
`pickup_branches: [{id, name}]`, `preview` and the config fields.

**Error codes**: `repeat_orders_off` (404), `repeat_order_not_found` (404), `order_not_found` (404), `repeat_order_empty`,
`repeat_order_item_unknown`, `repeat_order_too_many`, `repeat_order_date`, `repeat_order_limit`, `repeat_order_not_active`,
`repeat_order_cancelled`, `address_required`, `branch_required`, `payment_method_unavailable`, `invalid_action` (422).

## 4. Orders

Orders a plan placed carry `repeat_order_id` in the customer order API (list and detail) and in the staff queue
(`GET /api/v1/admin/dispatch/queue`). The store, the customer app, the dashboard (orders list and order page) and the staff app show a
**Repeat / متكرر** badge. The saving is an order discount line labelled "Repeat order saving 5%" / «خصم الطلب المتكرر 5%», so it prints on
the invoice like any other discount.

## 5. Deep links

| Link | Opens |
|---|---|
| `albahar://repeat-orders` | My repeat orders (app `/repeat-orders`, store `/account/repeat-orders`). |
| `albahar://repeat-orders/{id}` | The same, with that plan first (reminder, skipped, paused, cancelled messages). |
| `albahar://orders/{id}` | The order a plan placed (placed message). |

Web push maps `albahar://x` to `/x`; the store redirects `/repeat-orders` and `/repeat-orders/{id}` to its account page.

## 6. Dashboard

- **Sales → Repeat orders** (permission `orders.view`; actions need `orders.edit`): every plan with filters (status, branch, frequency,
  search by customer), its history, pause / resume / skip / cancel, and a **Next 7 days** tab: units per product and branch to expect. Branch staff see only plans of
  their branches; disabled branches are hidden.
- **Settings → Repeat orders**: the settings in section 1, in both languages.
- The orders list and the order page show the **Repeat** badge.

## 7. Owner decisions taken (can be changed later)

1. The repeat saving is applied **after** automatic promotions; limited deal prices, coupons and loyalty points are not used on repeat orders.
2. A card-paid repeat order waits for payment like any card order (the customer gets the payment link); nothing is charged automatically.
3. Default off, 5% saving, reminder 18:00 the day before, placing 08:00 on the day, pause after 2 failed dates in a row.

## 8. Scheduler

`repeat-orders:tick`, every five minutes (routes/console.php), `withoutOverlapping` and `onOneServer`. Idempotent per plan and date.
