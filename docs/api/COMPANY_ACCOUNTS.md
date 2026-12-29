# Company accounts (B2B) — حسابات الشركات

Businesses in Qatar (hotels, offices, clinics, cafés, building managers) buy their kitchen, cleaning, laundry and home essentials from
Al Bahar as a company: they apply once, staff approve them, colleagues join by phone, the company gets its own prices, orders carry the
company and a PO number on the invoice, and, when the owner allows it, the company pays later on account and settles from a monthly
statement.

This document is the contract shared by the server, the dashboard, the web store and the customer app. Everything is **off by default**.

## Settings (Dashboard → Settings → Company accounts, keys `b2b.*`)

| Key | Default | Meaning |
|---|---|---|
| `b2b.enabled` | `false` | The whole feature. Off: nothing shows in the store or the app, `/app-config` says `company_accounts_enabled: false`, and every `/me/company…` endpoint answers `403 feature_disabled`. A quote that asks `for_company` gets the quote error `feature_disabled`. |
| `b2b.pay_on_account.enabled` | `false` | Approved companies with a credit limit may pay company orders later, on account. Only read while `b2b.enabled` is on. |
| `b2b.default_terms_days` | `30` | `7`, `15` or `30`: the payment terms a newly approved company starts with (staff can change them per company). |
| `b2b.max_members` | `20` | People in one company account, the owner and pending invitations included (2–200). |

Factory defaults live in `config/platform.php` (`b2b`); the dashboard overrides them. None of these are secrets.

## Data

- `company_applications`: `user_id`, `status` (`submitted` | `changes_requested` | `approved` | `declined`), `name_en`, `name_ar`?, `cr_number`,
  `contact_name`, `contact_phone` (E.164), `contact_email`, `address_id` + `address_snapshot`, `monthly_spend`
  (`under_5k` | `5k_20k` | `20k_50k` | `over_50k`), the optional CR document (`document_disk/path/mime/size`, private disk), `review_note`,
  `reviewed_by/at`, `submitted_at`, `company_id`, `lock_version`. **One open application per customer** (partial unique index on
  `submitted`/`changes_requested`).
- `companies`: names, `cr_number` (unique, case-insensitive), contact, address snapshot, `monthly_spend`, `status` (`active` | `suspended`),
  `owner_id`, `application_id`, `discount_percent` (0–50), `on_account_enabled`, `credit_limit` (≥ 0), `payment_terms_days` (7 | 15 | 30),
  `internal_note`, `approved_by/at`, `lock_version`.
- `company_members`: `company_id`, `user_id`, `role` (`admin` | `buyer`), `is_owner`, `removed_at/by`. **A person belongs to at most one
  company** (partial unique index on `user_id` where not removed).
- `company_invitations`: `phone` (E.164), `role`, `status` (`pending` | `accepted` | `declined` | `revoked`), `expires_at` (14 days),
  one pending invitation per company and phone.
- `company_price_rules` (`category_id`?, `percent` 0–50) and `company_product_prices` (`product_id`, `product_variant_id`?, `price` > 0).
- `company_ledger_entries` (append-only): `type` (`order` | `order_change` | `cancellation` | `refund` | `payment` | `adjustment`), `direction`
  (`debit` | `credit`), `amount` > 0, `order_id`?, `method`? (`bank_transfer` | `fawran` | `cheque` | `cash`), `reference`? (unique per company
  for payments), `entry_date`, `due_date`?, `note`?, `created_by`.
- `orders`: `company_id`?, `company_snapshot` (`name_en`, `name_ar`, `cr_number`), `po_number`? (≤ 40). `payment_method` accepts `on_account`
  (the check constraint is rebuilt from the live constraint, adding `on_account` only when missing; `down` removes only what it added).

## Customer API (`auth:customer`, prefix `/api/v1`)

Money is always `{amount, currency, formatted}`. Dates are Qatar time (ISO 8601 with `+03:00`); calendar days are `YYYY-MM-DD`.

| Method | Path | Who | Answer |
|---|---|---|---|
| GET | `/me/company` | any customer | `{enabled: true, application, company, invitations[], spend_bands[]}` |
| POST | `/me/company/application` | no company yet | `201` Application. Multipart when a `document` is attached. Sends again an application in `changes_requested`. |
| GET | `/me/company/members` | members of an active company | `{members[], invitations[] (admins only), max_members}` |
| POST | `/me/company/members` | company admins | `201` Invitation. Body `{phone, role}` |
| PATCH | `/me/company/members/{id}` | company admins | Member. Body `{role}` |
| DELETE | `/me/company/members/{id}` | company admins | `{removed: true}` |
| POST | `/me/company/leave` | members (not the owner) | `{left: true}` |
| DELETE | `/me/company/invitations/{id}` | company admins | `{revoked: true}` |
| POST | `/me/company/invitations/{id}/accept` | the invited phone | Company |
| POST | `/me/company/invitations/{id}/decline` | the invited phone | `{declined: true}` |
| GET | `/me/company/account` | company admins | Account |
| GET | `/me/company/statement?month=YYYY-MM` | company admins | Statement (this month when `month` is left out) |
| GET | `/me/company/statement/pdf?month=YYYY-MM&lang=en\|ar` | company admins | PDF download `statement-<CR>-<YYYY-MM>.pdf` |
| POST | `/me/company/prices` | members of an active company | `{company{id,name}, prices[]}`. Body `{variant_ids[1..100], branch_id?}` |

Throttles: apply `company-apply`, invite `company-invite`, invitation answers 20/min, statement PDF 20/min, prices 120/min.

### Apply

Fields: `name_en` (required, 2–160), `name_ar` (optional), `cr_number` (required, `^[A-Za-z0-9\-/]{3,32}$`; the apps send Latin digits in capitals),
`contact_name` (2–120), `contact_phone` (a Qatar mobile; stored as E.164), `contact_email`, `address_id` (one of the customer's saved addresses),
`monthly_spend` (one of the bands), `document` (optional file, ≤ 5 MB; a JPEG/PNG/WebP picture, re-encoded as JPEG, or a PDF; kept on the private disk and shown to staff only
through a signed, permission-checked link; anything else is `media_invalid`). The web store accepts a photo or a PDF; the app takes a photo (camera or gallery).

```http
POST /api/v1/me/company/application
Content-Type: multipart/form-data

name_en=Gulf Hotels&cr_number=CR-12345&contact_name=Noor Al Thani&contact_phone=+97455123456
&contact_email=noor@example.qa&address_id=9b2c…&monthly_spend=5k_20k&document=@cr.jpg
```

```json
{ "data": { "id": "…", "status": "submitted", "status_label": "Under review", "name_en": "Gulf Hotels", "name_ar": null,
  "cr_number": "CR-12345", "contact_name": "Noor Al Thani", "contact_phone": "+97455123456", "contact_email": "noor@example.qa",
  "address_id": "9b2c…", "address": {…}, "monthly_spend": "5k_20k", "has_document": true, "reason": null, "can_edit": false,
  "submitted_at": "2026-12-29T10:15:00+03:00", "reviewed_at": null } }
```

`reason` is the text staff wrote when they asked for changes or declined (null otherwise). `can_edit` is true in `changes_requested`:
posting again updates the same application and puts it back to `submitted`. After a decline the customer may apply again (a new application).

### Where the customer stands

```json
{ "data": { "enabled": true,
  "application": null,
  "company": { "id": "…", "name": "Gulf Hotels", "name_en": "Gulf Hotels", "name_ar": "فنادق الخليج", "cr_number": "CR-12345",
    "status": "active", "discount_percent": "10.00", "role": "admin", "is_owner": true,
    "can_manage_members": true, "can_view_account": true, "on_account": { "enabled": true, "terms_days": 30 } },
  "invitations": [],
  "spend_bands": ["under_5k", "5k_20k", "20k_50k", "over_50k"] } }
```

`company.name` is in the customer's language. `on_account.enabled` is true only when the owner switch is on, the company is allowed and its
credit limit is above zero. `invitations` (only for someone in no company) are `{id, role, status, company{id,name}, expires_at}`.
A `suspended` company keeps its members but orders go at the normal prices and cannot be placed for the company.

### Members

- A company admin invites by Qatar mobile number and role (`buyer` places orders for the company; `admin` also manages members and sees the
  account and statements). The invited person signs in (or creates a customer account) with that number and accepts.
- The owner is always an admin and is never removed; nobody changes or removes themselves (they leave instead).
- Phones of members and pending invitations are masked (`+97455••••456`).

### Company prices (server only)

For one variant the first that exists gives the company price: a fixed price for the variant → a fixed price for the product → the percentage of
the product's category (or the nearest category above it that has one) → the company-wide `discount_percent`. Then two guards:

- never above the normal price;
- never below the floor: the cost (rounded up to the fils) when the cost is known, otherwise the normal price less **50 %**.

A price that ends up no lower than the normal price is no company price at all. The quote applies company prices only to a company order; the
line's `unit_price.source` is `company` with `regular` = the normal price. **Deals never stack** with company prices: the deal is worked out on
the normal price and used only when it is lower than the company price. `POST /me/company/prices` lets the product page show the company price
with the normal price struck through; it is a display aid, the quote works prices out again.

```json
{ "data": { "company": { "id": "…", "name": "Gulf Hotels" }, "prices": [
  { "variant_id": "…", "product_id": "…", "regular": { "amount": "45.00", "currency": "QAR", "formatted": "QAR 45.00" },
    "company": { "amount": "40.50", "currency": "QAR", "formatted": "QAR 40.50" }, "percent_off": 10 } ] } }
```

### Checkout

Quote and order bodies take two new optional fields: `for_company` (bool, a wish) and `po_number` (≤ 40, one line; trimmed and single-spaced
by the server). Nothing else about prices or credit is read from the client.

- Without `for_company` nothing changes: the quote and its hash are exactly what they always were.
- With `for_company` for a member of an active company, the quote carries
  `company: {id, name, cr_number, po_number, savings}` and company prices. The company and the PO number are part of the quote hash, so the order
  must be placed with the PO number that was quoted.
- With `for_company` for anyone else: quote error `company_checkout_unavailable`; with the feature off: `feature_disabled`.
- The order keeps `company_id`, `company_snapshot` and `po_number`; the order API answers `company: {id, name} | null` and `po_number`.
  Invoices issued from then on show "Billed to" the company with its CR number and the PO number (an issued invoice is never rewritten).

### Pay on account

Offered only for a company order while `b2b.pay_on_account.enabled` is on:

```json
{ "code": "on_account", "available": false, "reason": "credit_limit_reached",
  "credit": { "limit": {…}, "available": {…}, "terms_days": 30 } }
```

`reason`: `null` | `not_enabled_for_company` (the company is not allowed, is suspended or has no credit limit) | `account_overdue` (something is
past its due date) | `credit_limit_reached` (balance + this order > limit). When the customer chose `on_account` and it is refused for the
last two, the quote also carries that error code (with `available`) so the screen says why in plain words. Placing the order checks again
under a lock on the company, so two orders at once can never pass the limit; a refusal is `422 credit_limit_reached` / `account_overdue`
(`payment_method_unavailable` for `not_enabled_for_company`), never a database error.

An order on account is **confirmed unpaid** (`payment_status` stays `pending`, provider `on_account`), is **never cancelled for want of
payment**, is never collected by a driver (its cash to collect is 0), and adds a debit due `terms_days` after it was placed. Payment status is
never moved from paid back to unpaid, and the method of a paid or delivered order is never switched.

### Ledger and statements

- Debits: orders on account (`order`), a later change of their items (`order_change`, the difference either way).
- Credits: payments finance records (`payment`, method + reference; needs `companies.credit`), cancellations (`cancellation`), refunds
  (`refund`), and adjustments (`adjustment`, either direction, with a note; needs `companies.credit`).
- Balance = Σ debits − Σ credits (negative = the company has credit). Payments and credit adjustments settle the oldest items first, by due
  date (FIFO); an order fully covered is marked paid. A debit adjustment is due on its entry date. **Overdue** = what is left on items whose due
  date is before today in Qatar.

Account (`GET /me/company/account`):

```json
{ "data": { "balance": {…}, "credit": {…}, "overdue": {…}, "credit_limit": {…}, "available": {…}, "terms_days": 30,
  "on_account_enabled": true, "oldest_due": "2026-11-15",
  "open_orders": [ { "order_id": "…", "number": "AB-1024", "due_date": "2026-11-15", "left": {…}, "overdue": true } ],
  "how_to_pay": { "fawran": { "alias_mobile": "…", "iban": "…", "account_name": "…", "bank_name": "…" } | null,
    "reference": "CR-12345", "note": "Write CR-12345 (your CR number) as the reference …" } } }
```

`how_to_pay.fawran` is `FawranSettings::payTo()` (the details the owner typed in Settings → Payments → Fawran; null while Fawran is off). The
transfer reference is the company's CR number.

Statement (`GET /me/company/statement?month=2026-11`): Qatar calendar month, by each line's date.

```json
{ "data": { "month": "2026-11", "from": "2026-11-01", "to": "2026-11-30",
  "opening_balance": {…}, "closing_balance": {…}, "total_debits": {…}, "total_credits": {…},
  "lines": [ { "date": "2026-11-02", "type": "order", "label": "Order", "direction": "debit", "amount": {…}, "balance": {…},
    "reference": "AB-1024", "order_id": "…", "method": null, "method_label": null, "due_date": "2026-12-02", "note": null } ] } }
```

The PDF has the same content in English or Arabic (right to left), with the brand name, the company, CR number, the month, and how to pay.

## Errors

| Code | Status | When |
|---|---|---|
| `feature_disabled` | 403 | `b2b.enabled` is off (also a quote error for `for_company`) |
| `company_application_open` | 409 | the customer already has an application under review |
| `company_application_closed` | 409 | staff try to decide an application already decided |
| `already_in_company` | 409 | the customer already belongs to a company (apply, accept) |
| `company_cr_taken` | 409 | another company has this CR number |
| `company_address_invalid` | 422 | `address_id` is not one of the customer's addresses |
| `not_company_member` | 403 | members, account, statement and prices need an active company (`leave` needs any membership) |
| `company_admin_only` | 403 | admin-only endpoint |
| `member_limit_reached` | 409 | members + pending invitations would exceed `b2b.max_members` |
| `invitee_already_in_company` | 409 | the invited phone already belongs to a company |
| `invitation_exists` | 409 | that phone already has a pending invitation |
| `invitation_not_found` | 404 | not open any more, expired, or for another phone |
| `member_not_found` | 404 | the member left or was removed |
| `cannot_change_owner` / `cannot_remove_owner` | 409 | the owner always stays an admin |
| `company_checkout_unavailable` | quote error | `for_company` without an active company |
| `credit_limit_reached` | quote error / 422 | on account above the credit left |
| `account_overdue` | quote error / 422 | on account while something is overdue |
| `payment_reference_used` | 422 | finance records a payment reference already used for this company |
| `company_reason_required` | 422 | staff ask for changes or decline without a reason |
| `media_invalid` | 422 | the CR document is not a picture or a PDF, or is above 5 MB |
| `validation_failed` | 422 | field errors in `errors` |

## Dashboard (Livewire, Sales → Company accounts)

- `companies.view`: the list (applications and companies, filters by status and search), an application (with the CR document through a
  signed link) and a company (members, prices, ledger, statements with PDF in English or Arabic).
- `companies.manage`: approve (creates the company, the applicant becomes owner/admin), ask for changes or decline **with a reason the
  customer sees**; edit terms (discount, category percentages, fixed prices, on-account switch, credit limit, terms, status), and members.
- `companies.credit`: record a payment (method, reference, date) and adjust the account (with a note).
- Admin has all three; the accountant role has `companies.view` and `companies.credit`. Every decision and change is audited (before/after),
  and each decision notifies the customer through the notification rules (`company.application_approved`,
  `company.application_changes_requested`, `company.application_declined`, `company.invited`, `company.member_joined`), with the deep link
  `albahar://company` (the web store's page is `/account/company`).
- The menu entry shows to `companies.view` holders even while the feature is off, with a banner saying so.

## Apps

- `/app-config` → `company_accounts_enabled` (bool). Off or missing: no company entry anywhere.
- Web store: Account → Company account (`/account/company`), the checkout's Personal / Company choice with the PO number, company prices on the
  product page and in the basket summary, `On company account` on orders.
- Customer app: Account → Company account (`/company`, deep link `albahar://company`, signed-in only), the same checkout choice, company price on
- Staff and driver apps: the staff order detail carries `company` and `po_number`; driver jobs add `company: {id, name}|null`.
  the product page and the quote lines, the company and PO number on the order page.

## Words

| Code | English | Arabic |
|---|---|---|
| menu | Company account | حساب الشركة |
| application `submitted` | Under review | قيد المراجعة |
| application `changes_requested` | Needs changes | يحتاج إلى تعديلات |
| application `approved` | Approved | تمت الموافقة |
| application `declined` | Declined | مرفوض |
| role `admin` | Admin | مسؤول |
| role `buyer` | Buyer | مشترٍ |
| spend `under_5k` | Under QAR 5,000 a month | أقل من 5,000 ر.ق شهريًا |
| spend `5k_20k` | QAR 5,000 to 20,000 a month | من 5,000 إلى 20,000 ر.ق شهريًا |
| spend `20k_50k` | QAR 20,000 to 50,000 a month | من 20,000 إلى 50,000 ر.ق شهريًا |
| spend `over_50k` | Over QAR 50,000 a month | أكثر من 50,000 ر.ق شهريًا |
| checkout title | Who is this order for? | لمن هذا الطلب؟ |
| checkout choice | Personal | شخصي |
| PO field | PO number | رقم أمر الشراء |
| method `on_account` | Pay on company account | الدفع على حساب الشركة |
| order payment status with `on_account` | On company account | على حساب الشركة |
| tabs | Colleagues · Account · Statements | الزملاء · الحساب · الكشوف |
| account | Balance due · Credit available · Overdue | الرصيد المستحق · الرصيد المتاح · متأخر السداد |
| ledger `order` / `order_change` / `cancellation` | Order / Order changed / Order cancelled | طلب / تعديل طلب / إلغاء طلب |
| ledger `refund` / `payment` / `adjustment` | Refund / Payment received / Adjustment | استرداد / دفعة مستلمة / تسوية |
| method `bank_transfer` / `fawran` / `cheque` / `cash` | Bank transfer / Fawran / Cheque / Cash | تحويل بنكي / فوران / شيك / نقدًا |
| `credit_limit_reached` | This order is above the credit left on your company account (:available). Choose another way to pay. | قيمة هذا الطلب أعلى من الرصيد المتاح في حساب شركتكم (:available). اختاروا طريقة دفع أخرى. |
| `account_overdue` | Your company account has an overdue amount, so paying on account is paused. Choose another way to pay. | على حساب شركتكم مبلغ متأخر السداد، لذا تم إيقاف الدفع على الحساب مؤقتًا. اختاروا طريقة دفع أخرى. |
| `company_checkout_unavailable` | You can order for a company once you belong to an active company account. | يمكنكم الطلب باسم شركة بعد انضمامكم إلى حساب شركة فعّال. |
