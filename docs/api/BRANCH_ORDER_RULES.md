# Branch order rules: order hours and the daily limit

When a branch takes customer orders. Set per branch in the dashboard: **Branches → (branch) → Opening hours → Taking customer orders**.
Code: `App\Domain\Branches\Services\BranchOrderRules`. The settings are kept in `branch_settings`, so no table changed.

## The two settings

| Setting (`branch_settings.key`) | Values | Default |
|---|---|---|
| `orders.outside_hours` | `allow`: take orders as before. `block`: no customer orders while closed. `preorder`: customers order ahead. | `allow` |
| `orders.daily_open_limit` | A whole number from 1 to 10000, or empty for no limit. | empty |

"Closed" uses the branch's own opening hours, holidays and the "temporarily closed" switch (`BranchHoursService::status`), in Qatar time.

## What the customer sees

The rules are checked in the checkout quote, so the apps and the web store show them before the customer pays. They need no app update:
both apps already show any quote error, and any warning, as text.

| Case | Quote | Message (English) |
|---|---|---|
| `block` and closed | error `branch_closed_now`, with `opens_at` | "Al Markhiya isn't taking orders right now. Ordering opens again today at 1 pm." (or "tomorrow at 1 pm", or "on Sat 2 Jan at 1 pm") |
| Closed and no known opening (temporarily closed), in `block` or `preorder` | error `branch_closed_now`, `opens_at` null | "… isn't taking orders right now. Please try again later." |
| `preorder`, closed, a delivery with time slots | `slot_required` until a slot is chosen. Only slots inside the opening hours can be booked (`SlotService`). | the usual slot message |
| `preorder`, closed, no time to choose (pickup, or a branch without delivery slots) | warning `preorder_notice`; the order can be placed | "… is closed now, but you can order ahead: your order will be prepared when it opens tomorrow at 1 pm." |
| Daily limit reached | error `branch_daily_limit` | "… has reached its order limit for today. Please try again a little later, or order tomorrow." |

Each message has an Arabic text in `lang/ar/checkout.php`.

## The daily limit

The limit counts the branch's **open orders of today**: order parts (`order_fulfillments`) of that branch created since midnight in
Qatar time and not delivered, collected, cancelled or returned. An order that is finished frees a place. A new day starts at zero.

The quote counts without a lock. Placing the order counts again inside the checkout transaction, after taking a lock for the branch
(`pg_advisory_xact_lock`). That way two customers in the same second cannot both take the last place. The second one gets HTTP 409 with
`branch_daily_limit`.

## Who the rules never refuse

- Orders made by staff for a customer (`StaffOrderService`).
- Scheduled repeat orders (`RepeatOrderQuoter`).

Both send the server-only quote option `skip_branch_rules`. The customer checkout API never passes it on. These orders still count
towards the limit.

## Alerts for pre-orders

When a branch is set to `preorder` and is closed, a new order does not alert the team at night. `OrderAlerts::announceNew` marks the
order part `held` in `ops_reminders`. Then `orders:remind-unaccepted`, which runs every minute, calls `OrderAlerts::announceHeld`. That
sends the "new order" alert once the branch is open, unless someone has accepted or cancelled the order first.

In `allow` mode, an order placed at night alerts the team at once, as it always did.

## Tests

`backend/tests/Feature/Branches/BranchOrderRulesTest.php`.
