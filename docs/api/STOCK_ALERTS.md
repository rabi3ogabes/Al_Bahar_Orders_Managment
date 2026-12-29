# Back-in-stock and price-drop alerts, the calm way: contract for server, dashboard, web store and apps

The base of this feature already existed before this change and is described in
[API_CONTRACT.md section 6b](API_CONTRACT.md#6b-back-in-stock-and-price-drop-alerts) and the guide
[ALERTS_AFTER_DELIVERY_AND_ROOMS.md](../guides/ALERTS_AFTER_DELIVERY_AND_ROOMS.md): a customer asks to be told when a
variant is back in stock or when its price falls; the store checks stock and prices on a schedule; quiet hours, a weekly cap
on price messages, "who is waiting" on the product editor and in stock planning, and the "My alerts" list.

This document covers what was added on top, so alerts help the customer without ever chasing them:

1. **One message a day.** Everything that came true for a customer on the same day arrives as one message.
2. **Watch the prices of the wishlist.** A product saved to the wishlist is watched for a price drop without asking.
3. **A deal that starts is news.** The start of a deal on a watched product counts as a drop even when the cut is small.
4. **Stop for one product, or stop everything**, in one tap, from "My alerts".
5. **Price alerts on by default** (they still need the customer's marketing consent).

Server strings live in `lang/{en,ar}/stock_alerts.php`.

## 1. Words and rules (read first)

* **Alert**: one customer, one variant, one kind: `back_in_stock` (told once, then done) or `price_drop` (keeps watching and
  tells again only for a further fall). At most 100 active alerts per customer.
* **Source** (`source`): `customer` (asked by hand on a product page) or `wishlist` (started by the store when the product was
  saved to the wishlist). Asking by hand for an alert that came from the wishlist makes it `customer`: taking the product off
  the wishlist then no longer removes it.
* **Price drop**: the price the customer would pay now (sale and running deal included) is lower than the price they last saw
  by at least `alerts.price_drop_percent` **and** `alerts.price_drop_min_amount`, or (with "deal start" on) a deal on it has
  started. The product must be in stock: a cheaper price nobody can use is not news. A rising price moves the reference up, so
  the next fall is a new drop. The same price is never announced twice.
* **One message a day** (`alerts.daily_digest`, on): at most one stock message per customer per Qatar day. One item gives
  the usual "Back in stock" or "Price drop" message; several give one "Good news on N items" message (`stock.digest`) that
  opens "My alerts". A customer already told today keeps their alerts untouched; the next pass after midnight decides again
  with the stock and prices of that moment.
* **Weekly cap** (`alerts.max_price_pushes_per_week`, 3): still holds, counted in messages, a digest included; the biggest
  fall goes first when the cap allows only some.
* **Quiet hours** (`alerts.quiet_start` / `alerts.quiet_end`, 22:00 to 08:00 Qatar time): nothing goes out inside them; it
  waits and goes at their end, if it is still true then.
* **Consent**: back-in-stock is a reply to the customer's own request. Price drops and the digest are marketing-style: they go
  only to customers who agreed to marketing messages, and they respect the notification rules per event and per channel.
* **Once**: claiming an alert and making its message are one transaction. An alert is announced once even when two passes run
  at the same time, and a message that fails to be made gives its alerts back.
* **Stop all** removes every alert of the customer and stops the wishlist watching for them, until they ask for an alert by
  hand again.

### Data (migration `2026_12_30_302000_stock_alert_sources_and_optouts.php`)

* `stock_alerts.source`: `customer` (default) or `wishlist`.
* `stock_alert_optouts`: `user_id` (primary key), `created_at`: customers who pressed "Stop all alerts".

## 2. API (signed-in customer unless noted)

Unchanged from API_CONTRACT.md section 6b, with these additions:

* `GET /api/v1/stock-alerts/config` (public, cached 60 s) adds `wishlist_watch` and `daily_digest`:
  `{back_in_stock, price_drop, price_drop_percent, price_drop_min_amount, wishlist_watch, daily_digest}`.
  Clients promise "At most one message a day" only when `daily_digest` is true.
* `GET /api/v1/me/stock-alerts`: every alert adds `source`; `meta` adds `stopped` (true after "Stop all") and the config keys.
* `DELETE /api/v1/me/stock-alerts/products/{productId}` (30 per minute): removes every alert of the customer for that
  product, both kinds, every variant. Answers `{data: {subscribed: false, removed: n}}`.
* `POST /api/v1/me/stock-alerts/stop-all` (10 per minute): removes every alert and stops the wishlist watching. Answers
  `{data: {subscribed: false, stopped: true, removed: n}}`.
* `POST /api/v1/me/wishlist` now also starts a price alert (`source: wishlist`) when wishlist watching and price alerts are on
  and the customer has not stopped all alerts. Nothing is said to the customer at that moment, and a problem there never fails
  the wishlist itself. `DELETE /api/v1/me/wishlist/{product_id}` removes that alert, never one asked for by hand.

```json
{"data": [{"id": "uuid", "type": "price_drop", "source": "wishlist",
  "product": {"id": "uuid", "slug": "non-stick-pan", "name": "Non-stick pan", "image_url": "https://…", "thumb_url": "https://…"},
  "variant": {"id": "uuid", "name": "28 cm"}, "branch_id": null,
  "reference_price": {"amount": "45.00", "currency": "QAR", "formatted": "QAR 45.00"},
  "current_price": {"amount": "39.00", "currency": "QAR", "formatted": "QAR 39.00"},
  "in_stock": true, "since": "2026-12-20T12:00:00+03:00", "expires_at": "2027-03-20T12:00:00+03:00"}],
 "meta": {"count": 1, "limit": 100, "stopped": false, "back_in_stock": true, "price_drop": true, "price_drop_percent": 5,
          "price_drop_min_amount": "5.00", "wishlist_watch": true, "daily_digest": true}}
```

## 3. Messages (each respects Settings > Notification rules, per event and per channel)

| Event | Kind | Opens |
| --- | --- | --- |
| `stock.back_in_stock` | reply to the customer's request | `albahar://products/{id}` |
| `stock.price_drop` | marketing (needs consent) | `albahar://products/{id}` |
| `stock.digest` | marketing (needs consent) | `albahar://alerts` ("My alerts") |

Channels: push and the in-app inbox. Texts are in the customer's language, with product names written out (the first few,
then "and N more").

## 4. Settings (Settings > Notifications, "Back-in-stock and price alerts")

| Key | Default | Meaning |
| --- | --- | --- |
| `alerts.back_in_stock_enabled` | on | Customers can ask to be told when something is back. |
| `alerts.price_drop_enabled` | **on** (was off) | Customers can ask to be told when the price falls. |
| `alerts.price_drop_percent` | 5 | The smallest fall worth a message, in percent (1 to 90) ... |
| `alerts.price_drop_min_amount` | QAR 5.00 | ... and in money. Both must be met. |
| `alerts.max_price_pushes_per_week` | 3 (1 to 14) | Price messages per customer per week, a digest included. |
| `alerts.daily_digest` | on | At most one stock message per customer per day. |
| `alerts.wishlist_watch` | on | Watch the prices of products saved to the wishlist. |
| `alerts.deal_start` | on | The start of a deal on a watched product is news even when the cut is small. |
| `alerts.quiet_start` / `alerts.quiet_end` | 22:00 / 08:00 | Quiet hours, Qatar time; both empty = none. |
| `alerts.retention_days` | 90 | An alert not fired by then ends. |

## 5. Clients

* **Web store** ("My alerts" drawer, `/account/alerts`; `/alerts` leads there): a "From your wishlist" badge on alerts the
  store started, the calm note when `daily_digest` is on, "Stop all alerts" with a confirmation, and a "stopped" empty state.
  Pure logic in `src/lib/alertsCore.ts`.
* **Customer app** ("My alerts", also `albahar://alerts`): the same badge, note and "Stop all alerts" (optimistic, restored on
  failure).
* **Dashboard**: the settings above; "who is waiting" on the product editor and in stock planning count wishlist watching too.

## 6. Tests

`backend/tests/Feature/Catalog/StockAlertsTest.php`, `StockAlertDigestTest.php` (one message a day and the next day,
wishlist watching, deal start, stop for a product, stop all and opt back in, the dashboard switches), `storefront/tests/alerts.test.mjs`,
`mobile/test/features/alerts/*`.
