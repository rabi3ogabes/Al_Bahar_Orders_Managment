# COD trust rules

Cash on delivery is paused, politely, for a customer who keeps refusing it at the door. The customer can still order: card (SADAD),
Fawran transfer and branch pickup stay open.

The rules are **off by default** (`cod_trust.enabled = false`). While they are off:
- checkout is never affected, and a per-customer override has no effect either;
- events are **still recorded**, so the history is ready when the rules are switched on.

## Data

| Table | What it holds |
|---|---|
| `customer_trust_events` | What happened at the door or the counter. Columns: `kind` (`refused`, `unreachable`, `no_show`), `reason_code`, `order_id`, `order_fulfillment_id`, `delivery_id` + `attempt`, `payment_method`, `amount` due, `recorded_by`, `occurred_at`. Unique per delivery attempt, and per pickup part for a no-show, so a driver's retried request is recorded once. |
| `customer_trust_overrides` | One row per customer: `cod_mode` (`auto`, `allow`, `block`), `reason`, `set_by`. |

## What is recorded

No new screens or buttons were added for staff or drivers. The reasons they already pick are used.

| Where | Reason picked | Event |
|---|---|---|
| Driver or staff: delivery failed | `refused` | `refused` |
| Driver or staff: delivery failed | `customer_unreachable`, `customer_absent` | `unreachable` |
| Staff: pickup cancelled | `customer_no_show` | `no_show` |

Other failure reasons, such as a wrong address, a damaged item or no access to the building, are not the customer's doing and are not recorded.

## The rule

A customer is **restricted** when, within the last `window_days` days, they have at least `refusals` distinct orders that:
- were cash on delivery or pay at pickup (money left to collect on arrival);
- have a counted event: `refused` always, `unreachable` when `count_unreachable` is on, `no_show` when `count_no_shows` is on;
- were not delivered or collected in the end. A refusal followed by a successful delivery of the same part does not count.

Each order counts once, however many attempts it had.

**Override** (per customer, with a reason):
- `auto`: the rule decides.
- `allow`: cash on delivery stays open.
- `block`: cash on delivery is always paused.

**First-order limit:** when `first_order_max` > 0, a customer with no completed order cannot leave more than that amount to cash on
delivery. If the Al Bahar wallet pays part of the order, only what is left counts.

## Quote

The `cod` entry of `payment_methods` becomes unavailable:

```json
{ "code": "cod", "available": false, "reason": "cod_restricted", "message": "Cash on delivery isn't available for your account at the moment. You can pay by card, by Fawran bank transfer, or choose store pickup. Thank you for understanding." }
{ "code": "cod", "available": false, "reason": "cod_first_order_limit", "message": "…", "limits": { "min": null, "max": {"amount":"500.00",…} } }
```

- The web store and the app show their own kind sentence for each reason (`pay.reason.cod_restricted`, `pay.reason.cod_first_order_max`
  / `_limit`, and `paymentReasonCodRestricted`, `paymentReasonCodFirstOrderMax` / `Limit`). The reason code is never shown.
- If an order is sent with `cod` anyway, it is refused like any unavailable method.

## Dashboard

- **Customer page:**
  - A "cash on delivery paused" badge beside the customer's name while restricted.
  - **Trust tab:** orders, completed, refused, unreachable, no-shows, the counted total against the threshold, the current decision,
    and the latest events.
- **Override form:** auto, always allow or always block, with a required reason.
  - It needs the new permission `customers.override` (admin and super admin by default; customer support cannot).
  - It is audited as `customer.cod_override`, with the old and new mode and the reason.
- **Settings → COD trust:** every setting below.

## Settings

| Key | Default | Meaning |
|---|---|---|
| `cod_trust.enabled` | `false` | Master switch. |
| `cod_trust.refusals` | `2` | Counted orders that pause cash on delivery (1–20). |
| `cod_trust.window_days` | `90` | Days looked back (7–730). |
| `cod_trust.count_unreachable` | `false` | Also count "customer unreachable / not at home". |
| `cod_trust.count_no_shows` | `false` | Also count pickups never collected. |
| `cod_trust.first_order_max` | `0.00` | The most a first order may leave to cash on delivery. `0` means no limit. |

## Permissions

`customers.override` (new action on the customers module, labelled in English and Arabic): set the per-customer decision.
