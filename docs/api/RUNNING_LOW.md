# "Running low?" reminders (قرب يخلص؟)

A gentle, grouped reminder when household essentials a customer buys again and again are probably about to run out, and a one-tap
**Reorder these** screen that puts them back in the bag. This document is the contract shared by the server, the dashboard, the web store and
the customer app.

## 1. Settings (Dashboard → Settings → Running low)

| Key | Default | Range | Meaning |
|---|---|---|---|
| `running_low.enabled` | **off** | on / off | The whole feature. Off: every customer endpoint below answers 404 `running_low_off`, the store and the app hide every entry point, and no reminder is sent. |
| `running_low.min_gap_days` | 7 | 1 – 60 | At most one reminder per customer in this many days. |
| `running_low.lead_days` | 3 | 0 – 14 | Remind this many days before the predicted run-out date. |
| `running_low.quiet_start` | 22:00 | HH:MM (Qatar) | Quiet hours start: nothing is sent… |
| `running_low.quiet_end` | 09:00 | HH:MM (Qatar) | …until this time. |

Per product, **Catalogue → product → "Typically reordered after N days"** (1 – 365, empty = use the category's). Per category the same value is
set on the **Marketing → Running low?** page and is the default for every product in it (the nearest parent category's value is used when a
category has none).

The message is the event `running_low.reminder`: category **marketing** (it needs the customer's marketing consent), channels push + in-app,
switchable per channel in Dashboard → Notifications like every other event.

## 2. How "running low" is predicted

For every product the customer bought (orders not cancelled, returned or unpaid) in the last 400 days:

1. **Learned**: bought on 2 or more different days → the median gap between those days (never shorter than 3 days).
2. Else the product's "typically reordered after N days".
3. Else its category's (or the nearest parent's) value.
4. Else no prediction: the product is never named.

Run-out date = last purchase day + interval. A product is **due** from `lead_days` before that date until 21 days after it (older than that,
the customer has clearly moved on).

## 3. Sending rules (`running-low:tick`, hourly)

- One **grouped** reminder (up to 12 products) per customer, at most once every `min_gap_days`, and at most one a day whatever runs twice (a
  unique customer + date row).
- **Never in the quiet hours** (default 22:00 – 09:00 Qatar).
- A product is named **once per purchase cycle**: after a reminder names it, it waits for the customer's next purchase.
- Never named: products the customer muted, everything when the customer muted all reminders, products an active repeat order of theirs
  already brings, products that are no longer sold.
- Sent through NotificationService, so the admin's notification controls and the customer's consent decide what actually goes out.

## 4. Customer API

All under `/api/v1`. Errors are `{ "code": "...", "message": "..." }`.

| Method | Path | |
|---|---|---|
| GET | `running-low/config` | Public. `{ "enabled": bool }`. |
| GET | `me/running-low` | The "Reorder these" screen. `reminder_id` (optional, from the link) marks that reminder opened; `branch_id` (optional) checks stock there. |
| POST | `me/running-low/reorder` | `{ "items": [{ "variant_id": "uuid", "quantity": 2 }], "reminder_id": "uuid" }` (1 – 12 items, quantity 1 – 99). Adds what can be bought now to the cart at today's prices; skips the rest. |
| POST | `me/running-low/opened` | `{ "reminder_id": "uuid" }`: the customer opened the reminder elsewhere (counts toward "tapped"). |
| GET | `me/running-low/preferences` | `{ "all_muted": bool, "muted_products": [{ "product_id", "name" }] }`. |
| PUT | `me/running-low/preferences` | `{ "all_muted": bool }`. Answers with the preferences. |
| POST | `me/running-low/mutes` | `{ "product_id": "uuid" }`: never remind about this product. Answers with the preferences. |
| DELETE | `me/running-low/mutes/{productId}` | Remind about it again. Answers with the preferences. |

**Screen**

```json
{
  "items": [{
    "product": { "...": "the usual product card (name, slug, image, price, ...)" },
    "variant_id": "uuid", "quantity": 2,
    "last_ordered_on": "2026-12-01", "due_on": "2026-12-31", "days_left": 1, "due_label": "In 1 day",
    "basis": "learned", "interval_days": 30,
    "available": true, "note": null
  }],
  "can_repeat": true,
  "all_muted": false
}
```

`basis` is `learned | product | category`. `available: false` comes with a `note` ("Not available right now"); such rows are shown but not
ticked. `can_repeat` is true while repeat orders are on: the screen then offers **Make it a repeat order**, which opens the repeat-order sheet
with the ticked items (`GET me/repeat-orders/draft?source=items&items[0][variant_id]=…`, see REPEAT_ORDERS.md).

**Reorder answer** `{ "added": 1, "skipped": [{ "variant_id", "name", "reason" }], "cart": { ...the cart... } }`. The apps open the bag and say
what was added and what was skipped.

Error codes: `running_low_off` (404), validation errors (422).

## 5. Deep links

`albahar://running-low?r={reminder_id}` opens the screen (app `/running-low?r=…`, store `/account/running-low?r=…`; web push maps it to
`/running-low?r=…`, which the store redirects keeping the query). Only a UUID-shaped `r` is passed on.

## 6. Where customers find it

- Store: Account → **Running low?** page, a teaser on the account overview when something is due, and a card in Account → Notifications to turn
  the reminders off or unmute products.
- App: Account → **Running low?**, and the same card in Notification settings and at the bottom of the screen.

## 7. Dashboard

**Marketing → Running low?** (permission `marketing.view`; changing intervals needs `catalog.edit`): the last 30 days' reminders **sent**,
**tapped** (opened), **reordered within 7 days** (an order with one of the named products within 7 days of the reminder) with their rates, the
products named most, and the category intervals. Settings live in Settings → Running low; the product interval in the product editor.

## 8. Owner decisions taken (can be changed later)

1. The reminder is a **marketing** message (needs marketing consent), not a transactional one.
2. Default off; one reminder a week at most; quiet hours 22:00 – 09:00; remind 3 days ahead.
