# Fawran bank transfer payments (فوران)

Status: approved by the owner on 29 Dec 2026, with these four choices:

1. An order paid by Fawran is confirmed and prepared only **after** a person has verified the transfer. Until then its stock stays reserved.
2. The transfer is verified by **staff of the order's branch and admins**, through a new permission `payments.verify_transfer`.
3. The customer's **receipt screenshot is required** (a dashboard setting can make it optional later).
4. Time limits: the customer has **30 minutes** after placing the order to report the transfer, or the order is cancelled and the stock
   released, exactly like an unpaid card order. Once the customer has reported a transfer the order is **never cancelled automatically**
   (they may have paid): staff are alerted after 30 minutes without a decision, admins after 2 hours.

Fawran is Qatar Central Bank's instant transfer service (to a mobile number registered for Fawran, or to an IBAN). As far as we know it offers
merchants no public way to confirm a transfer automatically, so a person checks the bank account and confirms. This document is the contract
shared by the server, the dashboard, the web store, the customer app and the staff app.

## Words

| Code | English | Arabic |
|---|---|---|
| method `fawran` | Fawran bank transfer | تحويل فوران |
| order payment status `pending` with method `fawran`, no report yet | Waiting for your transfer | بانتظار تحويلك |
| order payment status `processing` with method `fawran` | Awaiting verification | بانتظار التحقق |
| order payment status `paid` | Paid | مدفوع |
| transfer `rejected` | Transfer not confirmed | لم يتم تأكيد التحويل |

## Data

- `orders.payment_method` and `payments.method` accept `fawran` (the orders check constraint gets `fawran`; migration with a working `down`).
  `payments.provider` is `fawran`.
- Payment statuses are the existing ones: `pending` (order placed, no transfer reported) → `processing` (transfer reported, awaiting
  verification) → `paid` (verified). A rejection sets the attempt `failed`; the customer may report again, which creates a NEW attempt
  (`attempt` + 1), like a card retry. The order's `payment_status` follows the latest attempt.
- New table `fawran_transfers` (one row per report):
  `id` uuid, `payment_id` (fk payments), `order_id` (fk orders), `branch_id` (the order's first fulfillment branch, for scoping),
  `user_id` (customer), `expected_amount` decimal(12,2), `reported_amount` decimal(12,2), `sender_name` string(120),
  `sender_account_hint` string(8) (last 4 digits of the sender's mobile or IBAN, never more), `sender_bank` string(60) nullable,
  `bank_reference` string(64) nullable (the bank's transfer reference), `sent_at` timestamptz nullable,
  `receipt_disk`, `receipt_path` nullable (private disk, like delivery proofs), `status` (`submitted` | `verified` | `rejected`),
  `received_amount` decimal(12,2) nullable, `reviewed_by` (fk users) nullable, `reviewed_at` nullable, `reject_reason`
  (`not_received` | `wrong_amount` | `wrong_reference` | `unreadable_receipt` | `other`) nullable, `review_note` string(500) nullable,
  `staff_alerted_at`, `admin_alerted_at` nullable, `lock_version`, timestamps. Indexes: (`status`, `created_at`), (`branch_id`, `status`),
  (`bank_reference`).

## Settings (Dashboard → Payments → Fawran, keys `payments.fawran.*`)

`enabled` (default false) · `alias_mobile` (Qatar mobile registered for Fawran, optional) · `iban` (QA IBAN, optional, validated: `QA`, 2 check
digits, 4 letters, 21 letters/digits; shown grouped by 4) · `account_name` · `bank_name` · `report_window_minutes` (default 30) ·
`require_receipt` (default true) · `retry_window_hours` (default 24) · `staff_alert_minutes` (default 30) · `admin_alert_minutes` (default 120) · `min_order` / `max_order`
(nullable). Fawran can be switched on only when `account_name` and at least one of `alias_mobile` / `iban` are filled. None of these are
secrets; the owner types them in the dashboard.

## Customer API

Checkout quote: `payment_methods` includes `{ "code": "fawran", "available": bool, "reason": null | "outside_limits", "limits"?: {min,max} }`
**only when Fawran is enabled**. Placing the order with `payment_method: "fawran"` creates the order as `pending_payment` with
`payment_due_at = now + report_window_minutes`, reserves stock until then, and answers the usual `payment` object with
`"action": "fawran_transfer"` plus the `fawran` object below.

Order detail (`GET orders/{id}`) gains, for a Fawran order, `fawran`:

```json
{
  "state": "awaiting_transfer | awaiting_verification | verified | rejected | expired",
  "amount": { "amount": "39.00", "currency": "QAR", "formatted": "QAR 39.00" },
  "reference": "AB100024",
  "pay_to": { "alias_mobile": "+974 5xxx xxxx" | null, "iban": "QA.. .... (grouped)" | null, "account_name": "...", "bank_name": "..." | null },
  "report_due_at": "ISO-8601" | null,
  "require_receipt": true,
  "can_report": true,
  "last_report": null | { "submitted_at": "...", "status": "submitted|verified|rejected", "reject_reason": "...", "reject_reason_label": "...", "review_note": "..." },
  "can_switch_to": ["cod", "pay_at_pickup"]
}
```

`can_report` is true while the order is `pending_payment`, `report_due_at` has not passed and no report is awaiting verification. After a
rejection `report_due_at` becomes now + `retry_window_hours` and `can_report` is true again until then. `can_switch_to` reuses the existing offline switch
(`POST orders/{id}/payment-method`), allowed only while nothing is paid and nothing is awaiting verification.

`POST orders/{id}/fawran-transfer` (multipart, customer's own order, throttled 10/hour per user):
fields `sender_name` (required, 2–120), `sender_account_hint` (required, exactly 4 digits), `sender_bank` (optional), `bank_reference`
(optional, up to 64, letters/digits/-), `reported_amount` (required, money), `sent_at` (optional, not in the future), `receipt` (image
jpeg/png/webp up to 8 MB; required when `require_receipt`). Answers the updated order detail. Errors: `fawran_report_not_allowed` (409),
`fawran_report_window_passed` (409), validation errors in the usual shape. Customer text is stored as plain text and always escaped.

The customer is notified (push + in-app, existing notification settings) on `order.fawran_verified` and `order.fawran_rejected` (with the
reason). The order's realtime channel receives the change.

## Staff API (`/api/v1/admin`, permission `payments.verify_transfer`, scoped to the staff member's branches; admins see all)

- `GET fawran-transfers?status=submitted|verified|rejected&branch_id=` → oldest first: `id`, `order` {id, number, customer name, phone},
  `branch` {id, code, name}, `expected_amount`, `reported_amount`, `amount_matches` bool, `sender_name`, `sender_account_hint`,
  `sender_bank`, `bank_reference`, `sent_at`, `submitted_at`, `waiting_minutes`, `receipt_url` (short-lived signed URL) | null,
  `duplicate_reference` null | {order_number, status} (same `bank_reference` already used on another order), `attempt`, `status`.
- `GET fawran-transfers/{id}` → the same plus the order's earlier reports.
- `POST fawran-transfers/{id}/verify` {`received_amount` (required), `note`?, `confirm_checked_bank`: true (required)} →
  `received_amount` < expected: refused (`fawran_amount_short`, 422); = expected: payment `paid`, order paid and confirmed;
  > expected: paid, and a payment alert `fawran_overpaid` is raised for a refund of the difference.
- `POST fawran-transfers/{id}/reject` {`reason` (one of the codes above), `note`? (required for `other`)} → attempt `failed`, order stays
  `pending_payment` (not cancelled), `payment_due_at` = now + `retry_window_hours`, stock reservations extended to it; customer notified
  and may report again or switch method.
- Both are idempotent per transfer and lock the row: a second decision answers `fawran_already_decided` (409). Every decision is audited
  (`payment.fawran_verified` / `payment.fawran_rejected`) with who, when, amounts and note.
- `GET fawran-transfers/{id}/receipt` → the image, for permitted staff only (signed URL target).

## Time limits and alerts (scheduler)

- `pending_payment` Fawran orders with no report `submitted` whose `payment_due_at` passed → cancelled like unpaid card orders
  (`payment_expired`), stock released. That covers both "never reported" (30 minutes) and "rejected and not reported again" (24 hours).
- While a report is `submitted` the order is never auto-cancelled and its stock reservations have no expiry (like a paid order).
- A report `submitted` for `staff_alert_minutes` → staff alert (Needs attention + notification to the branch's verifiers, once);
  for `admin_alert_minutes` → admin alert (payment alert `fawran_unverified`, once). Both are cleared by the decision.

## Never

- A paid Fawran payment never becomes unpaid automatically; only the refund flow reduces it.
- The payment method of a paid or delivered order never changes.
- Receipts are never public; their paths never appear in an API answer, only short-lived signed URLs for permitted staff.
- No SQL error or exception text reaches a customer.
