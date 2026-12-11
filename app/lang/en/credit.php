<?php

return [
    'order_note' => 'Token #:token',
    'types' => ['charge' => 'Credit', 'payment' => 'Payment', 'adjustment' => 'Adjustment'],
    'methods' => ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad'],
    'months' => [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
        7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ],
    'over_limit' => 'Credit limit exceeded (owes :balance, limit :limit).',
    'statement' => [
        'title' => 'Monthly statement',
        'phone' => 'Mobile',
        'date' => 'Date',
        'details' => 'Details',
        'charge' => 'Charged',
        'paid' => 'Paid',
        'balance' => 'Balance',
        'opening' => 'Brought forward',
        'order' => 'Order — token #:token',
        'empty' => 'No transactions this month',
        'month_charges' => 'Charged this month',
        'month_payments' => 'Paid this month',
        'total_due' => 'Total due',
        'footer' => 'Made with DokanPrint — :date',
    ],
];
