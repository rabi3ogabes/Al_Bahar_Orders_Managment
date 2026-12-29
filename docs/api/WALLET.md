# Al Bahar wallet («محفظة البحار»)

A store-credit wallet for each customer. Refunds can go to it in an instant, staff can add a goodwill credit, refer-a-friend money rewards
land in it, and the customer can use the balance at checkout, for part of an order or for all of it.

The wallet is **off by default** (`wallet.enabled = false`). While it is off:
- the clients show nothing about it;
- checkout ignores `use_wallet`;
- the refund destination "wallet" is not offered.

Credits still work while it is off, so a balance is never lost. `WalletService::credit()` (used by refunds and referral rewards) still
records them, and the balance is shown again once the wallet is switched back on.

The wallet does not depend on the payment method. It works the same way with cash on delivery, SADAD card, pay at pickup and Fawran
transfer. It also works with any method added later.

## Data

| Table | What it holds |
|---|---|
| `wallet_accounts` | One row per customer: `balance` (cached, CHECK `>= 0`), `lifetime_credited`, `lifetime_debited`, `lock_version` (raised on every movement). |
| `wallet_entries` | The ledger, **append-only**: a database trigger refuses UPDATE and DELETE. Columns: `direction` (credit/debit), `source`, `amount` (> 0), `balance_after` (>= 0), `order_id`, `refund_id`, `reference_type/id`, `reason`, `actor_id`, `approved_by`, `idempotency_key` (unique), `expires_at` (credits, when an expiry is set). |
| `wallet_adjustments` | Manual credits and debits by staff: `pending`, then `applied` or `rejected`, with the requester, the approver, the reason and the ledger entry. |
| `orders.payment_method` | Gains the value `wallet` (an order paid in full from the wallet). The migration rebuilds the check constraint from the live list, so a method another change added (such as `fawran`) is kept. |

**Sources**
- Credit: `refund`, `order_payment_reversal`, `referral_reward`, `goodwill`, `correction`, `fawran_overpayment`.
- Debit: `order_payment`, `correction`, `expiry`.

**Rules (all enforced in `App\Domain\Wallet\Services\WalletService`)**
- Every movement runs in a database transaction, with the account row locked (`SELECT … FOR UPDATE`).
- The balance can never go below zero. The service checks this, and so does a database CHECK constraint.
- An idempotency key makes a retried movement return the first entry. It is never applied twice.
- Every movement is written to the audit log as `wallet.credited` or `wallet.debited`, with the balance before and after.
- The customer is told through the notification events `wallet.credited` and `wallet.debited`. These respect the admin notification
  controls, per event and per channel, and link to `albahar://wallet`.
- Consistency: `WalletService::consistent($account)` checks that the cached balance equals the sum of the ledger and the last
  `balance_after`. `wallet:verify` checks every wallet each night.

**Public API for other code:** `WalletService::credit(User, Money, source, reason, ?idempotencyKey, ?actor, ref[], ?approvedBy, notify)`.
`debit()` has the same signature.

## Checkout

`POST /checkout/quote` and `POST /checkout/orders` accept `use_wallet: true`.

The quote gains these fields:

```json
"totals": { "...": "...", "wallet_applied": {"amount":"40.00",...}, "amount_due": {"amount":"60.00",...} },
"wallet": { "enabled": true, "balance": {...}, "use": true, "applied": {...}, "covers_total": false, "amount_due": {...} }
```

- The `wallet` block is `null` while the wallet is off. `wallet_applied` is `"0.00"` when the wallet is not used.
- **Partial cover:**
  - The order is placed with the chosen method.
  - A paid `wallet` payment (attempt 0) records the wallet part, and `orders.paid_total` includes it.
  - The main payment (COD amount, SADAD amount, pay at pickup, Fawran amount) is `grand_total − wallet part`.
- **Full cover:**
  - The quote's method becomes `wallet`, and the order is placed as `payment_method = wallet`, paid and confirmed at once.
  - The response's payment action is `none`.
  - The client still sends the method the customer chose. If the balance changed before the order was placed, that method pays
    the rest.
- The quote hash includes the wallet part only when the wallet pays something. A quote without the wallet keeps its old hash.
- `wallet_insufficient` (409): the balance dropped between the quote and the order. The customer sees the new quote.
- The order presenter adds `totals.wallet_paid`, which is part of `paid`.

## Refunds and returns

- **Cancel, partial cancel, item adjustment, return:** the wallet part is given back first, as a `refund` credit to the wallet,
  processed at once. Only the rest goes back to the original method.
- **Staff refunds:** staff choose the destination, the wallet or the original method. The setting `wallet.refund_destination`
  sets the default for automatic refunds:
  - `wallet`: an automatic refund of an online payment is credited to the wallet at once.
  - `original`: it waits for the gateway or a person as before.
- A refund to the wallet follows the existing two-person rule for staff refunds. It is credited when approved, and the refund key
  makes it idempotent.
- A paid order is never changed to unpaid automatically. The payment method of a paid or delivered order is never changed.

## Customer API

`GET /me/wallet` requires sign-in. The response is sent with `Cache-Control: private, no-store`.

```json
{ "data": { "enabled": true, "balance": {...}, "lifetime_credited": {...}, "expiry_days": null, "next_expiry_at": null,
  "entries": [ { "id": 12, "direction": "credit", "source": "refund", "title": "Refund", "amount": {...}, "balance_after": {...},
                 "order_id": "…", "order_number": "AB100024", "created_at": "…", "expires_at": null } ] } }
```

- While the wallet is off, the response is `{ "data": { "enabled": false } }`.
- `GET /app-config` includes `wallet_enabled` (bool), so the clients know whether to show the wallet before sign-in.

## Clients

- **Web store**
  - `/account/wallet`: the balance, how the wallet works, the expiry note and the activity.
  - A wallet card on the account overview.
  - At checkout, the "Use my wallet balance (QAR X)" switch, plus the rows "From your wallet" and "Left to pay".
  - The order page shows the "From your wallet" row (`totals.wallet_paid`).
- **Customer app**
  - A profile row with the balance.
  - The `/wallet` screen, also reachable by the `albahar://wallet` deep link.
  - The same checkout switch and summary rows.
  - The bottom bar shows what is left to pay.
  - The order page shows the "From your wallet" row.

## Dashboard

- **Customer page → Wallet tab**
  - Shows the balance and the ledger.
  - Manual credit or debit with a reason (`wallet.adjust`).
  - An adjustment above `wallet.approval_above` waits for a second admin (`wallet.approve`). Nobody can approve their own adjustment.
  - Every step is audited (`wallet.adjustment_requested`, `_approved`, `_rejected`).
- **Finance → Customer wallets (`/admin/wallet`, `wallet.view`)**
  - The total liability, meaning the sum of all balances.
  - Movements by source for a chosen period.
  - The latest movements.
  - Wallets whose balance differs from their ledger.
  - The approval queue (`wallet.approve` to decide).
- **Settings → Wallet:** every setting below.

## Settings

| Key | Default | Meaning |
|---|---|---|
| `wallet.enabled` | `false` | Master switch. |
| `wallet.refund_destination` | `original` | Where automatic refunds go: `original` or `wallet`. |
| `wallet.approval_above` | `500.00` | A manual credit or debit above this amount needs a second admin. `0` means every one does. |
| `wallet.expiry_days` | `0` | How long a credit stays usable. `0` means it never expires. Expired credit is taken oldest first. |

## Permissions

| Permission | Roles that have it |
|---|---|
| `wallet.view` | admin, super admin, accountant, customer support |
| `wallet.adjust` | admin, super admin |
| `wallet.approve` | admin, super admin |

## Schedules

- `wallet:expire`: daily at 02:25 Qatar time. It does nothing unless an expiry is set.
- `wallet:verify`: daily at 02:35. It exits with 1 and logs `wallet.ledger_drift` when any wallet differs from its ledger. The
  System health card shows the failed task.
