<?php

// Back-in-stock and price alerts, second step (docs/api/STOCK_ALERTS.md): one message a day, wishlist price watching, deals starting, stopping alerts.
return [
    'setting' => [
        'daily_digest' => 'Alerts: one message a day at most',
        'wishlist_watch' => 'Alerts: watch the prices of wishlist products',
        'deal_start' => 'Alerts: a deal starting is news on its own',
    ],
    'setting_hint' => [
        'daily_digest' => 'Recommended. A customer gets at most one stock or price message a day. When several items come back or get cheaper on the same day, they arrive together in one message that opens the customer\'s alerts. Anything left waits for the next day and is only sent if it is still true then.',
        'wishlist_watch' => 'Saving a product to the wishlist quietly watches its price, so the customer hears when it gets cheaper. Only customers who agreed to marketing messages are told. Taking the product off the wishlist stops it.',
        'deal_start' => 'When a deal starts on a product a customer watches, they hear about it even if the cut is smaller than the minimum drop above.',
    ],
    'notifications' => [
        'digest' => [
            'title' => 'Good news on {{count}} items you are watching',
            'body' => '{{products}}: back in stock or at a better price. Tap to see them.',
        ],
        'more' => ':names and :count more',
    ],
];
