<?php

// Customer-facing referral text (API, share sheet, notifications).
return [
    'referrer_balance' => 'Get :amount on your balance when your friend places their first order.',
    'referrer_coupon' => 'Get a :name coupon when your friend places their first order.',
    'friend_balance' => 'Get :amount on your balance after your first order.',
    'friend_coupon' => 'Get a :name coupon after your first order.',
    'min_order' => 'The first order must be at least :amount.',
    'value_balance' => ':amount was added to your balance.',
    'value_coupon' => 'coupon :code, valid until :date.',
    'referrer_wallet' => 'Get :amount in your Al Bahar wallet when your friend\'s first order is delivered.',
    'friend_wallet' => 'Get :amount in your Al Bahar wallet after your first order.',
    'value_wallet' => ':amount was added to your Al Bahar wallet.',
    'errors' => [
        'not_in_review' => 'This referral is no longer waiting for review.',
        'order_not_valid' => 'The friend\'s first order was cancelled or refunded, so this referral cannot be rewarded.',
    ],
    // Dashboard > Marketing > Referrals: timing, protection and the review queue (docs/api/REFERRALS.md).
    'admin' => [
        'tab_review' => 'Review queue',
        'st_qualified' => 'Ordered, in return window',
        'st_qualified_hint' => 'Rewarded once the return window passes',
        'st_review' => 'Waiting for review',
        'rules' => 'Timing and protection',
        'rules_hint' => 'Rewards are paid only after the friend\'s first order is delivered and the return window has passed, and never for a cancelled or refunded order.',
        'wallet_on' => 'The Al Bahar wallet is on: balance rewards go to the customer\'s wallet instead of loyalty points.',
        'f_return_window_days' => 'Return window (days)',
        'h_return_window_days' => 'Days after delivery before the reward is paid. 0 = at delivery.',
        'f_monthly_cap' => 'Rewards per inviter each month',
        'h_monthly_cap' => 'Above this, a referral waits in the review queue. 0 = no monthly limit.',
        'f_new_phone_only' => 'New phone numbers only',
        'h_new_phone_only' => 'A friend whose phone was already on another account\'s order or address is not counted.',
        'f_review_flagged' => 'Send suspicious referrals for review',
        'h_review_flagged' => 'Same phone, device or address as the inviter: the reward waits for your decision instead of being paid.',
        'f_friend_coupon_at_signup' => 'Give the friend\'s welcome coupon at sign-up',
        'h_friend_coupon_at_signup' => 'The friend can use the coupon on the first order. Off: the coupon comes after the first order.',
        'review_hint' => 'These referrals look suspicious (same phone, device or address, or over the monthly limit). Approve to pay the rewards, or reject.',
        'review_empty' => 'Nothing to review',
        'review_empty_hint' => 'Suspicious referrals wait here for your decision.',
        'approve' => 'Approve and reward',
        'approved_ok' => 'Referral approved and rewarded.',
        'eligible_at' => 'Reward on :date',
        'status' => [
            'pending' => 'Signed up',
            'qualified' => 'Ordered, in return window',
            'review' => 'Needs review',
        ],
        'flag' => [
            'phone_not_new' => 'Returning phone',
            'monthly_cap' => 'Over monthly limit',
        ],
        'reason' => [
            'phone_not_new' => 'The friend\'s phone already ordered on another account',
            'order_cancelled' => 'The first order was cancelled',
            'order_refunded' => 'The first order was refunded',
        ],
    ],
];
