# OTP gateway (WhatsApp)

[OpenWA-OTP](https://github.com/UmangSattawan/OpenWA-OTP) (MIT) at a pinned commit, run as its own Docker app (`albahar-otp`)
beside the shop at `https://albahar-otp.atharqatar.net`.

Upstream makes up its own codes and never returns them. Al Bahar creates, hashes and checks its own (`OtpService`), so
`send-message.patch` + `send-message.js` add one endpoint that only delivers a ready text:

    POST /api/v1/apps/al-bahar/send-message      x-api-key: wa_live_...
    {"phone": "97455123456", "message": "..."}   ->  {"ok": true, "success": true, "id": "..."}

The same text to the same number within 60 s is sent once, because Al Bahar retries when an answer is slow.

## Connect it to Al Bahar

1. Open the gateway, sign in (`ADMIN_PASSWORD` is on the Docker app's Environment page), **Auth**: link a **dedicated** WhatsApp
   number, typed with its country code (`974...`; ten digits without one are taken as Indian).
2. Al Bahar admin, Messaging providers, WhatsApp: **Own WhatsApp gateway**, with:

   | Field | Value |
   |---|---|
   | Send address | `https://albahar-otp.atharqatar.net/api/v1/apps/al-bahar/send-message` |
   | Key header | `x-api-key` |
   | Key | the `wa_live_...` key of the gateway's **Al Bahar** app |
   | Recipient format | digits |
   | Recipient / message / id field | `phone` / `message` / `id` |

3. Choose WhatsApp for sign-in codes, send a test code, mark it received, then switch the fixed test code off.

## Limits

This is the unofficial WhatsApp Web protocol: WhatsApp can ban the number. Each linked number sends at most 30 messages an hour and
150 a day until the caps are raised in the gateway's dashboard; WhatsApp order updates use the same allowance. The official route is
the **Meta** provider in the same Al Bahar page, which needs no gateway.

## Update

Read the upstream changes, set `OPENWA_COMMIT` in `Dockerfile`, copy this folder to
`/var/www/_sites/albahar-otp/compose/gateway` and press **Start** on the Docker app (it rebuilds).
