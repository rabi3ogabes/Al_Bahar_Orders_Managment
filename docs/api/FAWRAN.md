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
  `payments.provider` is `fawran`; `payments.provider_reference` stays null (a bank reference is typed by the customer and is not unique per
  provider). A verified payment captures exactly the order's amount; what arrived is kept on the transfer (`received_amount`) and in the
  payment's `metadata.fawran` (`transfer_id`, `bank_reference`, `received`, `verified_by`, `at`), plus `metadata.fawran_overpaid` when more arrived.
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

## Settings (Dashboard → Finance → Fawran transfers → Settings tab, keys `payments.fawran.*`)

`enabled` (default false) · `alias_mobile` (Qatar mobile registered for Fawran, optional) · `iban` (QA IBAN, optional, validated: `QA`, 2 check
digits, 4 letters, 21 letters/digits; shown grouped by 4) · `account_name` · `bank_name` · `report_window_minutes` (default 30) ·
`require_receipt` (default true) · `retry_window_hours` (default 24) · `staff_alert_minutes` (default 30) · `admin_alert_minutes` (default 120) · `min_order` / `max_order`
(nullable). None of these are secrets; the owner types them in the dashboard.

### Where the money goes (approved 1 Jan 2027)

The banks' "New Fawran beneficiary" screen has two tabs, and `account_type` (`individual`, the default, or `corporate`) says which one the
customer opens:

| Type | Ways to reach the account (any one is enough), in the bank app's order | Bank app |
|---|---|---|
| `individual` | `alias_mobile` (mobile), `alias` (3–40 letters, digits, `. _ - @`, no spaces), `iban` | one field "Mobile number/IBAN/Alias" |
| `corporate` | `cr_number` (CR), `er_number` (ER), `iban`, `cl_number` (CL) | four tabs CR · ER · IBAN · CL, the number after a fixed "CR-" |

CR, ER and CL numbers are stored as typed without spaces, upper case, Arabic digits as western ones and the bank app's own prefix (`CR-`) dropped:
letters, digits, `-` or `/`, at most 25, with a digit. Fawran can be switched on only when `account_name` and at least one way of the chosen
type are filled; values of the other type are kept (for a switch back) but neither count nor are shown. No migration: these are key-value settings.

## Customer API

Checkout quote: `payment_methods` includes `{ "code": "fawran", "available": bool, "reason": null | "outside_limits", "limits"?: {min,max} }`
**only when Fawran is enabled** (switched on AND configured). `limits` is present only when `reason` is `outside_limits`; `min` and `max` are money
objects `{amount, currency, formatted}` like cash on delivery's limits, `null` when that limit is not set. Placing the order with
`payment_method: "fawran"` creates the order as `pending_payment` with `payment_due_at = now + report_window_minutes`, reserves stock until then,
and answers the usual `payment` object with `"action": "fawran_transfer"`, `"redirect_url": null` AND a `fawran` key holding the same block as the
order detail below. (The same `payment` object read later says `"action": "none"` once nothing can be reported.)

`pay_to.methods` is what the apps show: every way of the account's type that is filled, in the bank app's order, with its label, the value shown
and the value copied, and the steps in the bank app (label and steps in the request's language). `alias_mobile` and `iban` stay for apps older
than the list; `alias_mobile` is `null` for a corporate account. The company page (`fawran`) and the staff order payment (`fawran.pay_to`) send
the same object.

Order detail (`GET orders/{id}`) always has the key `fawran`: `null` for an order paid another way, else this block. `can_pay` (card payment) is
always `false` for a Fawran order.

```json
{
  "state": "awaiting_transfer | awaiting_verification | verified | rejected | expired",
  "amount": { "amount": "39.00", "currency": "QAR", "formatted": "QAR 39.00" },
  "reference": "AB100024",
  "pay_to": { "alias_mobile": "+974 5xxx xxxx" | null, "iban": "QA.. .... (grouped)" | null, "account_name": "...", "bank_name": "..." | null,
              "account_type": "individual | corporate",
              "methods": [ { "type": "mobile | alias | iban | cr | er | cl", "label": "CR number", "value": "12345 (shown)", "copy": "12345 (copied)",
                             "steps": ["Fawran", "New beneficiary", "Corporate", "CR"] } ] },
  "report_due_at": "ISO-8601" | null,
  "require_receipt": true,
  "can_report": true,
  "last_report": null | {
    "submitted_at": "ISO-8601", "status": "submitted|verified|rejected",
    "reported_amount": { "amount": "39.00", "currency": "QAR", "formatted": "QAR 39.00" },
    "sender_name": "...", "sender_account_hint": "1234", "sender_bank": "..." | null, "bank_reference": "..." | null,
    "sent_at": "ISO-8601" | null, "has_receipt": true,
    "reject_reason": "..." | null, "reject_reason_label": "..." | null, "review_note": "..." | null
  },
  "can_switch_to": ["cod", "pay_at_pickup"],
  "server_now": "ISO-8601"
}
```

`last_report` is the latest report and echoes what the customer reported (never the receipt itself or its path: only `has_receipt`).
`review_note` is filled only for a rejection (it tells the customer what to fix); a confirmation's note stays with the team. `server_now` is the
server's clock when the block was built, so an app can correct a phone clock that is off before counting down to `report_due_at`. All times are
ISO-8601 in Qatar time (+03:00).

`can_report` is true while the order is `pending_payment`, `report_due_at` has not passed and no report is awaiting verification. After a
rejection `report_due_at` becomes now + `retry_window_hours` and `can_report` is true again until then. `can_switch_to` reuses the existing offline switch
(`POST orders/{id}/payment-method`), allowed only while nothing is paid and nothing is awaiting verification.

`POST orders/{id}/fawran-transfer` (multipart, customer's own order, throttled 10/hour per user):
fields `sender_name` (required, 2–120), `sender_account_hint` (required, exactly 4 digits), `sender_bank` (optional, up to 60), `bank_reference`
(optional, up to 64, letters/digits/-, stored in capitals), `reported_amount` (required, money: up to 2 decimals, above zero), `sent_at`
(optional, ISO-8601 with its offset, e.g. `2026-12-29T09:15:00+03:00`; stored in UTC; refused when more than 2 minutes in the future, the room
left for a phone clock that runs fast), `receipt` (image jpeg/png/webp up to 8 MB; required when `require_receipt`). Arabic-Indic digits are
read as western digits. Answers `200` with exactly the same body as `GET orders/{id}` (`{"data": Order}`), so the app replaces the order it shows.
Errors: `fawran_report_not_allowed` (409: the order does not wait for a Fawran payment, or a report is already `submitted`, including the same
report sent twice; no idempotency key is needed), `fawran_report_window_passed` (409), `not_found` (404, someone else's order), validation errors
in the usual shape (422). Over the limit: `429` with `code: "too_many_requests"`, the `Retry-After` header and `context.retry_after` (seconds), the
usual error shape (every throttled endpoint of the API now carries `context.retry_after`). Customer text is stored as plain text (markup, control
and direction-override characters removed) and always escaped. The receipt is decoded and written again as a plain JPEG on the private disk:
nothing the phone put in the file (location, device) is kept.

The customer is notified (push + in-app, existing notification settings) on `order.fawran_verified` and `order.fawran_rejected` (with the
reason). The order's realtime channel receives the change.

## Staff API (`/api/v1/admin`, permission `payments.verify_transfer`, scoped to the staff member's branches; admins see all)

Route names `api.v1.admin.fawran-transfers.*`. A transfer outside the person's branches answers `404` (never `403`); without the permission `403`.

- `GET fawran-transfers?status=submitted|verified|rejected&branch_id=&per_page=` (default `submitted`, 50 a page) → waiting ones oldest first,
  decided ones latest decision first. `meta`: `current_page`, `per_page`, `total`, `last_page`, `counts` {`submitted`, `verified`, `rejected`}
  (every status, same scope and `branch_id`, for the tabs) and `staff_alert_minutes` / `admin_alert_minutes` from the settings (colour the
  waiting time like the dashboard: amber from the first, red from the second). Each item: `id`, `order` {id, number, customer_name, customer_phone, status, payment_status},
  `branch` {id, code, name}, `expected_amount`, `reported_amount`, `amount_matches` bool, `sender_name`, `sender_account_hint`,
  `sender_bank`, `bank_reference`, `sent_at`, `submitted_at`, `waiting_minutes`, `receipt_url` (short-lived signed URL) | null,
  `duplicate_reference` null | {order_number, status} (same `bank_reference` already used on another order), `attempt`, `status`,
  and once decided `received_amount`, `reviewed_by` {id, name}, `reviewed_at`, `reject_reason`, `reject_reason_label`, `review_note`.
  `receipt_url` works for 10 minutes. `expected_amount`, `reported_amount` and `received_amount` (null until confirmed) are money objects
  {amount, currency, formatted}; `reviewed_by` is {id, name} | null, `reviewed_at` ISO-8601 | null.
- `GET fawran-transfers/{id}` → the same plus `earlier_reports`: the order's other reports, newest first, in the same item shape without
  `receipt_url`.
- `POST fawran-transfers/{id}/verify` {`received_amount` (required), `note`?, `confirm_checked_bank`: true (required)} →
  `received_amount` < expected: refused (`fawran_amount_short`, 422); = expected: payment `paid`, order paid and confirmed;
  > expected: paid for the expected amount, and a payment alert `fawran_overpaid` (critical) is raised for a refund of the difference.
  `received_amount` is a decimal string with up to 2 decimals. When the order no longer waits for payment (cancelled, or paid meanwhile) the
  answer is `fawran_order_closed` (409) and nothing is paid; the person sends the money back by bank transfer.
- `POST fawran-transfers/{id}/reject` {`reason` (one of the codes above), `note`? (required for `other`)} → attempt `failed`, order stays
  `pending_payment` (not cancelled), `payment_due_at` = now + `retry_window_hours`, stock reservations extended to it; customer notified
  and may report again or switch method.
- Both are idempotent per transfer and lock the row: a second decision answers `fawran_already_decided` (409) with `context` {`status`
  (`verified` | `rejected`), `reviewed_by` {id, name} | null, `reviewed_at`}, so the app can say who decided first. Every decision is audited
  (`payment.fawran_verified` / `payment.fawran_rejected`) with who, when, amounts and note.
- `GET fawran-transfers/{id}/receipt` → the image (`image/jpeg`, `Cache-Control: private, no-store`), for permitted staff only (signed URL
  target: no signature, a changed or an expired one is `403`; a valid link opened by someone of another branch is `404`).

Realtime: when a report arrives and when it is decided, the order's branch hears `fawran.transfer.updated` on `private-branches.{branch_id}`
(the channel the staff apps already hear `dispatch.updated` on) with {`id`, `order_id`, `number`, `branch_id`, `status`, `attempt`,
`submitted_at`, `reviewed_at`, `waiting`} (`waiting`: reports of that branch still waiting). No customer data and no amounts: the app re-reads the
list or the row. A refused decision sends nothing.

The dashboard has the same page (Finance → Fawran transfers, route `admin.fawran.index`) with the two dialogs, the order page panel, a count in the
menu and in Needs attention, and the settings tab (seen with `settings.view`, changed with `settings.edit`).

## Time limits and alerts (scheduler)

- `pending_payment` Fawran orders with no report `submitted` whose `payment_due_at` passed → cancelled like unpaid card orders
  (`payment_expired`), stock released. That covers both "never reported" (30 minutes) and "rejected and not reported again" (24 hours).
- While a report is `submitted` the order is never auto-cancelled and its stock reservations have no expiry (like a paid order).
- A report `submitted` for `staff_alert_minutes` → staff alert (Needs attention + notification to the branch's verifiers, once);
  for `admin_alert_minutes` → admin alert (payment alert `fawran_unverified`, once). Both are cleared by the decision.
- How: the cancellation rides on `orders:expire-unpaid` (every minute, no bank to ask); the alerts are `payments:fawran-alerts` (every minute).
  The staff notification is the event `staff.fawran_waiting` (push and inbox, controlled on the dashboard like the other staff events; inbox
  only during quiet hours). Its push data: `event` = `staff.fawran_waiting`, `kind` = `fawran_transfer_waiting`, `transfer_id`, `order_id`,
  `number`, `branch_id`, `deep_link` (the dashboard page), `notification_id`. Needs attention (dashboard, and `GET /admin/dispatch/attention`
  for the staff app) lists every waiting report from the first minute as kind `fawran_transfer_waiting` (id `fawran_transfer_waiting:{transfer id}`,
  `target` `verify_transfer`, `transfer_id`, `order_id`): normal, amber after `staff_alert_minutes`, red after `admin_alert_minutes`. `admin_alert_minutes` is never earlier than `staff_alert_minutes`.

## Never

- A paid Fawran payment never becomes unpaid automatically; only the refund flow reduces it.
- The payment method of a paid or delivered order never changes.
- Receipts are never public; their paths never appear in an API answer, only short-lived signed URLs for permitted staff.
- No SQL error or exception text reaches a customer.

## Money in the books

Fawran money arrives in the bank, never in a cash drawer: it is not part of any cash hand-in. The daily close shows it on its own row
("Paid by Fawran transfer"), `sales_by_payment_method` has a `fawran` row, and the report `fawran_reconciliation` (permission
`reconciliation.view`) lists every report of the period with a check: `waiting`, `overpaid`, `duplicate_reference`, `rejected` or `ok`. A refund of
a Fawran payment is paid back by bank transfer (`manual_bank_transfer`).

## Bank statement matching (dashboard only)

Finance → Fawran transfers → **Match bank statement** (routes `admin.fawran.statements` and `admin.fawran.statements.show`). Finance uploads the
statement the bank gives; the dashboard suggests which credit pays which waiting transfer, and a person confirms. No API endpoint and nothing
new in the staff app: the staff list only gains the field `source` on each item (below).

**Flow**
1. *Upload.* CSV (`.csv`, `.txt`, `.tsv`) or Excel (`.xlsx`), at most 5 MB and 5,000 lines, with the bank's name (the Fawran settings' bank by
   default; any other typed). The file goes to the private disk (`bank-statements/{id}/{random}.{csv|xlsx}`); its path is never shown.
2. *Columns.* The header row and the columns are found from their names (English and Arabic) and their content, or from what was remembered
   for that bank. The person can change any of them, see the first 10 lines exactly as they will be read, and say whether 03/04/2026 is
   day-first (default) or month-first (guessed from the file). "Remember these columns for {bank}" keeps them by column name for the next file.
3. *Find matches.* Every line is read; debits are kept aside, lines whose date or amount cannot be read are flagged, totals and opening or closing
   balances are skipped. Credits get a suggestion with a confidence and its reasons. Nothing is confirmed.
4. *Review and confirm.* Tabs Suggested / No match / Confirmed / Set aside & other. High lines are ticked for the person; they can untick them or
   tick others, then "Confirm selected" (with "I checked these credits in the bank account"). One result per line: confirmed, refused with the
   reason, or skipped.
5. *By hand.* "Not this one" takes a suggestion away (matching again leaves that line alone); "Link to an order" finds a Fawran order of the
   person's branches by its number; "Not a customer payment" sets a credit aside with an optional note (undo possible).
6. *History.* Each upload is kept: who, when, file name, bank, period, lines, credits, suggested, confirmed (count and amount), no match, and
   the result as CSV (UTF-8 with its mark so Excel shows the Arabic; text that a spreadsheet would run as a formula gets a `'` in front).

**Reading the file**
- CSV in UTF-8 (with or without BOM), UTF-16 (LE/BE, with or without BOM) or Windows-1256 (Arabic Excel); separator `,` `;` tab or `|`, found
  from the file. Excel: the first sheet only; a formula is never run: its saved value is read, or the formula text when it has none.
- Refused with a clear message, leaving nothing behind: an old `.xls`, an `.ods`, any other type, an empty or binary file, more than 5 MB,
  more than 5,000 lines, an `.xlsx` that is not a workbook (or too many parts / too big unpacked).
- Dates: `dd/mm/yyyy`, `mm/dd/yyyy` (when chosen), `yyyy-mm-dd`, `dd-MMM-yyyy` and `MMM d, yyyy` (English and Arabic month names), `yyyymmdd`,
  Excel date numbers; with or without a time (24 h, AM/PM, ص/م). The statement's dates are Qatar time.
- Amounts: thousands separators (`1,234.50`, `1.234,50`, `1 234,50`), Arabic digits and separators (`١٬٢٣٤٫٥٠`), currency words (QAR, ر.ق),
  `CR`/`DR`, دائن/مدين, minus before or after, parentheses. Money in and out either in two columns (credit, debit) or one signed column
  (with or without a Dr/Cr column). Only credits are matched.
- Columns recognised (name or one close to it): date — Transaction date, Posting date, Value date, التاريخ, تاريخ العملية; description —
  Description, Narrative, Details, Particulars, Remarks, البيان, الوصف, التفاصيل; reference — Reference, Ref no, Transaction ID, Cheque no, المرجع,
  رقم المرجع, رقم العملية; credit — Credit, Deposit, Money in, دائن, إيداع, وارد; debit — Debit, Withdrawal, Money out, مدين, سحب, صادر;
  amount — Amount, Value, المبلغ, القيمة; Dr/Cr mark — Dr Cr, Type, مدين/دائن, النوع; balance — Balance, Running balance, الرصيد; sender —
  Sender, Remitter, Payer, From, المرسل, اسم المحول.
- Duplicates: a credit with the same date, amount and reference (or, without a reference, the same description) as an earlier line of the
  same file, or of an earlier statement the person sees, is a duplicate and never matched. Whoever uploaded it, the same credit is confirmed
  once at most (checked when confirming, and a unique index on confirmed lines).

**Matching** — candidates are the transfers `submitted` in the person's branches and the Fawran orders still waiting for a transfer
(`pending_payment`, not paid, no report waiting). Points per candidate:

| Clue | Points |
|---|---|
| Amount equals what the order still owes | +40 |
| Amount equals what the customer reported (but not the order) | +20 |
| More than the order | +5 |
| Less than the order (against; the confidence is Low) | −20 |
| Order number (`AB…`) in the reference / in the description | +35 |
| Order digits alone in the text | +25 |
| Bank reference equals the reported one | +35 |
| Reported reference (6+ characters) inside the reference or description | +30 |
| Sender name matches the reported sender or the customer (Arabic and English spellings compared) / is similar | +15 / +8 |
| Last 4 account digits reported appear on the line | +5 |
| Date within 2 days of the report (or of the order when nothing was reported) | +10 |
| Date more than 2 days away (against) | −20 |
| Date before the order was placed (against) | −40 |

Below 20 points nothing is suggested. **High**: 70+ with the exact amount and nothing against; **Medium**: 45+; **Low**: the rest from 20.
Each candidate goes to one line and each line to one candidate, best score first. When another candidate (or another line) is within 10
points, the reason "Another transfer fits too" / "Another line fits too" is added and the confidence drops one step.

**Confirming** — every line goes through `FawranService`, with all its rules and locks, and the line is marked used in the same transaction:
- a reported transfer: `verify` with the statement's amount as `received_amount` and a note citing the statement ("Bank statement “file”, line
  n: date, amount, ref …"). Less than the order: refused (`fawran_amount_short`); already decided: refused (`fawran_already_decided`); order
  closed: refused (`fawran_order_closed`); more: confirmed for the order, the difference handled as an overpayment (alert or wallet, as usual).
- an order whose customer never reported the transfer: **Record transfer and confirm** in one transaction (`recordFromStatement`): the report is
  created on the customer's behalf (sender from the statement, reference from the statement, no receipt, `sender_account_hint` `""`,
  `source: "statement"`), then verified exactly as above. Order history `fawran_recorded` (staff only); a turned-down earlier report gets a new
  payment attempt.
- A line confirmed once is never used again; a refused line stays open with its last refusal shown.

`fawran_transfers.source`: `customer` (reported from the app) | `statement` (recorded by finance from the bank statement). The staff list and
item (`GET fawran-transfers`) carry it as `source`; `sender_account_hint` may be `""` and `receipt_url` null for `statement`.

**Permissions and scope** — `payments.verify_transfer` to open the pages, upload, match and confirm, scoped like the Fawran page: a branch
manager sees their own statements and is suggested (and may link and confirm) only transfers and orders of their branches; the accountant and
the admins see every statement and every branch. A statement of someone else is `404`.

**Audit** — `bank_statement.uploaded`, `.matched` (columns used, counts), `.columns_reopened`, `.rematched`, `.line_linked`, `.line_unlinked`,
`.line_set_aside`, `.line_reopened`, `.line_confirmed`, `.confirmed` (the run: confirmed, refused, skipped), `.exported`; plus the payment's own
`payment.fawran_recorded` and `payment.fawran_verified` (with `source`).

**Never automatic** — nothing is confirmed without a person ticking it and confirming; a formula in a file is never run; a debit, an unreadable
line or a duplicate is never matched; a credit is never confirmed twice; the columns cannot change once a line was confirmed, linked or set
aside; the uploaded file is never public.

## Deploy

Run the migration, then `php artisan db:seed --class=RolesAndPermissionsSeeder --force`: it creates `payments.verify_transfer` and gives it to
the branch manager (own branches), the accountant (every branch, through `payments.*`) and the admins. Anyone else gets it per person in the
branch access screen ("Verify Fawran transfers"). Fawran stays off until the owner fills in the settings and switches it on.

## Changes after approval (29 Dec 2026)

Decided with the web store and app builders; every client follows this file:
1. `last_report` echoes what the customer reported (`reported_amount`, `sender_name`, `sender_account_hint`, `sender_bank`, `bank_reference`,
   `sent_at`, `has_receipt`).
2. The `payment` answer at checkout carries `fawran` next to `action: "fawran_transfer"`; the order detail always has the key `fawran` (null for
   other methods).
3. The quote's Fawran `limits` are money objects, `null` when unset.
4. The block carries `server_now`.
5. A report while one is `submitted` is `409 fawran_report_not_allowed`, also when it is the same report again.
6. `429` carries `context.retry_after` (seconds) in the usual error shape.
7. `POST orders/{id}/fawran-transfer` answers exactly like `GET orders/{id}`.
8. `sent_at`: ISO-8601 with offset, stored in UTC, refused more than 2 minutes ahead.
9. Out of limits is `outside_limits`.
10. `can_pay` is false for Fawran orders.
11. Added while building: `fawran_order_closed` (409) on verify; the staff list adds the decision fields and `per_page`; a transfer outside
    the person's branches is `404`.
12. Staff API names agreed with the staff app: item `order` {id, number, customer_name, customer_phone, plus status and payment_status};
    money objects; `reviewed_by` {id, name}; `earlier_reports` without `receipt_url`; `fawran_already_decided` context {status, reviewed_by,
    reviewed_at}; list `meta.counts` and the two alert minutes; kind `fawran_transfer_waiting` (Needs attention and the push's `kind`; the push
    event stays `staff.fawran_waiting`); realtime `fawran.transfer.updated` on the branch channel.
13. The report endpoint does not read an `Idempotency-Key` (the API has no general idempotency layer for POSTs): a repeat while the first report
    waits is the 409 of item 5. An app that gets that 409 after a lost answer re-reads the order, which shows `awaiting_verification`.
14. Added with bank statement matching: staff items carry `source` (`customer` | `statement`). A `statement` transfer was recorded by finance
    from the bank statement: no receipt (`receipt_url` null), `sender_account_hint` may be `""`, and it is already `verified`. Nothing else in
    the customer or staff API changes.

## Staff payment actions on the order (approved by the owner on 30 Dec 2026)

The owner's words: a customer who chooses Fawran places the order; the admin or the branch staff confirm it as paid by Fawran; the admin or the
branch staff can change the payment between Fawran and cash on delivery. Approved choice: **a Fawran order still waits for its payment before it is
prepared** (rule 1 above is unchanged).

Who: the same people who verify transfers (permission `payments.verify_transfer`, the staff feature `fawran_verify`), scoped to their branches; admins
see every branch. An order outside the person's branches answers `404`; without the permission `403`.

### 1. Confirm a Fawran payment from the order (no customer report needed)

The person checked the bank account and the money is there, whether or not the customer pressed "I've sent the transfer". The server records the
report on the customer's behalf with `source` = `staff` (new value next to `customer` and `statement`; no receipt) and confirms it in the same
transaction, with the same rules as `verify`: less than what is due is refused (`fawran_amount_short`, 422, context `expected`), more is confirmed for
the order's amount and the difference goes to the wallet or to finance (`fawran_overpaid`). The time to report does not apply. When the customer has
already reported a transfer that waits, that report is the one to decide: `409 fawran_report_waiting` with context `transfer_id`. The order goes on
like after `verify`: paid, confirmed, the branch is told, the customer gets `order.fawran_verified`.

It also works for an order that is already being prepared or on its way (one that staff switched from cash to Fawran, section 2): it is then paid and
carries on where it is.

### 2. Change the payment method

Between `fawran` and cash: `cod` for a delivery order, `pay_at_pickup` for a pickup order. Only while nothing is paid and nothing collected:

| Reason code | When the change is refused |
|---|---|
| `already_paid` | the order's payment is settled, or an attempt for it was paid (Fawran, SADAD, cash). A wallet part alone does not count: the rest is still due and moves with the new method |
| `order_closed` | the order is cancelled, completed, returned, partly handed over, or a cancellation waits for a manager |
| `method_not_changeable` | the current method is not `fawran`, `cod` or `pay_at_pickup` (card, wallet, company account) |
| `current_method` | the order already pays this way |
| `transfer_awaiting_verification` | to cash: the customer reported a Fawran transfer that waits (confirm or reject it first: the money may be with us) |
| `cash_collected` | to Fawran: a driver or the branch already collected cash on the order |
| `auction_order` | an auction win keeps its own payment rules |
| `fawran_unavailable` | to Fawran: Fawran is switched off or not configured (Finance → Fawran) |
| `outside_limits` | to Fawran: the order is outside the Fawran minimum / maximum |
| `delivery_only` / `not_offered_in_area` / `outside_cod_limits` / `not_offered_at_branch` | to cash: the same rules as at checkout |
| `pickup_order` / `delivery_order` | `cod` asked for a pickup order, or `pay_at_pickup` for a delivery order |

What happens:
- **Fawran → cash**: open Fawran attempts are cancelled, a new cash attempt is created, the order is confirmed like a cash order at checkout (the branch
  is told), the stock is held until delivery, the drivers' cash amounts are worked out again.
- **Cash → Fawran**: open cash attempts are cancelled and a new Fawran attempt is created; delivery cash amounts go to zero.
  - When no part has started (accepted / preparing / later): the order goes back to **waiting for payment** (`pending_payment`), so nothing is prepared
    before the money arrives. The customer has `retry_window_hours` (default 24 h) to pay, else it is cancelled like any unpaid Fawran order; the stock
    is held until then. A driver-led delivery that has not left the branch is cancelled (a new one is offered when the payment is confirmed).
  - When a part is already being prepared or on its way: the order stays where it is (no automatic cancellation), and the goods are **not handed
    over** (delivery or pickup) until the Fawran payment is confirmed: `409 order_awaiting_payment`. The driver's job says so too:
    `payment_pending` = true and the payment note reads "Not paid yet (Fawran transfer). Do not hand it over until the branch confirms the payment.
    Collect no cash."
- Every change: order history (`payment_method` from → to, who; reason `changed_by_staff`, shown to the customer as "Changed by the team"; the
  note stays with the team, in the history metadata and the audit), audit `order.payment_method_changed` (actor, from, to, note), and the
  customer is told with the new event `order.payment_method_changed` (push and inbox, controlled on the dashboard like the other events). The text
  says the new method and, for Fawran, how much to send, to whom and by when.
- A repeat of the same change (a double tap) answers `200` with `meta.changed` = false.

### Staff API (`/api/v1/admin`)

- `GET orders/{order}/payment` → `data`: the order's payment picture and what this person may do:
  ```
  { order: {id, number, status, payment_status, payment_method, fulfillment_type, customer_name, customer_phone, branch: {id, code, name}},
    amount_due: money, paid_total: money,
    fawran: { confirm: {allowed: bool, reason: string|null, reason_label: string|null}, waiting_transfer_id: string|null,
              pay_to: {mobile: string|null, iban: string|null, account_name: string|null, bank_name: string|null} | null },
    change_to: [ {method: "fawran"|"cod"|"pay_at_pickup", label: string, available: bool, reason: string|null, reason_label: string|null} ] }
  ```
  `change_to` lists the methods other than the current one that make sense for the order type (Fawran plus `cod` for delivery, Fawran plus
  `pay_at_pickup` for pickup); `reason_label` is in the request's language. Confirm reasons: `not_fawran`, `already_paid`, `order_closed`,
  `fawran_report_waiting`.
- `POST orders/{order}/fawran-payment` {`received_amount` (required, decimal string, up to 2 decimals), `confirm_checked_bank`: true (required),
  `note`? (≤ 500), `bank_reference`? (≤ 64), `sender_name`? (≤ 120)} → `200` with the same `data` as `GET orders/{order}/payment`, fresh.
  Errors: `fawran_amount_short` (422, context `expected`), `fawran_order_closed` (409), `fawran_report_waiting` (409, context `transfer_id`),
  validation (422).
- `POST orders/{order}/payment-method` {`method`: `fawran` | `cod` | `pay_at_pickup` (required), `note`? (≤ 300)} → `200` with the same `data`
  and `meta.changed` (bool). Refused: `409 payment_change_not_allowed`, context `reason` and `reason_label`.
- `GET fawran-orders?branch_id=&per_page=` → orders waiting for a Fawran payment with no report waiting (pending payment, or switched to Fawran while
  being prepared), oldest first, 50 a page. Each item: `id`, `number`, `status`, `payment_status`, `fulfillment_type`, `customer_name`,
  `customer_phone`, `branch` {id, code, name}, `amount_due` (money), `placed_at`, `payment_due_at` (ISO-8601 | null), `waiting_minutes`,
  `last_rejection` {reason, reason_label, at} | null. `meta`: `current_page`, `per_page`, `total`, `last_page`.
- Money objects are {amount, currency, formatted} as everywhere in this file.
- Realtime: a confirmation sends `fawran.transfer.updated` on the branch channel as `verify` does; a method change changes the order's status or
  payment, which the apps already hear (`dispatch.updated` / the order channel).

The dashboard has the same two actions on the order page (Payment panel: "Confirm Fawran payment", "Change payment method") and a tab "Awaiting
payment" on Finance → Fawran transfers with the same list. The staff app has the same tab on its Fawran screen and the two actions on an order.
