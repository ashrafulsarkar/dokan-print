<?php

/* The error pages (resources/views/errors). */
return [
    'home' => 'Go to home',
    'back' => 'Back to the last page',
    'shops' => 'Find a shop near you',
    'shop_link' => 'If you came from a shop\'s QR code or link, ask the shop for its new link.',
    '403' => ['title' => 'This page is not open to you', 'text' => 'Your account may not see this page. You can try signing in with another account.'],
    '404' => ['title' => 'Page not found', 'text' => 'The link may be wrong, or the page is no longer here.'],
    '419' => ['title' => 'This page was open for a long time', 'text' => 'Go back, reload the page and try again.'],
    '429' => ['title' => 'That was a little too fast', 'text' => 'Wait a minute and try again.'],
    '500' => ['title' => 'Something went wrong on our side', 'text' => 'Try again in a moment. If it keeps happening, let us know.'],
    '503' => ['title' => 'We are working on the site', 'text' => 'Come back in a few minutes.'],
];
