# SADAD rules audit (26 Dec 2026)

Checked against the owner's SADAD rules document, ordered by its priorities. "Before" is the code as it was on 1.0.230,
"Now" is this change. **Measured** means a test in `tests/Feature/Commerce/SadadRulesTest.php` or `PaymentsTest.php`
exercises it with simulated SADAD messages. **Assumed** means it follows the rules document but has not been checked against
SADAD's real sandbox (developer.sadad.qa could not be reached from the build environment).

## 1. No customer charged without an order, or an immediate staff alert

| Rule | Before | Now | Evidence |
|---|---|---|---|
| SADAD's server webhook is the source of truth | **Dangerous**: `CALLBACK_URL` pointed the customer's browser at the webhook; SADAD's own webhook format (`websiteRefNo`, `transactionStatus` 3/2/1, sha256 signature) was not understood | Webhook format and signature supported; `CALLBACK_URL` is now the browser return page | Measured |
| Always answer 200 `{"status":"success"}` | **Dangerous**: 400 on a bad signature; a 500 on an amount like "1,093.00" after the event was stored, so SADAD's retries were then ignored as duplicates | Always 200 success; amounts parsed safely; a stored copy that failed is processed again (max 5) | Measured |
| Decline then success with another card (same reference) | **Dangerous**: payment stayed failed, order expired, customer charged | Attempt reopened and paid; the late decline changes nothing | Measured |
| Success on an attempt a retry replaced | **Dangerous**: ignored | Paid; the newer open attempt cancelled | Measured |
| Unknown or dummy (`1234567890`) reference | **Dangerous**: silently ignored | Matched by amount only when one customer could be meant; otherwise critical `charged_no_order` | Measured |
| Success after the order expired | Flagged on the payment only | Flagged + critical `charged_no_order`; order never resurrected | Measured |
| Browser says paid, webhook silent | **Dangerous**: order cancelled at the end of the window | Order kept (24 h max), status check started, critical `browser_paid_unconfirmed` after 10 min | Measured |
| Staff alerts | None (manual issue log only) | Finance → Payment alerts (dedupe, severity, resolve with a note) + Operations → Needs attention | Measured |
| Our own error while processing | 500 to SADAD | 200 to SADAD, critical `processing_error`, retried by the reconciliation | Measured |
| Rescue job under a lock, cron really running | Present | Kept (withoutOverlapping + onOneServer, heartbeat on the dashboard) | Existing tests |

## 2. One payment never makes more than one order

| Rule | Before | Now | Evidence |
|---|---|---|---|
| Order built before payment from a fixed snapshot | Present | Kept | Existing tests |
| Same webhook several times | Present (event unique) | Kept; verified browser return + webhook also counted once | Measured |
| Second charge on a paid order | Recorded quietly | Critical `duplicate_charge` | Measured |
| Transaction number used by another payment | Unique index only | Critical `transaction_already_used`, nothing changed | Code path, assumed |
| Transaction numbers under 8 characters never used to match | — | Enforced | Code |
| COD / checkout idempotency key | Present | Kept | Existing tests |

## 3. No "paid" without SADAD's own proof

| Rule | Before | Now | Evidence |
|---|---|---|---|
| Signature with `hash_equals` | Present for the web form | Also for the webhook (sha256) | Measured |
| Key chosen from settings, not the request | **Dangerous**: the dashboard's SADAD settings were ignored (server env only) | Dashboard first (sandbox and live keys separate), env fallback | Measured |
| Unsigned browser return never decides | Present | Kept, and now remembered + chased | Measured |
| Status API double check | No connect timeout, no pause, "Bearer" not configurable | 5 s / 15 s, raw token, 30-minute pause + warning; API "declined" vs signed "paid" → critical, nothing applied | Measured |
| Invalid signature: do nothing, log redacted, reply 200 | 400 | 200, redacted, deduplicated info alert | Measured |

## 4. No wrong amount without detection

| Rule | Before | Now | Evidence |
|---|---|---|---|
| Numeric compare, 0.005 margin, dirham reading | String compare; crash on "1,093.00" | Numeric, commas, `QAR`, dirhams (`19800` = 198.00) | Measured |
| Three outcomes: match / mismatch / unverifiable | Missing amount counted as a match | Unverifiable → paid + warning (field names only) | Measured |
| Compare with the order's amount due too | Payment amount only | Both | Code path |
| Fees from `servicecharge` | — | **Missing**: fees still come from the dashboard percentage | — |

## 5. Customer experience

| Rule | Before | Now | Evidence |
|---|---|---|---|
| Return page waits ~12 s for the verdict | 0.8 s then redirect | Bilingual page polls a signed status link 6 × 2 s | Measured (page renders the link) |
| A different message per case | One generic sentence | `bank_declined` (with SADAD's reason), `cancelled_by_customer`, `expired`, `confirming` — app, web store, API | Measured (API) |
| After a failure: another card | Present | Kept | Existing tests |
| After a failure: switch to COD | — | **Missing** (needs the `paid_after_cod` guard first) | — |
| After a failure: payment link | — | **Missing** | — |
| SADAD offered only when it can work | On/off switch only | Switch AND keys of the chosen environment AND checkout address | Measured |

## Not applicable
SDK codes (`sdk_returned_nothing`, `sdk_cancelled_by_customer`, `access_token_failed`): the apps use SADAD's hosted page,
not the SDK. `paid_after_cod`: switching to COD after a failure is not offered yet. `coupon_used_up_paid`: the order and its
coupon are fixed before payment.

## Still to do before going live with real money
1. One sandbox payment per case (success, decline, decline then another card, cancel, wrong key) to confirm the field
   names and the signature (see SADAD.md "To confirm").
2. Register `https://<domain>/webhooks/sadad` in SADAD's merchant panel.
3. Owner approval for the live deploy (the rules require it).
