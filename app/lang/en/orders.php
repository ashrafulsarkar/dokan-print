<?php

return [
    'card_kinds' => [
        'nid' => 'NID copy',
        'birth' => 'Birth registration card copy',
        'student' => 'Student ID copy',
        'license' => 'Driving licence copy',
        'passport' => 'Passport copy',
    ],
    'card_sent' => 'Token :token — the card copy is now an order.',
    'shared_sheet' => 'Shared sheet (:count people)',
    'reopened' => 'Token :token is back on the board',
    'keep_photos' => [
        'kept' => 'Photos saved for :days days. Find them under "Saved photos" by mobile number.',
        'later' => 'Photos will be saved once they are ready.',
        'too_old' => 'This order is more than :days days old, so its photos can no longer be saved.',
    ],
    'errors' => [
        'photo_unreadable' => 'The photo cannot be read — ask the customer to send another.',
        'cannot_open' => 'The file cannot be opened — download it and print manually.',
        'not_ready' => 'This item is not ready to print yet.',
        'convert_failed' => 'Could not convert Word to PDF.',
        'on_shared_sheet' => 'This photo is on a shared sheet — print the sheet.',
        'needs_new_photo' => 'A saved photo cannot be re-cropped to another size — a new photo is needed.',
        'nid_invalid' => 'The card image is not valid — please try again.',
        'tool_invalid' => 'The file is not a PDF or cannot be opened.',
        'combine_mismatch' => 'Only ready photos of the same size can share a sheet.',
    ],
];
