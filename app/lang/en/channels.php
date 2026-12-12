<?php

return [
    'error' => 'Something went wrong. Please try again.',
    'status' => [
        'received' => 'Sent', 'processing' => 'Processing', 'review' => 'Shop is checking',
        'printing' => 'Printing', 'ready' => 'Ready', 'delivered' => 'Collected',
        'needs_customer' => 'Problem', 'cancelled' => 'Cancelled',
    ],
    'notify' => [
        'ready' => '✅ Your order is ready! Token :token — :shop. Tell the counter your token. :url',
        'needs_customer' => '⚠️ Token :token — :shop says: ":message". Send a new file: :url',
        'cancelled' => '❌ Token :token — :shop cancelled the order. :reason',
    ],
    'telegram' => [
        'welcome' => "Send files to :shop here.\n\n📷 Passport/stamp photos → send as a normal photo\n📄 PDF, Word or photos of paper → send as a file (📎 File)\n\nType any note for the shop. When done, tap \"Place order\". Files are deleted after 24 hours.",
        'how' => 'Send photos or files for :shop, then tap "Place order". Order status: /status',
        'no_shop' => 'Which shop? Open this bot from the shop\'s QR code or link. Shops near you: :url',
        'not_accepting' => ':shop is not taking orders right now. Try later or contact the shop.',
        'no_documents' => ':shop only takes photos right now.',
        'use_web' => 'Send big files here: :url',
        'received' => '✓ Got it. Send more, or tap "Place order" when done.',
        'note_added' => '✓ Note added.',
        'nothing' => 'You have not sent any files yet.',
        'ordered' => "✅ Order placed!\nToken: :token\nTell :shop's counter this number. We will message you here when it is ready.\nStatus: :url",
        'cancelled' => 'Files removed.',
        'status' => 'Token :token: :status. :url',
        'no_order' => 'No orders yet.',
        'btn_order' => '✅ Place order',
        'btn_cancel' => '✖ Cancel',
    ],
    'whatsapp' => [
        'received' => '✓ :shop got your file. Send more, or tap "Place order" when done. Type a note if you need anything special.',
        'ordered' => "✅ Order placed!\nToken: :token\nTell the counter this number. We will message you here when it is ready.\nStatus: :url",
        'taken' => 'This WhatsApp number is already connected to another shop.',
        'failed' => 'Could not connect WhatsApp. Please try again.',
        'connected' => 'WhatsApp connected.',
        'disconnected' => 'WhatsApp disconnected.',
    ],
    'sms' => [
        'ready' => 'DokanPrint: Token :token is ready at :shop.',
        'needs_customer' => 'DokanPrint: :shop needs something for token :token. :url',
        'cancelled' => 'DokanPrint: Token :token was cancelled by :shop.',
    ],
];
