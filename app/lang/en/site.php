<?php

/*
| Public pages (home, features, FAQ, about, contact, legal). Laravel :placeholders.
| Shared replacements: :app (app name), :legal (business name), :retention (hours), :days (trial days).
*/

return [
    'nav' => [
        'menu' => 'Menu',
        'home' => 'Home',
        'features' => 'Features',
        'pricing' => 'Pricing',
        'shops' => 'Find a shop',
        'faq' => 'FAQ',
        'about' => 'About us',
        'contact' => 'Contact',
        'privacy' => 'Privacy policy',
        'terms' => 'Terms of service',
        'refund' => 'Refund policy',
        'login' => 'Log in',
        'start' => 'Start free',
        'dashboard' => 'Dashboard',
        'language' => 'বাংলা',
    ],

    'footer' => [
        'blurb' => 'Auto-print service for computer and print shops in Bangladesh. Customers scan a QR code and send files; the shop computer prints them.',
        'product' => 'Service',
        'company' => 'Company',
        'rights' => 'All rights reserved.',
    ],

    // Telegram, WhatsApp and SMS are mentioned only when switched on (key/token in .env).
    'channels' => [
        'and' => ' and ',
        'or' => ' or ',
        'notify' => ' :list can notify them too.',
        'inbound' => 'Customers can also send files on :list.',
        'ready' => 'They are notified by :list when the print is ready.',
        // Shown on the home page in place of the channels card while none is on.
        'fallback' => ['icon' => 'cv', 'title' => 'CV builder', 'body' => 'Customers fill in a form on their phone and send a ready CV; you just print it. In Bangla or English.'],
    ],

    'cta' => [
        'title' => 'Start in your shop today',
        'body' => ':days-day free trial. No card or advance payment. Set up in 10 minutes.',
        'start' => 'Start free trial',
        'pricing' => 'See pricing',
    ],

    'home' => [
        'title' => 'Auto-print service for print shops',
        'description' => 'Customers scan a QR code to send photos or files, passport photos are prepared automatically, and the shop computer prints in one click. Built for computer and print shops in Bangladesh.',
        'badge' => 'Built for print shops in Bangladesh',
        'hero_title' => 'No more pen drives and WhatsApp. Customers scan a QR code, you print in one click.',
        'hero_lead' => 'Customers send photos or files from their phone. Passport photos are cropped to size with a white background, and document pages are counted. You check and press "Print".',
        'hero_start' => 'Try free for :days days',
        'hero_shops' => 'Find a shop near you',
        'hero_note' => 'No card needed · No app or login for customers · In Bangla',
        'mock_token' => 'Token',
        'mock_ready' => 'Ready',
        'mock_print' => 'Print',
        'mock_items' => ['Passport photo × 4', 'NID copy', 'form.pdf · 3 pages'],

        'problems_title' => 'The daily hassles that go away',
        'problems' => [
            ['title' => 'Crowds at the counter', 'body' => 'Customers spend minutes digging files out of their phones. Now they scan the QR code while they wait, and the files reach you before they do.'],
            ['title' => 'Pen drive viruses, a flooded WhatsApp', 'body' => 'The shop\'s personal WhatsApp fills up with customer files and pen drives bring viruses. Now files arrive on the order board, no phone number needed.'],
            ['title' => 'Passport photos take ages', 'body' => 'Cropping each photo, whitening the background and laying out a sheet by hand. Now it happens on its own; you just check it.'],
        ],

        'steps_title' => 'How it works',
        'steps_lead' => 'The customer only uploads. The system and you do the rest.',
        'steps' => [
            ['title' => 'Scan the QR code', 'body' => 'The customer scans the QR poster in your shop with their phone camera. No app or account needed.'],
            ['title' => 'Send photos or files', 'body' => 'Pick photos, PDFs, Word files or photos of papers and press "Send". Size, copies and a note are optional. A token number appears straight away.'],
            ['title' => 'Prepared automatically', 'body' => 'Photos are cropped to size, straightened, given a white background and placed on a print sheet. Document pages are counted and priced.'],
            ['title' => 'Print in one click', 'body' => 'A preview appears on your board. Press "Print" and the shop computer prints without any dialog. The customer\'s phone shows "Ready".'],
        ],

        'features_title' => 'Everything a print shop needs, in one place',
        'features_lead' => 'Not just printing: accounts, staff and new customers too.',
        'features' => [
            ['icon' => 'photo', 'title' => 'Automatic passport photos', 'body' => 'Face-aware cropping for passport, stamp, visa and Teletalk sizes, white background, and print sheets with cut marks.'],
            ['icon' => 'doc', 'title' => 'Documents and Word', 'body' => 'PDF, Word and photos of papers. Page count, colour or black and white, copies and page range are all on the order.'],
            ['icon' => 'printer', 'title' => 'Print agent', 'body' => 'A small app on the shop\'s Windows computer. Press print on the dashboard and it prints on the right printer.'],
            ['icon' => 'card', 'title' => 'NID and card copies', 'body' => 'Both sides of an NID straightened onto one page. Tools to merge PDFs and pick pages too.'],
            ['icon' => 'ledger', 'title' => 'Credit book', 'body' => 'Keep regular customers\' dues, take payments, and give a monthly PDF statement.'],
            ['icon' => 'chat', 'title' => ':channels_title', 'body' => ':channels_body'],
            ['icon' => 'money', 'title' => 'bKash payments', 'body' => 'Customers can pay by bKash if they like; the money goes straight to your account.'],
            ['icon' => 'map', 'title' => 'Shop directory', 'body' => 'People nearby find your shop online, send files from home and pick up the prints.'],
            ['icon' => 'phone', 'title' => 'Mobile app', 'body' => 'Install the dashboard on your phone like an app and get notified of new orders.'],
        ],
        'features_more' => 'See all features in detail',

        'customers_title' => 'Easy for customers too',
        'customers_lead' => 'Even older or less tech-savvy customers manage it on a single screen.',
        'customers' => [
            'No app to install, no account to create',
            'Big buttons, all in Bangla',
            'Uploads resume on a weak connection',
            'Token number and live status: sent → printing → ready',
            'Files are deleted automatically after :retention hours',
        ],

        'plans_title' => 'Plans that fit your shop',
        'plans_lead' => 'Any plan is free for the first :days days. Then pay monthly, for 6 months or yearly, with a discount on 6 months and yearly.',
        'per_month' => '/month',
        'orders' => ':count orders a month',
        'orders_unlimited' => 'Unlimited orders',
        'devices' => ':count computers',
        'popular' => 'Popular',
        'plans_cta' => 'Compare all plans and features',

        'faq_title' => 'Common questions',
        'faq_more' => 'More questions',
    ],

    // Head tags only; the page's words are in ui.plans.
    'pricing' => [
        'title' => 'Plans & prices',
        'description' => ':app plans and prices for print shops: monthly, 6-monthly or yearly. The first :days days are free, no card needed.',
    ],

    'features' => [
        'title' => 'Features and how it works',
        'description' => 'All DokanPrint features: automatic passport photos, document printing, print agent, NID copies, credit book, :channels_inlinebKash, multiple counters, CV builder and mobile app.',
        'lead' => 'How the whole job works, from a customer sending a file to printing and getting paid, and what your shop gets.',
        'toc' => 'On this page',
        'how_title' => 'How it works',
        'how_customer' => 'For the customer',
        'how_shop' => 'For you (the shop)',
        'customer_steps' => [
            'Scans the shop\'s QR poster, or finds the shop online and opens its link.',
            'Picks "Photo" or "Document" and adds files. Several at once is fine.',
            'Optionally adds the size, number of copies, colour and a note.',
            'Presses "Send" and sees a big token number, plus an estimated price when it is known.',
            'Follows the job live on the status page. When it is ready the phone beeps and vibrates.:notify',
            'Says the token at the counter, picks up the prints, and pays in cash or by bKash.',
        ],
        'shop_steps' => [
            'Create an account and set your shop name, prices and photo sizes. Print the QR poster and put it on the counter.',
            'Install the print agent on the shop computer and link it with a code.',
            'New orders chime on the board with a preview of the prepared photos or files.',
            'Press "Print" if all looks good. If needed, fix the crop, background or brightness first.',
            'If a photo is poor, press "Problem" and say why; the customer sends a new one from the same page.',
            'Take payment and press "Delivered". If they pay later, it goes into the credit book.',
        ],
        'sections_title' => 'All features',
        'plan_note' => 'Some features are on certain plans only. See the pricing page for what each plan includes.',
        'sections' => [
            ['id' => 'orders', 'title' => 'Order board', 'body' => 'The shop\'s main screen. Every order sits in columns with its token number, and new orders appear on their own.', 'points' => [
                'Tokens start at 1 every day, per shop',
                'Sound and notification for new orders',
                'Customer note, copies, colour and estimated price on each order',
                '"Print all" for every file in an order',
                'Order history and reprints',
            ]],
            ['id' => 'photo', 'title' => 'Automatic passport and visa photos', 'body' => 'Customers can take any ordinary photo. It is prepared on their own phone before upload, so neither the server nor your computer is slowed down.', 'points' => [
                'Face-aware cropping: Bangladesh passport, stamp, 2-inch, visa, Teletalk photo and signature',
                'Straightened, white (or blue) background, brightness corrected',
                'Warns you about blur, several faces or a cut-off face',
                'Shop editor with crop, zoom, rotate, background brush and brightness',
                'Print sheets with cut marks, and digital files to download',
            ]],
            ['id' => 'documents', 'title' => 'Document printing', 'body' => 'PDF, Word (DOC/DOCX) and photos of papers (JPG/PNG/HEIC). Photos of papers become an A4 PDF automatically.', 'points' => [
                'Page count and first-page preview up front',
                'Customers are told straight away about password-protected PDFs',
                'Word files are converted to PDF on the shop computer',
                'Change pages, copies and colour before printing',
            ]],
            ['id' => 'agent', 'title' => 'Print agent (on the shop computer)', 'body' => 'A small app for Windows that sits quietly in the corner of the taskbar. Press "Print" on the dashboard and it prints on the right printer without a dialog.', 'points' => [
                'Linked once with an 8-character code; no password to keep',
                'Separate printers for photos and documents',
                'Waits when the internet drops and carries on when it is back',
                'Files saved in a folder on the computer become orders too (counter folder)',
                'The board warns you when the agent is offline',
            ]],
            ['id' => 'tools', 'title' => 'NID copies and file tools', 'body' => 'The small daily counter jobs, right in the dashboard.', 'points' => [
                'Both sides of an NID or any card straightened onto one page',
                'Merge several PDFs and pick the pages you need',
                'Turn photos into a PDF',
            ]],
            ['id' => 'services', 'title' => 'Prices and other services', 'body' => 'Your shop\'s own prices. Customers see an estimate; you set the final price.', 'points' => [
                'Black-and-white and colour page prices, photo copy prices',
                'Add your own services such as lamination, photocopy, typing or online applications',
                'Add a service to any order and the total updates itself',
            ]],
            ['id' => 'credit', 'title' => 'Credit book', 'body' => 'Dues for offices, coaching centres and regular customers without a paper ledger.', 'points' => [
                'Put an order on credit with one tap at delivery',
                'Record payments and see the balance at a glance',
                'Monthly statement PDF to give the customer',
            ]],
            ['id' => 'saved', 'title' => 'Saved photos (reprints)', 'body' => 'If the customer agrees, their photo is kept for 30 days. Later they just give their mobile number for a reprint.', 'points' => [
                'The consent box is unticked by default',
                'Customers can delete it themselves at any time',
                'NIDs and documents are never kept',
            ]],
            ['id' => 'team', 'title' => 'Staff and computers', 'body' => 'When several people work in the shop, each has their own login.', 'points' => [
                'Invite staff by email; billing and settings stay with the owner',
                'Print agents on several computers (depending on the plan)',
            ]],
            // Built from the channels that are switched on (see Support\Channels).
            ['id' => 'channels', 'title' => ':channels_and', 'body' => 'Customers who don\'t scan the QR code can still send files, and they are told when the print is ready.', 'body_ready' => 'Customers are told automatically when the print is ready.', 'points' => [
                'telegram' => 'Send files to the Telegram bot through your shop\'s link',
                'whatsapp' => 'Files sent to the shop\'s own WhatsApp Business number become orders (subject to Meta approval)',
                'ready' => 'Ready messages by :channels_or',
                'sms' => 'SMS cost is included in the plan, with a monthly number per plan',
            ]],
            ['id' => 'payments', 'title' => 'Customer bKash payments', 'body' => 'Customers can pay by bKash from the status page if they like. Cash always works.', 'points' => [
                'Money goes straight to your bKash; :app never holds it',
                'Automatic check with a bKash merchant account',
                'With a personal number, the customer gives a TrxID and you confirm it',
            ]],
            ['id' => 'directory', 'title' => 'Online shop directory', 'body' => 'A way to get new customers. Turn it on and your shop appears on its district and upazila pages.', 'points' => [
                'Its own page that Google can find',
                '"Shops near me" search with distance',
                'Open or closed, services offered, photo prices from',
                'Customers send files from home and collect later',
            ]],
            ['id' => 'counters', 'title' => 'Multiple counters', 'body' => 'In a big shop with several counters, each gets its own QR code and its own printer.', 'points' => [
                'Orders from a counter\'s QR code print on that counter\'s computer',
                'Filter the board by counter and move orders between counters',
            ]],
            ['id' => 'branding', 'title' => 'Your own branding', 'body' => 'Your logo and colour on the customer page, the status page and the QR poster.', 'points' => [
                'Pick a colour and the whole customer page follows it',
                'QR poster as a PDF to print for the counter',
            ]],
            ['id' => 'cv', 'title' => 'CV builder', 'body' => 'Making a job CV is no longer counter work. Customers fill in the form on their own phone and send it.', 'points' => [
                'Three designs, in Bangla or English',
                'Education, experience, references and a photo',
                'PDF preview before sending; prints like any other order',
                'The shop can also make one at the counter for a customer',
            ]],
            ['id' => 'app', 'title' => 'Mobile app for the shop owner', 'body' => 'Install the dashboard from your phone\'s browser like an app. No Play Store needed.', 'points' => [
                'Home-screen icon, opens full screen',
                'New-order notifications',
                'See orders and send prints even when you are away from the shop',
            ]],
            ['id' => 'billing', 'title' => 'Simple billing', 'body' => 'A free trial first, then monthly, 6 months or yearly.', 'points' => [
                'Send by bKash or Nagad and enter the TrxID, or pay online by card or mobile banking',
                'A PDF invoice for every payment',
                'When you change plans, unused value moves to the new plan',
                'Refer another shop and both shops get free days',
            ]],
        ],
        'needs_title' => 'What you need',
        'needs' => [
            ['title' => 'A Windows computer', 'body' => 'With the printer connected. The print agent runs here.'],
            ['title' => 'A printer', 'body' => 'Any printer that prints from Windows. Separate photo and document printers work too.'],
            ['title' => 'Internet', 'body' => 'Ordinary broadband or mobile data is enough.'],
            ['title' => 'The customer\'s smartphone', 'body' => 'Any browser. No app needed.'],
        ],
    ],

    'faq' => [
        'title' => 'Frequently asked questions',
        'description' => 'Answers to common questions about DokanPrint: getting started, what you need, pricing and payment, and how customer files are kept safe.',
        'lead' => 'If you can\'t find what you are looking for, contact us.',
        'still' => 'Didn\'t find your answer?',
        'still_body' => 'Let us know and we\'ll help.',
        'groups' => [
            ['title' => 'Getting started', 'items' => [
                ['q' => 'What is :app?', 'a' => 'An online service for computer and print shops. Customers scan a QR code and send photos or files from their phone, passport photos are prepared automatically, and the shop computer prints in one click.'],
                ['q' => 'What do I need to start?', 'a' => 'A Windows computer with a printer, and the internet. Create an account, install the print agent, and print the QR poster for your counter. It usually takes about 10 minutes.'],
                ['q' => 'What do I get in the free trial?', 'a' => 'Every feature of the plan you pick, for :days days. No card or advance payment. If you don\'t pay when the trial ends, new orders stop, but your data is not deleted.'],
                ['q' => 'Can I use it if I\'m not good with computers?', 'a' => 'Yes. It is all in Bangla with few, large buttons. When an order arrives, check the preview and press "Print".'],
            ]],
            ['title' => 'Printing and photos', 'items' => [
                ['q' => 'Which files can customers send?', 'a' => 'Photos (JPG, PNG, HEIC), PDF and Word (DOC, DOCX). Photos of papers become a PDF automatically. The maximum file size depends on the plan.'],
                ['q' => 'Are passport photos really made automatically?', 'a' => 'Yes. The face is found, the photo is cropped to size, straightened and given a white background. You still check it before printing and can fix it in the editor. The system warns you about blurry or cut-off photos.'],
                ['q' => 'Will a print dialog appear every time?', 'a' => 'No. The print agent sends the job straight to the printer you chose. You can use separate printers for photos and documents.'],
                ['q' => 'What happens if the internet goes down?', 'a' => 'The print agent waits and carries on when the connection is back. On the customer\'s side, a stalled upload is retried.'],
                ['q' => 'Does it work on Mac or Linux?', 'a' => 'The dashboard works in the browser on any computer or phone. The print agent is currently for Windows.'],
            ]],
            ['title' => 'Customers', 'items' => [
                ['q' => 'Do customers need an app or an account?', 'a' => 'No. Scanning the QR code opens the shop\'s page. Name and mobile number are optional too (a shop can make the mobile number required).'],
                ['q' => 'How do customers know the print is ready?', 'a' => 'After sending, a status page opens and updates live. When it is ready the phone beeps and vibrates.:notify'],
                ['q' => 'Can they send files from home?', 'a' => 'Yes. If the shop is in the directory, customers can find it online and send from the shop\'s page, then come in and give their token.'],
            ]],
            ['title' => 'Pricing and payment', 'items' => [
                ['q' => 'How much does it cost per month?', 'a' => 'There are several plans for different shop sizes. See the pricing page for current prices and what each plan includes. Paying for 6 months or a year at once is discounted.'],
                ['q' => 'How do I pay?', 'a' => 'Send by bKash or Nagad and enter the TrxID, or pay online by card or mobile banking. You get an invoice for every payment.'],
                ['q' => 'Can I change plans part way through?', 'a' => 'Yes. The unused value of your old plan is added to the new plan as days, so nothing is wasted.'],
                ['q' => 'What happens when my plan expires?', 'a' => 'You get a few days of grace when everything still works. After that new orders stop, but your data stays. Pay and it starts again.'],
                ['q' => 'Where does the customer\'s bKash money go?', 'a' => 'Straight to the shop\'s bKash account. :app never holds customers\' money or takes a commission.'],
            ]],
            ['title' => 'Security and privacy', 'items' => [
                ['q' => 'How long are customer files kept?', 'a' => 'Order files are deleted automatically after :retention hours. The order record and price stay, the files do not. Only if the customer agrees is the final photo kept, for 30 days.'],
                ['q' => 'Can anyone else see the files?', 'a' => 'No. Files are never on a public link. Only logged-in people of that shop can see them, and one shop can never see another shop\'s data.'],
                ['q' => 'Are documents like NIDs kept?', 'a' => 'No. NIDs and documents never go into saved photos; they are deleted when the time is up.'],
            ]],
        ],
    ],

    'about' => [
        'title' => 'About us',
        'description' => 'Why DokanPrint exists and who it is for: a service that makes daily work easier for computer and print shops in Bangladesh.',
        'lead' => ':app exists to make daily work easier for the neighbourhood computer and print shops of Bangladesh.',
        'sections' => [
            ['title' => 'Why we started', 'body' => 'Walk into any computer shop and you see the same thing: a crowded counter, customers hunting for files on their phones, hundreds of messages from strangers on the shopkeeper\'s WhatsApp, viruses on pen drives. Every passport photo cropped and re-backgrounded by hand. We wanted to give that time back, so shopkeepers can serve more customers.'],
            ['title' => 'What we do', 'body' => ':app is an online service. Customers scan a QR code and send files, photos are prepared automatically, and the shop computer prints in one click. Alongside that come a credit book, staff accounts, bKash payments and an online shop directory to bring in new customers.'],
            ['title' => 'Who it is for', 'body' => 'From a one-person computer shop to a printing centre with several counters. Shops near markets, colleges, passport offices or courts that print many photos and papers every day.'],
        ],
        'values_title' => 'What we stand by',
        'values' => [
            ['title' => 'The customer only uploads', 'body' => 'Older and less tech-savvy people should manage it on one screen. Customers never see editing tools or complex options.'],
            ['title' => 'Bangla first', 'body' => 'The whole service is in Bangla, with Bangla numerals and taka. English is there too.'],
            ['title' => 'Privacy', 'body' => 'Customer files are deleted after a set time and are never on a public link. Nothing is kept without consent.'],
            ['title' => 'Affordable', 'body' => 'Priced for what a print shop earns. No commission on customer payments.'],
        ],
    ],

    'contact' => [
        'title' => 'Contact us',
        'description' => 'Contact DokanPrint by phone, WhatsApp, email or Facebook for setup, payments or any question.',
        'lead' => 'Get in touch for help with setup, payments or any question.',
        'labels' => [
            'phone' => 'Phone',
            'whatsapp' => 'WhatsApp',
            'email' => 'Email',
            'facebook' => 'Facebook',
            'address' => 'Address',
            'hours' => 'Hours',
        ],
        'actions' => [
            'phone' => 'Call',
            'whatsapp' => 'Send a message',
            'email' => 'Send an email',
            'facebook' => 'Visit the page',
        ],
        'none' => 'Contact details will be added soon.',
        'tips_title' => 'For a quicker answer',
        'tips' => [
            'Tell us your shop name and account email',
            'For payments, include the TrxID',
            'For print agent problems, send a photo of the agent\'s screen',
        ],
        'customer_title' => 'Are you a customer?',
        'customer_body' => 'For prints, prices or your order, talk to the shop you sent it to. The shop\'s details are on its page.',
    ],

    'legal' => [
        'updated' => 'Last updated: :date',
        'date' => 'December 28, 2026',
        'contents' => 'Contents',
        'questions' => 'If you have questions about this policy, reach us through the contact page.',
    ],

    'privacy' => [
        'title' => 'Privacy policy',
        'description' => 'What information DokanPrint collects, how it is used, how long it is kept, and how customer files are deleted.',
        'lead' => 'How :app (operated by :legal) collects, uses and protects your information and your customers\'.',
        'lead_plain' => 'How :app collects, uses and protects your information and your customers\'.',
        'sections' => [
            ['title' => 'Who this policy covers', 'paras' => [
                'This policy covers the :app website, the shop dashboard, the customer upload pages, the print agent and our Telegram/WhatsApp services. "Shop" means a business with an :app account, and "customer" means someone who sends files to a shop.',
                'Files customers send are for the shop\'s work. For those, the shop is primarily responsible for the data, and we process it on the shop\'s behalf.',
            ]],
            ['title' => 'What we collect from shops', 'points' => [
                'Account: name, email, password (encrypted), language',
                'Shop details: name, phone, address, map location, logo, prices and settings',
                'Staff: name and email of invited staff',
                'Billing: plan, payment amounts, TrxID, sending number, invoices. We never see or store card numbers; the payment gateway handles them.',
                'Print agent: computer name, printer names, agent version and when it last connected',
                'Support: the messages and pictures you send to report a problem, with the page you were on and your browser\'s name. Pictures are deleted 30 days after the ticket is closed.',
                'bKash merchant or WhatsApp credentials, if you add them, are stored encrypted and never shown on a page',
            ]],
            ['title' => 'What we collect from customers', 'points' => [
                'The photos and files they send, with copies, size and note',
                'Name and mobile number, only if the customer gives them or the shop requires them',
                'If they send from Telegram or WhatsApp, that account\'s ID or number, so they can be told when it\'s ready',
                'If they pay by bKash, the TrxID and sending number',
                'For "shops near me", the phone\'s location is used only for the search and never stored',
            ]],
            ['title' => 'Where photos are prepared', 'paras' => [
                'Face detection, cropping and background separation for passport photos run in the customer\'s own phone browser, before upload. Photos are not sent to any outside AI service for this, and no face print or biometric data is stored.',
            ]],
            ['title' => 'How we use information', 'points' => [
                'To take orders, print them and tell customers they are ready',
                'To run shop accounts, plans and payments, and issue invoices',
                'To email shops about expiry, limits and payments',
                'To prevent spam and abuse, and for security',
                'To find problems and improve the service',
            ], 'paras_after' => [
                'We do not sell your or your customers\' information, and we do not use it for advertising.',
            ]],
            ['title' => 'How long we keep it', 'points' => [
                'Order files: deleted automatically after :retention hours. The order record (token, price, time) stays; the files do not.',
                'Saved photos: only the final photo, for 30 days, if the customer ticks the box. Customers can delete it from the status page at any time. NIDs and documents are never kept.',
                'Shop account data: while the account is active. Ask us if you want it deleted.',
                'Invoices and payment records: as long as accounting and the law require.',
            ]],
            ['title' => 'Who we share it with', 'paras' => [
                'Some parts of the service are run by other companies. They receive only what they need for their part:',
            ], 'points' => [
                'Our hosting provider, where servers and files are kept',
                'SSLCommerz and bKash: for payments',
                'SMS gateway (BulkSMSBD): the number and message, when a customer asks for an SMS',
                'Telegram and Meta (WhatsApp): when customers send files or ask for messages there',
                'Cloudflare Turnstile: to stop spam on the upload form',
                'OpenStreetMap: to show shop maps',
                'Our email delivery service',
            ], 'paras_after' => [
                'We may disclose information to the proper authorities when the law requires it.',
            ]],
            ['title' => 'Cookies', 'paras' => [
                'We only use cookies needed to run the service: login session, security (CSRF), language and light/dark mode. If you arrive through a referral link, the referral code is remembered for 30 days. There are no advertising tracking cookies.',
                'On the customer\'s phone, links to their last few orders and CV drafts stay in the browser (localStorage), not on our server.',
            ]],
            ['title' => 'Security', 'points' => [
                'Every connection uses HTTPS',
                'Files are never on a public link, only behind an authorised login or a link that lasts a few minutes',
                'Files have random names on the server; original names are only in the database',
                'One shop can never see another shop\'s data',
                'Print agent keys are stored only as hashes; linking codes work once and for 10 minutes',
            ], 'paras_after' => [
                'No system is 100% secure. If a data breach happens, we will tell the affected shops promptly.',
            ]],
            ['title' => 'Your rights', 'points' => [
                'Shops can see and change their information in the dashboard',
                'Contact us to delete your account and data',
                'Customers can delete their saved photo from the status page, and can contact the shop or us about other data',
            ]],
            ['title' => 'Children', 'paras' => [
                'Shop accounts are for adults only. On the customer side we do not knowingly ask for names or numbers from anyone under 18.',
            ]],
            ['title' => 'Changes to this policy', 'paras' => [
                'When this policy changes, the new version appears on this page with a new date. For major changes, shops will be told by email or in the dashboard.',
            ]],
        ],
    ],

    'terms' => [
        'title' => 'Terms of service',
        'description' => 'Terms for using DokanPrint: accounts, plans and payments, shop and customer responsibilities, suspension and liability.',
        'lead' => 'By using :app you agree to these terms. The service is operated by :legal.',
        'sections' => [
            ['title' => 'The service', 'paras' => [
                ':app is an online service for print shops: receiving files from customers, preparing photos, printing through the print agent, and the related accounts and messages. We do not print anything ourselves and are not a party to transactions between customers and shops.',
            ]],
            ['title' => 'Accounts', 'points' => [
                'You must give accurate information and be 18 or older to open an account',
                'You are responsible for keeping your password and print agent link secure',
                'You are responsible for what happens through your account and your staff',
                'Tell us straight away if you notice unauthorised use of your account',
            ]],
            ['title' => 'Plans, trial and payment', 'points' => [
                'New shops get a :days-day free trial',
                'Paid plans are monthly, 6-monthly or yearly, paid in advance. Prices and plan limits are on the pricing page',
                'Manual payments (bKash/Nagad) activate the plan once verified',
                'After expiry there are a few days of grace, then new orders stop. Data is not deleted',
                'When you change plans, unused value is added to the new plan as days',
                'Price changes are announced in advance and never affect a period already paid for',
                'Refund rules are in the refund policy',
            ]],
            ['title' => 'The shop\'s responsibilities', 'points' => [
                'Use customer files only to fulfil their order',
                'Give customers accurate prices and service information. Price, quality and payment between shop and customer are their own matter',
                'Do not print forged documents, misuse someone else\'s identity papers, or print anything illegal',
                'Check the money has arrived in your account before confirming a customer\'s bKash payment',
                'Keep your directory address and hours accurate',
            ]],
            ['title' => 'The customer\'s responsibilities', 'points' => [
                'Send only files that are yours or that you have permission to use',
                'Do not send anything illegal, obscene, or that infringes someone\'s rights',
                'Give the correct bKash TrxID',
            ]],
            ['title' => 'What is not allowed', 'points' => [
                'Trying to break the service\'s security or see someone else\'s data',
                'Sending spam, viruses or harmful files',
                'Slowing the service with excessive automated requests',
                'Copying the service or reselling it without permission',
            ]],
            ['title' => 'Suspension and termination', 'paras' => [
                'We may suspend or close an account for breaking these terms, payment fraud or legal reasons, with notice where possible. You can stop using the service at any time.',
            ]],
            ['title' => 'Availability', 'paras' => [
                'We try to keep the service running at all times, but maintenance, internet, hosting or third-party problems (payments, SMS, Telegram, WhatsApp) can occasionally interrupt it. The print agent depends on your computer and printer.',
            ]],
            ['title' => 'Intellectual property', 'paras' => [
                'The :app software, design and name belong to :legal. Your shop\'s data, logo and customers\' files belong to their owners. You give us permission to use them only as far as needed to run the service.',
            ]],
            ['title' => 'Limitation of liability', 'paras' => [
                'The service is provided "as is". To the extent the law allows, we are not liable for indirect losses (such as lost income) or printing mistakes. Our total liability for any claim will not exceed the subscription fees you paid in the previous 12 months.',
            ]],
            ['title' => 'Governing law', 'paras' => [
                'These terms are governed by the laws of Bangladesh. Disputes will first be settled by discussion where possible, otherwise in the courts of Bangladesh.',
            ]],
            ['title' => 'Changes to these terms', 'paras' => [
                'When these terms change, the new version appears on this page with a new date. Major changes will be announced in advance. Continuing to use the service after a change means you accept the new terms.',
            ]],
        ],
    ],

    'refund' => [
        'title' => 'Refund policy',
        'description' => 'When and how DokanPrint subscription payments can be refunded.',
        'lead' => 'When you can get subscription money back and how to ask for it.',
        'sections' => [
            ['title' => 'Trial first, then payment', 'paras' => [
                'Every new shop gets a :days-day free trial with no money or card. You can try the whole service before you buy.',
            ]],
            ['title' => 'When you get a refund', 'points' => [
                'A duplicate payment or an overpayment: the extra is refunded in full',
                'Within 7 days of your first paid plan: a full refund',
                'If the service is unusable for more than 7 days in a row because of a problem on our side: a pro-rata refund for the rest of the period',
                'If you paid but the plan was not activated and we could not fix it: a full refund',
            ]],
            ['title' => 'When there is no refund', 'points' => [
                'Stopping part way through a period (other than the first-7-days rule)',
                'More than 7 days after a renewal',
                'An account closed for breaking the terms',
                'Free days from referrals or coupons',
            ]],
            ['title' => 'Changing plans', 'paras' => [
                'Upgrades and downgrades are not refunded separately. The unused value of your old plan is added to the new plan as days, so nothing is wasted.',
            ]],
            ['title' => 'How to ask', 'points' => [
                'Contact us through any channel on the contact page',
                'Include your shop name, account email, invoice number or TrxID, and the reason',
                'We reply within 3 working days',
                'Approved refunds go back the way you paid (bKash, Nagad, card) within 7–10 working days. Gateway charges may be deducted.',
            ]],
            ['title' => 'Customer payments', 'paras' => [
                'Money customers pay a shop by bKash goes straight to the shop\'s account, not to :app. Refunds of that money are between the customer and the shop.',
            ]],
        ],
    ],
];
