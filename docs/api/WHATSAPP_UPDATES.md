# WhatsApp order updates

Customers who say yes get the key moments of an order on WhatsApp. The messages use templates that WhatsApp approved. The feature is **off until the owner turns it on**. While it is off, customers see nothing and nothing is sent.

Surfaces:

- **Server:** the notification pipeline gets a WhatsApp "order update" channel.
- **Dashboard:** Content > WhatsApp updates.
- **Web store:** a switch on the account page and a one-tap offer at checkout.
- **Customer app:** a switch in Notification preferences and a one-tap offer at checkout.

## Settings and defaults

All settings are stored with the platform settings (`Settings::set`). Until one is saved, `config('platform.notifications.whatsapp_updates.*')` gives its default. The provider keys stay in the sealed **Messaging providers** settings. Nothing about the provider is in code or in env files.

| Key | Default | Meaning |
|---|---|---|
| `notifications.whatsapp_updates.enabled` | `false` | The master switch. While off, customers see nothing (no switch, no checkout offer, `available: false`) and nothing is queued. |
| `notifications.whatsapp_updates.sms_fallback` | `false` | When a WhatsApp update cannot be delivered, send the same update by SMS. It is skipped when that update already went by SMS. |
| `notifications.whatsapp_updates.quiet_start` | `22:00` | Quiet hours, Qatar time. Updates that are not urgent wait until `quiet_end`. Both empty = no quiet hours. |
| `notifications.whatsapp_updates.quiet_end` | `08:00` | |
| `notifications.whatsapp_updates.templates` | `{}` | Per event: `{on, name, name_ar, language_en, language_ar, variables[]}`. Details below. |

**When customers see it:** `available` is true when the switch is on **and** a WhatsApp provider is connected. The app-config flag `whatsapp_updates_enabled` (`GET /api/v1/app-config`) is the same value. The web store and the app show nothing unless it is `true`.

## Events

Each event is mapped to one approved template. "Urgent" events go at once, even during the quiet hours.

| Event | Urgent | Variables, in the suggested order |
|---|---|---|
| `order.confirmed` | no | name, order_number, total, order_link |
| `order.out_for_delivery` | **yes** | name, order_number, tracking_link (the live tracking page) |
| `order.ready_for_pickup` | no | name, order_number, order_link |
| `order.completed` (delivered) | no | name, order_number, order_link |
| `delivery.slots_offered` (delivery failed, choose a new time) | **yes** | name, order_number, until, order_link |
| `payment.link` | no | name, order_number, total, pay_link |
| `payment.fawran_reminder` (new) | no | name, order_number, total, minutes_left, order_link |
| `refund.processed` | no | name, order_number, amount, order_link |

**`payment.fawran_reminder` is a new notification.**

- It goes once to a customer who chose Fawran and has not reported a transfer yet.
- It is sent a few minutes before the order is released: a third of the report window, between 3 and 10 minutes before, and never in the first 2 minutes after the order is placed.
- The command `payments:fawran-reminders` runs every minute, on one server. `orders.fawran_reminded_at` is the lock.
- It is sent by push and in the inbox like any notification, and on WhatsApp for a customer who said yes.

**Template mapping per event** (`templates.<event>`):

- `name`: the approved template name (Meta: `^[A-Za-z0-9_]+$`) or its Content SID (Twilio: `HX…`).
- `name_ar`: only when the Arabic version is a separate template. Otherwise `name` is sent with `language_ar`.
- `language_en` / `language_ar`: `en`, `ar`, `en_US`… The defaults are `en` / `ar`.
- `variables`: some of the event's own variables, each at most once, at most 8. The order you give fills `{{1}}`, `{{2}}`…
- `on`: this event on WhatsApp. The default is on.

A gateway provider that sends free text needs no template: it sends the ready text from the notification templates.

**Status of an event** (shown on the dashboard page):

| Status | EN | AR |
|---|---|---|
| `ready` | Ready | جاهز |
| `template_missing` | Template missing | القالب غير محدد |
| `provider_missing` | Provider not connected | المزوّد غير مربوط |
| `switched_off` | Off | متوقف |
| `rules_off` | Off in Notification controls | متوقف في إعدادات الإشعارات |

## How a message is sent

1. Something happens to an order and `NotificationService::notify()` runs as before. Notification controls decide first: an event switched off there, or its WhatsApp channel switched off there, is never sent (`rules_off`).
2. When the feature is on, the event's WhatsApp goes through `WhatsAppUpdates::queue()` instead of free text. It is queued only when all of these hold:
   - the customer said yes;
   - the account has a phone number;
   - the event is `ready`;
   - the order is the customer's own.
3. **One message per event per order.** A unique row in `whatsapp_update_sends (order_id, event)` is the lock. A repeated event, a second worker or a replay sends nothing.
4. The message is queued (`SendNotificationJob`, with retries and backoff). A non-urgent update that comes during the quiet hours is delayed to their end.
5. When the job runs, the update is checked again. An update that is no longer true is dropped, for example a payment reminder for an order that is now paid, or consent that was taken back.
6. **Delivery:**
   - A refusal from the provider is final. The SMS fallback goes out if the admin chose it.
   - No answer, or a provider error, is retried by the queue. On the last try it counts as failed.

**Logs:**

- `notification_logs` (channel `whatsapp`) keeps the status (`queued`, `sent`, `delivered`, `failed`, `skipped` with a reason), the masked number, the provider and the provider's message id.
- **The message text is never logged.**
- `whatsapp_update_sends` keeps the per-order row: status (`queued`, `sent`, `skipped`, `failed`, `sms_fallback`), reason, `send_after` and the log id.
- A refusal is also recorded under Settings > Messaging providers with the provider's code and a masked number, never the text.

**Not included:**

- No STOP replies. There is no inbound WhatsApp webhook; the only webhook is the n8n delivery status one, so nothing was built for inbound messages. Customers turn updates off with the switch.
- No delivered or read receipts. The status is "accepted by the provider" plus the message id.

## Customer API

Needs a signed-in customer (`auth:sanctum`). Answers carry `Cache-Control: private, no-store`.

### `GET /api/v1/me/whatsapp-updates`

```json
{
  "data": {
    "available": true,
    "opted_in": true,
    "opted_in_at": "2026-12-29T10:00:00+03:00",
    "source": "store_checkout",
    "phone": "+974 •••• 3456",
    "needs_phone": false
  }
}
```

- `available`: the feature is on and WhatsApp is connected. Show the switch only when `available || opted_in`, so a customer who said yes can always say no.
- `phone`: the masked number the updates go to.
- `needs_phone`: the account has no mobile number, so yes is refused.

### `PUT /api/v1/me/whatsapp-updates` (throttle 20/min)

```json
{ "opted_in": true, "source": "app_checkout" }
```

- `source` is one of `store_account`, `store_checkout`, `app_account`, `app_checkout`.
- The answer has the same shape as GET.
- Saying the same thing twice changes nothing: the first time stays.
- Every change is audited (`whatsapp_updates.opted_in` / `opted_out`) and stored with its time and source in `whatsapp_update_consents`.
- No is always accepted, also while the feature is off.
- The older notification matrix (`me/notification-preferences`, WhatsApp × transactional) follows this answer. A "no" in either place wins.

| Error | When | EN | AR |
|---|---|---|---|
| `422 whatsapp_updates_unavailable` | yes while the feature is off or WhatsApp is not connected | Order updates on WhatsApp are not available right now. You will still get them in the app and by notification. | تحديثات الطلب عبر واتساب غير متاحة حالياً. ستصلكم التحديثات في التطبيق وعبر الإشعارات. |
| `422 whatsapp_updates_no_phone` | yes without a mobile number on the account | Add your mobile number to your account first, so we know where to send your order updates. | أضيفوا رقم جوالكم إلى الحساب أولاً لنعرف إلى أين نرسل تحديثات طلباتكم. |
| `422 validation_failed` | `opted_in` missing, or `source` not in the list | field errors | |
| `401` | not signed in | | |

### App config

`GET /api/v1/app-config` → `whatsapp_updates_enabled: true|false` (the same as `available`). The web store caches it with the rest of the config.

## Dashboard: Content > WhatsApp updates

- Route `admin.whatsapp-updates` (`/admin/whatsapp-updates`).
- Viewing needs `notifications.view`. Changing anything needs `notifications.edit`. Viewers see a "you can look but not change" note.
- Linked from Notification controls.

What the page has:

- The master switch and the connected provider. If WhatsApp is not connected there is a link to Messaging providers, and a banner says customers only see the option once it is connected.
- "N of 8 updates are ready".
- One row per event: the template, EN/AR language codes, the variable count, the status, "Sent (30 days)", an Urgent badge, and an on/off switch for WhatsApp.
- **Edit template:**
  - the template name (with a provider-specific hint);
  - an optional Arabic template;
  - the language codes;
  - the variables, picked from the event's list and put in order with up and down buttons.
- **SMS fallback** switch.
- **Quiet hours:** from and to, Qatar time. Both empty means none.
- **Send a test to my number:**
  - pick an update and a language;
  - sends with sample details, exactly as a customer would get it;
  - works while the feature is still off;
  - 5 tests per 10 minutes per admin, otherwise `429 too_many_requests` with `context.seconds`;
  - an event that is not ready is refused with its status (`whatsapp_updates_template_missing`, `whatsapp_updates_provider_missing`…).
- Every change is audited: `whatsapp_updates.switched_on|off`, `template_saved`, `sms_fallback_changed`, `quiet_hours_changed`.

Validation messages (EN):

- "Use the template name exactly as approved: letters, numbers and underscores only."
- "Use a language code such as en, ar or en_US."
- "Choose each variable once, from the list."
- "Enter both times as HH:MM, different from each other, or leave both empty."

## Words (EN / AR)

| Where | EN | AR |
|---|---|---|
| Dashboard menu | WhatsApp order updates | تحديثات الطلب عبر واتساب |
| Dashboard title | WhatsApp order updates | تحديثات الطلب عبر واتساب |
| Store / app card | Order updates on WhatsApp | تحديثات الطلب على واتساب |
| Store / app switch | Send me order updates on WhatsApp | أرسلوا لي تحديثات الطلب على واتساب |
| Store / app note | Sent to {phone}. You can turn this off any time. | تُرسل إلى {phone}. يمكنك إيقافها في أي وقت. |
| Checkout offer | Get order updates on WhatsApp? · Yes, on WhatsApp | هل تريد تحديثات الطلب على واتساب؟ · نعم، على واتساب |

## Tests

- `backend/tests/Feature/Notifications/WhatsAppUpdatesTest.php`:
  - opt in and out;
  - template mapping and readiness;
  - the pipeline with the switch on and off;
  - one message per event per order;
  - quiet hours;
  - the SMS fallback;
  - the Fawran reminder;
  - the dashboard page.
- `storefront/tests/whatsapp-updates.test.mjs`
- `mobile/test/features/blue_plate_and_whatsapp_test.dart`
