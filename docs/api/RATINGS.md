# Ratings after delivery: contract for server, dashboard, web store and apps

After an order arrives, the customer is asked once, kindly: **"How was your order?"** Five stars, a few words that fit the
stars, an optional comment, and for a delivery brought by one of our drivers, the same for the driver. A low rating opens a
follow-up for the branch, which calls the customer; the owner can also send an automatic apology. The driver sees his own
average and the latest words (customer first name only). Product reviews stay as they are: the thank-you invites the
customer to review the products of the order.

Server strings live in `lang/{en,ar}/ratings.php`.

## 1. Words and rules (read first)

* **Who and when**: only the order's own customer, only once the order was **delivered or collected** (the last part of it,
  for an order in several parts), **once per order**, within **the window** (`ratings.window_days`, default 14 days).
* **State** of an order's rating, for its own customer:
  * `waiting`: not arrived yet.
  * `open`: may be rated now.
  * `rated`: done (the answer carries what was given).
  * `closed`: the window passed.
  * When ratings are switched off, `rating` is `null` (an existing rating is still shown as `rated`).
* **Order words** (`tags`): `on_time`, `well_packed`, `accurate`, `friendly`, `late`, `damaged`, `missing_item`.
  **Driver words** (`driver_tags`): `friendly`, `on_time`, `careful`, `professional`, `late`, `rude`, `careless`.
  Each comes with its label in the customer's language and `positive`. Clients offer the kind words for 4 to 5 stars, the
  problem words for 1 to 2, all of them for 3, none before a star is chosen.
* **Low rating**: the lower of the order and driver stars is at or under `ratings.low_threshold` (default 2). It marks the
  rating `needs_attention` with an open follow-up.
* **Customer text is data**: comments are stored as typed (trimmed, cut to the limit), shown escaped everywhere (dashboard,
  driver app, web), never as HTML. An abusive comment can be hidden by the team (`comment_hidden`); its stars still count.
* **Privacy**: the driver app shows the customer's first name only, never the phone, address or order number.

### Data (migration `2026_12_30_300100_create_order_ratings.php`)

* `order_ratings`: `order_id` (unique), `user_id`, `branch_id`, `order_fulfillment_id`, `delivery_id`, `driver_id`,
  `fulfillment_type`, `rating`, `tags`, `comment`, `driver_rating`, `driver_tags`, `driver_comment`, `comment_hidden`,
  `locale`, `needs_attention`, `follow_up_status` (`open` | `resolved`), `resolved_by`, `resolved_at`, `resolution_note`,
  `apology_sent_at`, timestamps.
* `rating_prompts`: one row per arrived order: `arrived_at`, `requested_at`, `reminded_at`.

## 2. Customer API

The order detail (`GET /api/v1/orders/{id}`) carries `rating` (the card below, or `null`).

* `GET /api/v1/orders/{id}/rating` answers `{data: card}`.
* `POST /api/v1/orders/{id}/rating` (throttle 20 per minute) with
  `{rating: 1..5, tags?: [..max 7], comment?: ≤1000, driver_rating?: 1..5, driver_tags?: [..max 7], driver_comment?: ≤500}`
  answers **201** `{data: card}` (state `rated`). The driver part is ignored when the order had no driver.

Errors (plain sentences, never SQL): `not_found` (404, not this customer's order), `rating_waiting` (422),
`rating_closed` (422), `rating_off` (422), `rating_rated` (409, also for a second tap of the same button).

```json
{
  "state": "open", "type": "delivery", "expires_at": "2027-01-12T12:00:00+03:00",
  "driver": {"first_name": "Ahmed"},
  "tags": {"order": [{"key": "on_time", "label": "On time", "positive": true}], "driver": [{"key": "careful", "label": "Careful", "positive": true}]},
  "given": null,
  "products": [{"product_id": "uuid", "name": "Non-stick pan", "variant_name": "28 cm", "image_url": "https://…", "reviewed": false, "review": null}]
}
```

Once rated, `given` is `{rating, tags, comment, driver_rating, driver_tags, driver_comment, created_at, follow_up}`;
`follow_up` true makes the thank-you say sorry and that the team may get in touch.

## 3. Messages (each respects Settings > Notification rules, per event and per channel, and the quiet hours)

| Event | Who | When |
| --- | --- | --- |
| `rating.request` | customer | Once, `ratings.prompt_delay_minutes` (default 60) after the order arrived. Opens `albahar://orders/{id}?rate=1`. |
| `rating.reminder` | customer | Once, `ratings.reminder_days` (default 2, 0 = none) later, only when there is still no rating and the window is open. |
| `rating.apology` | customer | Right after a low rating when `ratings.auto_apology` is on (default off), or when a team member presses "Send apology". Sent once. |
| `staff.rating_low` | branch staff with `ratings.edit` | At once after a low rating: inbox, plus a push outside the quiet hours. Opens the follow-ups. |

The scheduler runs `ratings:prompt` every 10 minutes. Nothing goes out during the quiet hours (it waits for the next pass),
and a question more than 48 hours late (the scheduler was down) is dropped, never sent late.

## 4. Driver app API

`GET /api/v1/admin/dispatch/driver/ratings` (the signed-in driver's own ratings only) answers:

```json
{"data": {"average": 4.7, "count": 31,
  "last_30_days": {"average": 4.8, "count": 9},
  "distribution": {"5": 24, "4": 5, "3": 1, "2": 1, "1": 0},
  "recent": [{"id": "uuid", "rating": 5, "tags": [{"key": "careful", "label": "Careful"}], "comment": "Very kind", "customer": "Mariam", "at": "2026-12-20T18:00:00+03:00"}]}}
```

A hidden comment comes as `null` (the stars still count). The driver app's "My ratings" screen (star in the home header) shows the average,
the last 30 days, the spread and the latest words. The driver scorecard (Insights) also shows each driver's average.

## 5. Dashboard (Insights > Ratings)

* Averages and spread for the order and for drivers over 7, 30, 90 or 365 days; the most chosen words; per branch and per
  driver tables; the list of ratings with their comments (escaped).
* **Needs attention** tab: the open follow-ups of low ratings. The branch calls the customer, then closes the follow-up with a
  note ("Resolve"). It can also send the apology once and hide an abusive comment.
* Branch staff see only their own branches; disabled branches are left out.

## 6. Settings (Settings > Notifications, "Ratings after delivery")

| Key | Default | Range |
| --- | --- | --- |
| `ratings.enabled` | on | |
| `ratings.low_threshold` | 2 | 1 to 4 stars |
| `ratings.prompt_delay_minutes` | 60 | 0 to 1440 |
| `ratings.reminder_days` | 2 | 0 (no reminder) to 14 |
| `ratings.window_days` | 14 | 1 to 60 |
| `ratings.auto_apology` | off | |

## 7. Permissions

`ratings.view` (see ratings) and `ratings.edit` (follow up, apology, hide a comment), with English and Arabic labels in
PermissionRegistry. Super admins and admins have everything; branch managers (scoped to their branches) and customer support
get `ratings.*`; marketing managers get `ratings.view`. Branch access (per-branch staff rights) offers "See order and driver
ratings" and "Follow up low ratings".

## 8. Clients

* **Web store**: the order page shows the card at the top (`?rate=1` scrolls to it), then the thank-you and the products to
  review. Pure logic in `src/lib/ratingsCore.ts`. Product cards keep showing the product rating average and count.
* **Customer app**: the same card on the order page (`lib/features/ratings`), big 48 px stars, words as chips.
* **Driver app**: "My ratings" (`lib/ops/driver/driver_ratings.dart`).

## 9. Tests

`backend/tests/Feature/Ratings/RatingsTest.php`, `storefront/tests/ratings.test.mjs`,
`mobile/test/features/ratings/order_rating_test.dart`, `mobile/test/ops/kits_and_ratings_ops_test.dart`.
