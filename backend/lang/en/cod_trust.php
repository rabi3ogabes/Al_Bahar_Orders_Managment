<?php

// COD trust rules (docs/api/COD_TRUST.md): the customer's checkout message, the customer page and Settings > COD trust.
return [
    'restricted' => 'Cash on delivery isn\'t available for your account at the moment. You can pay by card, by Fawran bank transfer, or choose store pickup. Thank you for understanding.',
    'first_order_limit' => 'For a first order, cash on delivery is available up to :amount. You can pay by card, by Fawran bank transfer, or choose store pickup.',

    'settings' => [
        'tab' => 'COD trust',
        'tab_hint' => 'Pause cash on delivery for customers who keep refusing deliveries. Refusals are always recorded; nothing changes at checkout until you turn this on.',
        'enabled' => 'COD trust rules',
        'refusals' => 'Refused COD orders before pausing',
        'window_days' => 'Counted over the last',
        'count_unreachable' => 'Also count unreachable customers',
        'count_no_shows' => 'Also count pickups never collected',
        'first_order_max' => 'Cash on delivery limit for a first order',
    ],
    'settings_hint' => [
        'enabled' => 'When on, a customer who reaches the limit below sees cash on delivery as unavailable, with a polite message suggesting card, Fawran or pickup.',
        'refusals' => 'Cash on delivery is paused after this many refused cash-on-delivery orders. A refused attempt that was delivered later does not count.',
        'window_days' => 'Only refusals in this many days count; older ones are forgiven.',
        'count_unreachable' => 'Counts a delivery failed because the customer did not answer or was not there, as a refusal.',
        'count_no_shows' => 'Counts a pickup order cancelled with "Customer never collected", as a refusal.',
        'first_order_max' => 'A customer with no completed order cannot choose cash on delivery above this amount. 0 = no limit.',
    ],

    'admin' => [
        'tab' => 'Trust',
        'title' => 'Cash on delivery trust',
        'orders' => 'Orders',
        'completed' => 'Completed',
        'refused' => 'Refused deliveries',
        'unreachable' => 'Unreachable',
        'no_shows' => 'Pickup no-shows',
        'status' => 'Cash on delivery',
        'status_ok' => 'Available',
        'status_paused' => 'Paused (:n of :max refusals in :days days)',
        'status_blocked' => 'Blocked by an admin',
        'status_allowed' => 'Always allowed by an admin',
        'status_off' => 'Rules are off: cash on delivery is never paused automatically',
        'counted' => ':n of :max counted refusals in the last :days days',
        'badge_paused' => 'COD paused',
        'override' => 'Admin decision',
        'mode_auto' => 'Automatic (the rules decide)',
        'mode_allow' => 'Always allow cash on delivery',
        'mode_block' => 'Never allow cash on delivery',
        'reason' => 'Reason (kept in the audit log)',
        'save' => 'Save decision',
        'saved' => 'Decision saved.',
        'set_by' => 'Set by :name on :date',
        'recent' => 'Recent events',
        'none' => 'No refused deliveries or no-shows. A trusted customer.',
        'kind' => [
            'refused' => 'Refused the delivery',
            'unreachable' => 'Could not be reached',
            'no_show' => 'Never collected the pickup',
        ],
    ],
];
