<?php

// Company accounts: words the customer API and the statement show (docs/api/COMPANY_ACCOUNTS.md).
return [
    'application_status' => [
        'submitted' => 'Under review',
        'changes_requested' => 'Needs changes',
        'approved' => 'Approved',
        'declined' => 'Declined',
    ],
    'spend' => [
        'under_5k' => 'Under QAR 5,000 a month',
        '5k_20k' => 'QAR 5,000 to 20,000 a month',
        '20k_50k' => 'QAR 20,000 to 50,000 a month',
        'over_50k' => 'Over QAR 50,000 a month',
    ],
    'role' => ['admin' => 'Admin', 'buyer' => 'Buyer'],
    'ledger' => [
        'order' => 'Order',
        'order_change' => 'Order changed',
        'cancellation' => 'Order cancelled',
        'refund' => 'Refund',
        'payment' => 'Payment received',
        'adjustment' => 'Adjustment',
    ],
    'method' => [
        'bank_transfer' => 'Bank transfer',
        'fawran' => 'Fawran',
        'cheque' => 'Cheque',
        'cash' => 'Cash',
    ],
    'how_to_pay_note' => 'Write :reference (your CR number) as the reference so we can match the payment to your account. Our team records it within one working day.',
];
