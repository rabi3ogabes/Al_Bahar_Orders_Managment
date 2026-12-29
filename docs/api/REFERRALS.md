# Refer a friend

## What existed before

The referral programme already existed:
- A personal code on every account.
- `POST /auth/register` accepts `referral_code`.
- A friend's first completed order granted both sides a reward: loyalty points worth an amount, or a personal coupon of a promotion.
- Limits for the minimum order, the validity days and the maximum rewards per referrer.
- A share message and link.
- `GET /referrals/status` and `GET /me/referral`.
- A dashboard page under Marketing with the rewards and the share message.

This change makes the rewards safer and smarter. The programme stays **off by default** (`referrals.enabled = false`).

## States

```
pending ──(friend's first order delivered, checks pass)──▶ qualified ──(return window passed, still delivered and paid)──▶ rewarded
   │                                                          │  └─(flagged, or the monthly cap reached)──▶ review ──approve──▶ rewarded
   │                                                          │                                              └─reject──▶ rejected
   └─(not first order / below minimum / expired)──▶ closed    └─(cancelled or refunded in the window)──▶ closed
signup with a phone that already ordered ──▶ rejected (phone_not_new)
```

- **pending:** the friend signed up with the code.
- **qualified:** the friend's FIRST order is delivered (completed or partly cancelled), still paid for, at or above the minimum and
  within the validity days. `eligible_at` = now + `return_window_days`. With a window of 0 the reward is settled at once.
- **released:** the hourly task `referrals:release` settles every qualified referral whose window has passed. If the order was
  cancelled or refunded in the meantime, the referral is closed (`order_cancelled` / `order_refunded`) and nothing is paid.
- **review:** a flagged referral, or a referrer past the monthly cap. Staff approve it (the rewards are paid after the order is checked
  again) or reject it with a reason. Both decisions are audited (`marketing.referral_approved` / `marketing.referral_rejected`) and the
  reviewer and time are stored (`reviewed_by`, `reviewed_at`, `review_note`).
- **rewarded / rejected / closed:** final.

## Rewards

- **Referrer**
  - A money (balance) reward goes to the **Al Bahar wallet** when the wallet is on (source `referral_reward`, idempotent per referral
    and side).
  - Otherwise it becomes loyalty points worth the amount, as before.
  - A coupon reward stays a coupon.
- **Friend**
  - The welcome discount.
  - With a coupon reward and `friend_coupon_at_signup` on, the coupon is issued **at sign-up**, so it can be used on the first order.
    It is not given for a flagged sign-up.
  - A money reward follows the same rule as the referrer's: the wallet when it is on, else loyalty points.

## Anti-abuse

| Check | When | Result |
|---|---|---|
| New phone only (`new_phone_only`) | Sign-up | The friend's phone was already on another account's order or address. The referral is `rejected` with `phone_not_new`. |
| Shared device | Sign-up | The friend signed up on a device the referrer uses. Flag `shared_device`, and no welcome coupon. |
| Same phone | Qualifying order | The friend's account phone or an address phone matches one of the referrer's. Flag `same_phone`. |
| Same address | Qualifying order | One of the friend's addresses is the same place as one of the referrer's: the same Qatar address (zone, street, building, unit) or the same map pin. Flag `same_address`. |
| Monthly cap (`monthly_cap`, default 10) | Release | The referrer already has that many rewards this calendar month (Qatar time). Flag `monthly_cap`, and the referral always goes to review. |
| Review flagged (`review_flagged`) | Release | Any flag sends the referral to the review queue. Off means flagged referrals are paid (except the monthly cap). |

## Customer API

`GET /me/referral` returns the earlier fields. New fields are marked *.

```json
{ "data": { "enabled": true, "code": "AB12CD", "share_url": "…", "share_message": "…",
  "referrer_reward": {"type":"balance","text":"…","amount":{…}}, "friend_reward": {…} | null,
  "min_order": {…} | null, "validity_days": 30, "max_rewards": null,
  "referred_count": 4, "pending_count": 1, "ordered_count*": 2, "rewarded_count": 1,
  "earned_total": {…}, "pending_total": {…} | null,
  "return_window_days*": 7, "reward_to*": "wallet | points | coupon", "welcome_coupon*": "WELCOME-AB12" | null,
  "friends": [ { "name": "Sara", "status": "pending | ordered* | rewarded | closed", "joined_at*": "…", "rewarded_at*": "…",
                 "reward_expected_at*": "…" | null, "reward*": {"type":"balance","amount":{…},"to":"wallet"} | {"type":"coupon","code":"…"} | null } ] } }
```

- `ordered` means the friend's first order is delivered and the reward is on its way: the referral is qualified or in review.
- `GET /app-config` includes `referrals_enabled`. The app also keeps `GET /referrals/status`.

## Clients

- **Web store: `/account/invite`**
  - The code with a copy button, the system share sheet, WhatsApp and text message.
  - Progress: joined, ordered, rewarded, and what was earned.
  - How it works, with the return window.
  - Where the reward goes.
  - The welcome coupon.
  - The friends list with statuses and the expected reward date.
  - The referral card on the account overview links to it.
- **Customer app: the Invite friends screen**
  - The same content.
  - WhatsApp and text message buttons beside the share sheet.
  - The "Ordered" status and the expected date.

## Dashboard (Marketing → Referrals, `marketing.*`)

- **Rules:** return window, monthly cap, new phones only, review flagged, welcome coupon at sign-up. The form is validated and saving
  it is audited (`marketing.referrals_rules_updated`).
- **Review queue:** flagged referrals with their flags. Approve or reject, both audited.
- **List:** all referrals, filtered by status.
- **Totals:** rewarded, rejected, the value given, qualified (waiting for the window), and in review.
- The rewards form shows whether money rewards go to the wallet or to points.

## Settings

| Key | Default | Meaning |
|---|---|---|
| `referrals.enabled` | `false` | Master switch. |
| `referrals.return_window_days` | `7` | Days after delivery before a reward is paid. `0` means at once. |
| `referrals.monthly_cap` | `10` | The most rewards a referrer gets a calendar month. More go to review. `0` means no cap. |
| `referrals.new_phone_only` | `true` | The friend's phone must be new to the shop. |
| `referrals.review_flagged` | `true` | Flagged referrals wait for staff review. |
| `referrals.friend_coupon_at_signup` | `true` | Give the friend's coupon at sign-up, for use on the first order. |
| `referrals.referrer_*`, `friend_*`, `min_order_amount`, `max_rewards_per_referrer`, `validity_days`, `share_*` | unchanged | As before. |

## Schedules

- `referrals:release`: hourly, never overlapping, on one server.
