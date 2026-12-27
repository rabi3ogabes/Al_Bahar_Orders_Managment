# SADAD integration

The rules this integration follows, in order: **(1)** no customer is charged without getting an order, or a staff member is
alerted at once; **(2)** one payment never produces more than one order; **(3)** nothing is "paid" without SADAD's own signed
word; **(4)** no amount different from the order goes through unnoticed; **(5)** speed and looks come after that. When the
system is in doubt about money it does not act automatically: it records the case and puts it in front of a person
(Finance → Payment alerts).

## Flow (hosted Web Checkout)
1. Checkout creates the order (`pending_payment`, stock reserved for the 30-minute payment window, prices and coupons
   fixed in the order's snapshot) and a `payments` row whose UUID is the reference sent to SADAD as `ORDER_ID`. The
   amount is always the server's; the app and the web store never send one.
2. The app (secure in-app browser) or the web store opens a **signed, short-lived** page (`/payments/sadad/{payment}/start`)
   that auto-posts the server-built form to SADAD. `CALLBACK_URL` is the **browser return page**
   (`/payments/sadad/return`), not the webhook.
3. **SADAD's webhook** `POST /webhooks/sadad` (register this address in SADAD's merchant panel) is the source of truth:
   - signature `sha256(secret + values sorted by key)`, compared with `hash_equals`; the secret is chosen from the saved
     settings for the current mode (sandbox or live), never from the request;
   - statuses `3` paid, `2` declined (reason in `message`), `1` in progress (wait); a text status such as
     `cancelled transaction` is a cancellation by the customer;
   - **always answered HTTP 200 `{"status":"success"}`**, also for a forged call (ignored, logged without secrets, counted as
     an info alert) and for our own error (a `processing_error` alert; the stored copy is finished by the reconciliation).
4. The **browser return** shows a bilingual waiting page that asks a signed status link every 2 s for about 12 s, then
   sends the customer to the app (`albahar://payments/{id}/return`) or the web order page, which keep checking. A return
   carrying SADAD's own AES checksum is applied like the webhook (both are idempotent with each other). An **unsigned**
   return never changes a payment: a "paid" claim is remembered (`metadata.browser_signal`), a status check is started after
   the response, the order is **not cancelled** at the end of its window, and finance gets a critical
   `browser_paid_unconfirmed` alert after 10 minutes.
5. One place turns SADAD's word into money state (`PaymentService::apply`, under row locks):
   - paid, amount right → paid; the order is confirmed and its stock kept;
   - paid with a different amount (compared numerically, 0.005 margin, riyals or dirhams `19800` = 198.00, commas allowed;
     against the attempt **and** the order's amount due) → held as `processing`, critical `amount_mismatch`;
   - paid without a readable amount → paid, warning `amount_unverifiable` (field names only, never values);
   - declined, then a success with a **new** transaction number under the same reference (the customer tried another card)
     → the attempt is reopened and paid; the late decline that arrives 25–30 minutes later changes nothing;
   - success on an attempt a retry replaced → that attempt is paid, the newer open one cancelled;
   - a second success on an order already paid → critical `duplicate_charge` (refund it);
   - a transaction number already used by another payment → critical `transaction_already_used`;
   - success after the order expired or was cancelled → never resurrected: critical `charged_no_order` (refund or re-create);
   - success whose reference we never issued, or the SDK's dummy `1234567890`: matched by amount only when exactly one
     customer has such a payment in the last 30 minutes; otherwise critical `charged_no_order`. Transaction numbers shorter
     than 8 characters are never used to match.
6. Every webhook copy is stored once (`payment_webhook_events`, unique provider + event id). A copy whose processing failed
   half-way is processed again (at most 5 times) instead of being called a duplicate.
7. Scheduled jobs (one run at a time, on one server, heartbeat on the dashboard's System health card):
   `payments:reconcile-pending` every 5 minutes (status API check of open attempts, unfinished webhook copies, unconfirmed
   browser claims) and `orders:expire-unpaid` every minute (releases stock of abandoned payments, after a last status check).
8. The status API (optional) is called with a 5 s connect / 15 s total timeout and SADAD's raw token in `Authorization` (no
   "Bearer"). If it fails it is left alone for **30 minutes** (warning `status_api_down`); webhooks keep working. A status
   API answer of "declined" for a payment SADAD's signed message calls paid is a contradiction: nothing is applied,
   critical `conflicting_result`.

## What the customer sees
`GET /api/v1/payments/{id}` returns `failure_code` and a sentence in the customer's language: `bank_declined` (with SADAD's
reason when given: "Your bank declined the payment (Insufficient funds). You can try another card."),
`cancelled_by_customer` ("Your order is saved, and you can pay whenever you are ready."), `expired`; and `confirming: true`
while a browser "paid" waits for SADAD's confirmation ("Please do not pay again"). The app and the web store offer another
card from the order page (`POST /orders/{id}/payments` with an Idempotency-Key).

## Dashboard
- **Settings → Integrations**: switch, environment (sandbox/live), merchant ID, registered website, live secret key,
  sandbox secret key, checkout page address, status API address and token, fees. Keys are stored encrypted. These settings
  take precedence over the server's `SADAD_*` environment values. SADAD is offered at checkout only when it is switched on
  AND the merchant ID, the key of the chosen environment and the checkout address are set.
- **Finance → Payment alerts**: every case above, critical first, deduplicated (a repeat raises its count), with the next
  step for each; resolved with a note (kept in the audit log) by people allowed to override payments. Open critical alerts
  also appear in **Operations → Needs attention**.
- Finance → Payments and Reconciliation keep the review flags (late capture, amount mismatch, pending too long).

## Alert codes
| Code | Severity | Meaning |
|---|---|---|
| charged_no_order | critical | SADAD says the customer paid; there is no order to give (unknown reference, expired order) |
| amount_mismatch | critical | Paid amount differs from the order; order held |
| duplicate_charge | critical | The order was already paid; a second charge arrived |
| transaction_already_used | critical | The SADAD transaction number belongs to another payment |
| conflicting_result | critical | SADAD's signed message and its status API disagree, or a success reuses a declined transaction |
| processing_error | critical | Our code failed on a SADAD notice (retried automatically) |
| browser_paid_unconfirmed | critical | The browser said paid; SADAD has not confirmed in 10 minutes (order kept) |
| amount_unverifiable | warning | Paid, amount missing or unreadable |
| order_followup_failed | warning | Paid, but a later step (notification…) failed |
| status_api_down | warning | Status service failed; paused 30 minutes |
| invalid_checksum | info | A notice with a wrong signature was ignored |

## Capability matrix

| Capability | Default | Behaviour when off |
|---|---|---|
| hosted_checkout | on | — |
| status_api | on only when a status API address is set | rely on signed webhooks + reconciliation |
| refund_api | **off** | refunds are processed manually with dual approval and a recorded reference |
| void | off | unpaid attempts are cancelled locally |
| authorize_capture | off | not used |

## After a failed card payment
- **Pay on delivery instead** (`POST /api/v1/orders/{id}/payment-method`, `payment_method` `cod` or `pay_at_pickup`, Idempotency-Key):
  offered only where checkout would offer it (`offline_switch` on the order says which, or why not). SADAD's status service is
  asked first; open card attempts are closed; the order is confirmed like a cash order (`OfflinePaymentSwitch`).
- **`paid_after_cod`**: SADAD confirms a card payment after that switch. Never a second order. No cash taken and order still going:
  the order becomes paid by card and the cash collection is cancelled; otherwise nothing changes. Either way a critical payment
  alert tells staff what to do (`PaymentService::paidAfterSwitch`).
- **Payment link** (`POST /api/v1/orders/{id}/payment-link`, or "Get payment link" on the dashboard order page): a signed
  `/pay/{order}` page valid until the payment time ends; each tap opens a fresh SADAD attempt (`PaymentLinks`, `PayLinkController`).
- **SADAD's fee**: `servicecharge` from the status service is saved as `payments.metadata.provider_fee`; the scheduled
  reconciliation asks once for payments confirmed by the webhook. Reports use it, else the dashboard rate (marked estimated).

## ⚠ To confirm in SADAD's sandbox before go-live
SADAD's developer site could not be reached from the build environment; the field names below follow the owner's SADAD
rules document and are **assumed, not measured**. Confirm each with one sandbox payment per case and adjust
`SadadGateway` if any differ:
1. Webhook field names: `websiteRefNo`, `transactionNumber`, `transactionStatus`, `txnAmount`/`TXNAMOUNT`/`amount`,
   `message`, and the name of the signature field (accepted: `signature`, `checksumhash`, `hash`).
2. Exact signature input (values sorted by key, concatenated after the secret; numbers as sent).
3. Status API address, request body and response fields (`transactionStatus`, amount, `servicecharge`).
4. Web Checkout form fields and the AES-128-CBC checksum of the browser return (`RESPCODE`, `TXNAMOUNT`, `ORDERID`).
5. Whether a retry with another card keeps the same `websiteRefNo` and gets a new `transactionNumber` (assumed).
6. Refund API availability (keep refunds manual until confirmed).
7. Settlement report format for automated reconciliation.

## Configuration
Preferred: the dashboard (above). Fallback environment values: `SADAD_ENABLED`, `SADAD_MODE`, `SADAD_MERCHANT_ID`,
`SADAD_SECRET_KEY`, `SADAD_WEBSITE`, `SADAD_CHECKOUT_URL`, `SADAD_STATUS_URL`, `SADAD_REFUND_SUPPORTED`. Never log, commit
or put these values in the app or the web store. Card numbers, CVV and OTP never reach our servers (hosted page).

Covered by tests: `tests/Feature/Commerce/PaymentsTest.php`, `tests/Feature/Commerce/SadadRulesTest.php`.
