# SMS and WhatsApp providers

Roadmap 6.3. Dashboard: **Organization → SMS & WhatsApp**.

## What the owner sees
- **Connection**: SMS and WhatsApp each say Connected (which provider, or "server settings") or **Not connected**. Nothing is ever silent. The WhatsApp line also says whether it **can send sign-in codes** or sends messages only.
- **Choose a provider**: WhatsApp: **Meta WhatsApp Cloud API (official, recommended)**, Twilio, or **Own WhatsApp gateway (unofficial, backup only)**, in that order. SMS: Twilio, Unifonic, Infobip, or "Other provider (JSON gateway)". Each preset shows only the fields it needs, with a plain hint (where to find it in the provider's console), a fake example, and a link; Meta has numbered setup steps. Keys are **sealed** (encrypted with the app key like the other provider keys), write-only, and never sent back to the page ("Saved. Type a new one to replace it").
- **Sign-in codes are sent by**: SMS (the default), WhatsApp, or WhatsApp, then SMS if it fails. The choice saves at once ("Saved") and only offers what is set up (WhatsApp needs a provider that can send codes; the last option needs SMS too). See *Sign-in codes on WhatsApp* below.
- **Send a test message**: type a Qatar number, press Send test. The provider's own answer shows (status, error code, reason). **Check status** asks the provider again; **I got it** records that the message arrived on a phone.
- **Send me a test code on WhatsApp**: sends a made-up code exactly the way customers get theirs (Meta: the template in the page's language; Twilio: the content template; own gateway: the text). It is recorded as a test on the WhatsApp channel; the owner presses **I got it** when it arrives. The code is not kept.
- **Test sign-in codes**: a red box while they are on: *anyone can sign in as any customer with the fixed test code*. The same warning shows on the owner's home page. Once a provider is saved and a test was marked "I got it" (after the last save) on the channel codes go by first (see *Proof rule*), the owner can press **Turn off test sign-in codes**, which asks for a fresh two-factor code and is audit-logged (`security.test_codes_off`). From then the server ignores `OTP_TEST_CODE` even if it is still in the server settings; you can remove it there. In an emergency (real codes do not arrive) the owner can turn them back on the same way (`security.test_codes_on`), as long as `OTP_TEST_CODE` is still set. While they are on, no message is sent: the website and the app tell the customer that code messages are paused and show the default code (`debug_code` in the answer of `POST /auth/otp/request`).

## Today's behaviour is unchanged until the owner acts
No provider saved: sign-in works exactly as before (the server's `SMS_DRIVER`, and the fixed code while `OTP_TEST_CODE` is set). Saving a provider does **not** switch the test codes off by itself; only the owner's button does. The old rule stays: with `SMS_DRIVER=http` the test code is already ignored. While the test codes are on, nothing goes on WhatsApp: the fixed code is answered as before, whatever "Sign-in codes are sent by" says. Codes go by SMS until the owner picks WhatsApp.

## Sign-in codes on WhatsApp
WhatsApp's official APIs (Meta and Twilio) refuse free text to anyone who has not written to the business in the last 24 hours, so a sign-in code must use an **approved Authentication template**. A WhatsApp provider without its template sends messages only and is not offered for codes.

### 1. Meta WhatsApp Cloud API (official, recommended)
The owner's chosen route. Meta charges per code message (Authentication category).
1. **Business number**: Meta Business Suite → WhatsApp Manager → add the number customers will see (not in use on the WhatsApp app). Add a payment method there.
2. **Phone number ID**: developers.facebook.com → your app → WhatsApp → API Setup → *Phone number ID* under the number (a long number, not the phone number).
3. **Permanent access token**: Business Settings → Users → System users → Add (role Admin) → *Assign assets*: the app and the WhatsApp account, full control → *Generate new token*: the app, expiry **Never**, permissions `whatsapp_business_messaging` and `whatsapp_business_management`. Copy it once. Do not use the temporary token on API Setup (it stops after 24 hours).
4. **Code template**: WhatsApp Manager → Message templates → Create → category **Authentication**, button **Copy code**. One name (for example `sign_in_code`) with **Arabic and English under that same name**. Wait until both languages are *Active*.
5. On the page: Phone number ID, the token, the template name; the two language codes only if they are not `ar` / `en` (for example `en_US`). Save, **Send me a test code on WhatsApp**, then **I got it**. Switch the dashboard language and send again to check the other language.

### 2. Twilio
Add **WhatsApp code template (Content SID)**: Twilio → Content Template Builder → type Authentication with a copy-code button → submit to WhatsApp → once approved copy the SID (`HX…`). Without it Twilio sends WhatsApp messages only. One Content SID is one language: Twilio picks it per template, so codes on Twilio WhatsApp go in the template's language.

### 3. Own WhatsApp gateway (unofficial, backup only)
For a gateway you run yourself on a normal WhatsApp number (for example OpenWA). It sends free text, so no template is needed, but WhatsApp can ban that number at any time and codes would stop: keep it as a backup, never as the only route. Fields: send address (OpenWA: `https://<server>/api/sessions/<session>/messages/send-text`), key header (default `X-API-Key`) and key, number format (`97455123456@c.us` by default, digits, or `+974…`), and the JSON field names (`chatId`, `text`, answer id `id`, a dotted path such as `data.id` works).

### How codes go
| Choice | What happens |
|---|---|
| SMS | Exactly as before: the SMS provider (or `SMS_DRIVER`). |
| WhatsApp | WhatsApp only. If it fails the customer sees *We could not send your code* and, when SMS is set up, a **Send by SMS instead** button. If WhatsApp cannot send codes at all (provider or template removed), codes go by SMS so nobody is locked out, and the page says so. |
| WhatsApp, then SMS | WhatsApp first; if it fails, the same code goes by SMS on its own. |

On the code screen (app and web store) the customer sees where the code went (WhatsApp, with WhatsApp's green mark, or SMS). After a WhatsApp code, when SMS is set up, **Didn't get it? Send by SMS** appears once the resend timer ends; it is a normal resend (same 60 s cooldown and hourly limits) with `channel: "sms"`. The same works on password reset.

## Presets (exact requests)
| Provider | Request |
|---|---|
| Meta WhatsApp | POST `https://graph.facebook.com/{v21.0}/{phone_number_id}/messages`, header `Authorization: Bearer {token}`, JSON `{"messaging_product":"whatsapp","to":"97455123456","type":"text","text":{"body":…}}`; answer `messages[0].id`, refusal `error.message` / `error.code` |
| Meta WhatsApp code | same address, JSON `{"messaging_product":"whatsapp","to":…,"type":"template","template":{"name":…,"language":{"code":"ar" or "en"},"components":[{"type":"body","parameters":[{"type":"text","text":CODE}]},{"type":"button","sub_type":"url","index":"0","parameters":[{"type":"text","text":CODE}]}]}}`; the language follows the customer's language (`Accept-Language`) |
| Twilio SMS | POST `api.twilio.com/2010-04-01/Accounts/{SID}/Messages.json`, basic auth SID:token, form `To`, `From` (or `MessagingServiceSid` when the sender starts with `MG`), `Body` |
| Twilio WhatsApp | same, `To=whatsapp:+974…`, `From=whatsapp:+<your number>` |
| Twilio WhatsApp code | same, `ContentSid=HX…`, `ContentVariables={"1":CODE}` instead of `Body` |
| Own WhatsApp gateway | POST your https address, the key header, JSON `{"chatId":"97455123456@c.us","text":…}` (field names and number format as saved) for messages and codes alike; answer id from the saved field, refusal on a non-2xx or `success: false` |
| Unifonic | POST `api.unifonic.com/rest/SMS/messages`, form `AppSid`, `SenderID`, `Body`, `Recipient` (digits), `responseType=JSON`; status GET `…/GetMessageIDStatus` |
| Infobip | POST `https://{base}/sms/2/text/advanced`, header `Authorization: App {key}`, JSON `messages[0].{from,destinations[0].to,text}`; status GET `/sms/2/logs?messageId=` (the base must end in `.infobip.com`) |
| JSON gateway | POST your https address, one header with the key, JSON with three field names (defaults `to`, `message`, `sender`) |

## Sending
Timeout 10 s (5 s to connect). **One retry** only for a connection failure or a 5xx answer, never for a refusal. A failed sign-in code delivery is recorded per route (channel, provider, masked number, the provider's error code and a cleaned reason, purpose `otp`) **without the code or the message**. When only SMS was tried the customer sees the usual "We could not send the SMS" (`502 sms_failed`); when WhatsApp was tried and nothing got through, `502 otp_send_failed` ("We could not send your code right now"), with `context.can_use_sms: true` when SMS is set up, and the unsent code is dropped so the cooldown does not hold the customer back. The same SMS provider sends notification SMS; WhatsApp notifications and customer messages use the chosen WhatsApp provider (as text), else the Meta keys from the server as before.

## Design note
- **Settings keys**: `messaging.sms_provider`, `messaging.whatsapp_provider`, `messaging.<provider>_<field>` (secrets sealed), `messaging.configured_at` (when the page was last saved), `otp.channel` (`sms` | `whatsapp` | `whatsapp_sms`, audit-logged as `settings.updated`), `otp.test_codes_disabled`. Never environment variables.
- **Proof rule**: a test only counts if it is a *test* message, to the same provider, **marked received by an admin**, and created after the last save, on the channel sign-in codes go by first: WhatsApp when "Sign-in codes are sent by" names WhatsApp and WhatsApp can send codes, else SMS. Provider delivery status alone is not enough because some providers (and the gateways) give no delivery report; "I got it" on a real phone is the proof. Any received WhatsApp test counts; the code test is the one that also proves the template.
- **Log hygiene**: the message text and the code are never stored or logged; provider error text has digit runs of 4+ replaced by `••••` (so a code or number echoed back is not kept) and is cut to 200 characters. Only failures and tests are stored for sign-in codes (no row per successful code, to keep the table small).
- **Safety**: gateway addresses (JSON gateway, own WhatsApp gateway) must be public https addresses (no localhost, private or link-local IPs); checked on save and on every send.
- **Not done**: delivery-report webhooks (status is read by asking the provider); Infobip WhatsApp; WhatsApp *message* templates (notifications on Meta and Twilio still send free text, which only arrives inside the 24-hour window); a SMS provider does not yet get a nightly health ping.
