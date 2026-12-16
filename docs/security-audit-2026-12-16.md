# DokanPrint নিরাপত্তা অডিট রিপোর্ট

- **তারিখ:** ১৬ ডিসেম্বর ২০২৬, কমিট `545bcb3`
- **আওতা:** Laravel অ্যাপ (`app/`), প্রিন্ট এজেন্ট (`agent/`), GitHub workflow, লাইভ সাইট dokanprint.com (শুধু পড়া)
- **পদ্ধতি:** কোড রিভিউ, লোকাল SQLite-এ প্রমাণ-টেস্ট, লাইভ সাইটে GET রিকোয়েস্ট, সার্ভারে read-only চেক
- অডিটের সময় কোনো কোড বদলানো হয়নি। পরে যা ঠিক হয়েছে তা নিচের "ঠিক করার অবস্থা" অংশে; বাকি রিপোর্ট অডিটের সময়ের অবস্থা বলে।
- এই রিপোর্টে কোনো গোপন মান নেই, কিন্তু ত্রুটির বিবরণ আছে। ঠিক না হওয়া পর্যন্ত বাইরে দেবেন না।

---

## ঠিক করার অবস্থা (১৬ ডিসেম্বর ২০২৬)

কোড বদলানো হয়েছে, কিন্তু এখনও **কমিট বা ডিপ্লয় হয়নি**, তাই লাইভ সাইট আগের মতোই আছে। রিগ্রেশন টেস্ট: `app/tests/Feature/SecurityHardeningTest.php`।

| # | অবস্থা | কী করা হয়েছে |
|---|---|---|
| V-01 | কোডে ঠিক, Word দিয়ে পরীক্ষা বাকি | Word খোলার আগে ম্যাক্রো জোর করে বন্ধ। Rust কোড CI-তে compile হবে |
| V-02 | ঠিক | নতুন দোকানও অন্যের পুরোনো লিংক নিতে পারে না |
| V-03 | **আপনার কাজ** | hPanel-এ দুটো cron যোগ করতে হবে |
| V-04 | কোডে সুরক্ষা, key আপনার কাজ | লাইভে sandbox থাকলে অনলাইন পেমেন্ট দেখাবে না |
| V-05 | ঠিক | অর্ডার না হওয়া ফাইলের সীমা: প্রতি IP ১ GB, দোকান ৩ GB, মোট ২০ GB |
| V-06 | ঠিক | `orders.paid_amount`; অর্ডার বড় হলে বাকি টাকা দেখায় ও চায় |
| V-07 | ঠিক | ট্রায়াল শুধু মালিকের প্রথম দোকানে |
| V-08 | ঠিক | ১০০% কুপনও প্রথম পেমেন্ট ধরা হয়; coupon row lock হয়। একসাথে খোলা একাধিক অনলাইন checkout-এ আংশিক ছাড় একাধিকবার পাওয়া এখনও সম্ভব, কারণ আসা টাকা সবসময় গোনা হয় |
| V-09 | ঠিক | formula-র মতো নামের আগে `'` বসে |
| V-10 | ঠিক | লগইনে IP ও ইমেইল ধরে সীমা, রেজিস্ট্রেশন ও রিসেটে মিনিটে ১০; রিসেটের উত্তর সবার জন্য এক |
| V-11 | ঠিক | পাসওয়ার্ড বদলালে অন্য ডিভাইস লগআউট |
| V-12 | ঠিক | সব action SHA-তে বাঁধা, SumatraPDF-এর checksum যাচাই |
| V-13 | ঠিক | নিজের দোকান ও সব ফাইলসহ অ্যাকাউন্ট মোছা যায় |
| V-14 | ঠিক | রেডি বা ডেলিভারি হওয়া অর্ডার বাতিল করলেও সীমায় গোনা হয় |
| V-15, I-4 | ঠিক | `SecurityHeaders` middleware |
| V-16 | ঠিক | ৫১ মেগাপিক্সেলের বেশি ছবি সার্ভারে খোলা হয় না |
| V-17 | কোডে ঠিক, `.env` আপনার কাজ | Telegram-এর ভুলবার্তায় token থাকে না। সার্ভারে `LOG_STACK=daily`, `LOG_LEVEL=warning` দিন |
| V-18 | কোডে ঠিক | এজেন্ট শুধু https (বা নিজের পিসি) নেয়, script শুধু dokanprint.com থেকে। CI-তে compile হবে |
| V-19 | ঠিক | লাইভে 2FA বা passkey ছাড়া `/admin` খোলে না |
| V-20 | ঠিক | প্রতি ডিপ্লয়ে `.env` 600 হয় |
| V-21 | ঠিক | ফাইল ঠিক থাকলে তবেই অর্ডারের অবস্থা বদলায় |
| I-1, I-2 | ঠিক | ব্রাউজারে শুধু দরকারি ঘর যায়; `serve` বন্ধ |
| I-3 | বাকি | নির্মাতার সমাধান নেই; শুধু build-এ লাগে |
| I-5 | বাকি | SSLCommerz বসানোর সময় করা হবে |

V-01-এর বাড়তি পরামর্শ দুটো নেওয়া হয়নি। Mark-of-the-Web দিলে Word Protected View-তে আটকে রূপান্তর বন্ধ হতে পারে, আর template থাকা সব ফাইল বাতিল করলে সাধারণ ফাইলও বাদ পড়ত।

**এখনকার মূল্যায়ন:** কোডের দিকের বাধাগুলো সরানো হয়েছে। ডিপ্লয়, নতুন এজেন্ট, cron (V-03) আর Word আছে এমন পিসিতে একবার পরীক্ষা শেষ হলে CONDITIONALLY READY।

---

## A. সারসংক্ষেপ

**সিদ্ধান্ত: NOT READY (এখনই দোকান নেওয়া যাবে না)।** মূল কাঠামো ভালো: এক দোকান আরেক দোকানের তথ্য দেখতে পায় না, SQL injection বা XSS পাওয়া যায়নি, ফাইল প্রাইভেট থাকে। আটকে রাখছে চারটি সমস্যা: V-01 থেকে V-04।

| মাত্রা | সংখ্যা |
|---|---|
| CRITICAL | 1 |
| HIGH | 3 |
| MEDIUM | 8 |
| LOW | 9 |
| INFO | 5 |
| **মোট** | **26** |

**সামগ্রিক ঝুঁকি:** দোকান ও গ্রাহক যোগ হলে CRITICAL। অডিটের সময় লাইভে ০টি দোকান, ০টি অর্ডার, ০টি প্ল্যান ছিল, তাই এই মুহূর্তে কোনো গ্রাহকের তথ্য ঝুঁকিতে নেই। চালু করার আগেই ঠিক করার সবচেয়ে ভালো সময় এটা।

**প্রমাণের ধরন** (প্রতিটি সমস্যায় লেখা আছে):

- **টেস্টে প্রমাণিত:** লোকাল টেস্টে আক্রমণটি কাজ করেছে।
- **লাইভে দেখা:** সার্ভারে বা সাইটে সরাসরি দেখা গেছে।
- **কোড থেকে নিশ্চিত:** কোড পড়ে নিশ্চিত, চালিয়ে দেখা হয়নি।

**CVSS:** সংখ্যা দেওয়া হয়নি, কারণ অফিসিয়াল ক্যালকুলেটরে হিসাব করা হয়নি। বড় সমস্যাগুলোতে CVSS 4.0 ভেক্টর দেওয়া আছে; [FIRST-এর ক্যালকুলেটরে](https://www.first.org/cvss/calculator/4.0) বসালে স্কোর পাবেন।

### কাঠামো

| অংশ | কীভাবে চলে |
|---|---|
| ব্যবহারকারী | সুপার অ্যাডমিন; দোকানের মালিক ও স্টাফ; লগইন ছাড়া গ্রাহক; প্রিন্ট এজেন্ট |
| লগইন | Fortify: পাসওয়ার্ড, ইমেইল যাচাই, 2FA, passkey |
| দোকান আলাদা রাখা | `ResolveCurrentShop` / `AuthenticateDevice` → `CurrentShop` → `BelongsToShop` scope + policy |
| গ্রাহক | `/s/{slug}` থেকে আপলোড ও অর্ডার; `/o/{ULID}` দিয়ে অবস্থা দেখা |
| এজেন্ট | Bearer token (ডাটাবেসে SHA-256 hash), ৮ অক্ষরের ১০ মিনিটের pairing কোড |
| বাইরের সেবা | bKash, SSLCommerz, Telegram, WhatsApp, BulkSMSBD, Turnstile |
| ফাইল | `storage/app/private`, শুধু অনুমতি যাচাই করা route দিয়ে |

---

## B. বিস্তারিত

### V-01 · CRITICAL · গ্রাহকের পাঠানো Word ফাইলের ম্যাক্রো দোকানের পিসিতে চলতে পারে

- **ফাইল:** `agent/core/src/convert.rs:41-42`, `app/Actions/CreateOrder.php:235`
- **Route:** `POST /s/{shop}/uploads` → `POST /s/{shop}/orders` → `GET /api/agent/jobs/next`
- **CVSS 4.0 ভেক্টর:** `CVSS:4.0/AV:N/AC:L/AT:P/PR:N/UI:N/VC:H/VI:H/VA:H/SC:L/SI:L/SA:L`
- **প্রমাণ:** কাজটি এজেন্ট পর্যন্ত পৌঁছায়, এটা টেস্টে প্রমাণিত। Word-এর ডিফল্ট আচরণ Microsoft-এর নথি থেকে। আসল Word-এ ম্যাক্রো চালিয়ে দেখা হয়নি (এই পিসিতে Word নেই)।

**কারণ:** এজেন্ট PowerShell দিয়ে Word খুলে `Documents.Open` করে, কিন্তু `AutomationSecurity` বসায় না। এভাবে প্রোগ্রাম দিয়ে Word খুললে [ডিফল্ট মান `msoAutomationSecurityLow`](https://learn.microsoft.com/office/vba/api/word.application.automationsecurity), অর্থাৎ ম্যাক্রো চালু। এজেন্ট ফাইলে "ইন্টারনেট থেকে এসেছে" চিহ্নও দেয় না, তাই Protected View-ও আটকায় না।

**আক্রমণ:** লগইন ছাড়াই যে কেউ দোকানের QR লিংকে ম্যাক্রোওয়ালা `.doc` ফাইল দিয়ে অর্ডার করে। দোকানদার কিছু না চাপলেও রূপান্তরের কাজ নিজে নিজে এজেন্টে যায়; অটো-প্রিন্ট বন্ধ থাকলেও যায়। একই পথ Telegram, WhatsApp ও কাউন্টার ফোল্ডারেও আছে।

**ব্যবসায়িক ক্ষতি:** দোকানের পিসি পুরো দখল, ransomware, সব গ্রাহকের NID চুরি। দোকানে Microsoft Word থাকলেই হয়।

**সমাধান:**

```powershell
$w = New-Object -ComObject Word.Application
$w.Visible = $false
$w.AutomationSecurity = 3      # msoAutomationSecurityForceDisable: Open-এর আগে
$w.DisplayAlerts = 0
```

সাথে: (১) সার্ভারে `.doc`/`.docx`-এ ম্যাক্রো বা বাইরের template থাকলে বাতিল করুন, (২) ডাউনলোড করা ফাইলে Mark-of-the-Web দিন, (৩) সম্ভব হলে পুরোনো `.doc` নেওয়া বন্ধ করুন।
**Regression test:** `word_script()`-এ `AutomationSecurity = 3` যেন `Documents.Open`-এর আগে থাকে। Word আছে এমন পিসিতে নিরীহ ম্যাক্রো দিয়ে একবার হাতে পরীক্ষা দরকার।

### V-02 · HIGH · দোকানের পুরোনো লিংক অন্য কেউ দখল করতে পারে

- **ফাইল:** `app/Http/Controllers/Dashboard/OnboardingController.php:38`
- **Route:** `POST /onboarding/shop`
- **CVSS 4.0 ভেক্টর:** `CVSS:4.0/AV:N/AC:L/AT:P/PR:L/UI:P/VC:H/VI:L/VA:L/SC:N/SI:N/SA:N`
- **প্রমাণ:** টেস্টে প্রমাণিত। দখলের পর `/s/victim-old` আর redirect করে না, আক্রমণকারীর দোকান খোলে।

**কারণ:** দোকান লিংক বদলালে পুরোনোটা redirect হয়, যাতে ছাপানো QR চলে। প্রোফাইল পাতায় `Shop::slugTaken()` দিয়ে পুরোনো লিংকও রক্ষা করা হয়। নতুন দোকান খোলার ফর্মে শুধু `Rule::unique('shops','slug')`, যা পুরোনো লিংক দেখে না।

**আক্রমণ:** প্রতিযোগী একটি অ্যাকাউন্ট খুলে আপনার দোকানের আগের লিংকে দোকান বানায়। দেয়ালের QR স্ক্যান করা গ্রাহকের NID ও ছবি তার কাছে যায়।

**সমাধান:** `OnboardingController`-এ প্রোফাইলের মতোই নিয়ম দিন:
`fn ($a, $v, $fail) => Shop::slugTaken((string) $v) ? $fail(__('validation.unique', ['attribute' => $a])) : null`
**Regression test:** পুরোনো লিংক দিয়ে দোকান খুললে validation error, আর `/s/old` ৩০১-ই থাকে।

### V-03 · HIGH · ফাইল মোছার নির্ধারিত কাজ সার্ভারে চলে না

- **ফাইল:** `routes/console.php` (`files-prune`), `app/Services/Maintenance/FilePruner.php:36`
- **প্রমাণ:** লাইভে দেখা। `last_cron_at` = কখনো না; `crontab`-এ এই সাইটের কোনো লাইন নেই।

**কারণ ও ক্ষতি:** ২৪ ঘণ্টা পর গ্রাহকের ফাইল মোছার প্রতিশ্রুতি পুরোটা cron-এর ওপর। cron ছাড়া NID, জন্মনিবন্ধন ও ছবি চিরকাল সার্ভারে থাকবে, অসম্পূর্ণ আপলোড ডিস্ক ভরবে, আটকে যাওয়া প্রিন্ট কাজ ফিরবে না, মেয়াদের রিমাইন্ডার যাবে না। queue-ও না চললে গ্রাহকের নোটিশও যাবে না।

**সমাধান:** `docs/deploy-hostinger.md`-এর দুইটি cron লাইন hPanel-এ বসান, তারপর `php artisan dokanprint:doctor` চালিয়ে দেখুন। cron ১ ঘণ্টা বন্ধ থাকলে অ্যাডমিনকে ইমেইল পাঠানোর ব্যবস্থা রাখুন।

### V-04 · HIGH · প্রোডাকশনে SSLCommerz sandbox মোডে

- **ফাইল:** সার্ভারের `.env` (`SSLCOMMERZ_SANDBOX=true`), `config/services.php`, `app/Services/Billing/Gateways/SslcommerzGateway.php:102`
- **Route:** `POST /dashboard/billing/online`
- **CVSS 4.0 ভেক্টর:** `CVSS:4.0/AV:N/AC:L/AT:N/PR:L/UI:N/VC:N/VI:H/VA:N/SC:N/SI:N/SA:N`
- **প্রমাণ:** লাইভে দেখা: `sandbox=true` এবং store ID-র ঘর খালি নয়। sandbox-এ লেনদেন করে দেখা হয়নি।

**আক্রমণ:** sandbox-এর টেস্ট কার্ড সবার জানা। প্ল্যান যোগ হওয়ার পর যে কেউ টেস্ট কার্ডে "পেমেন্ট" করলে গেটওয়ে `VALID` বলবে এবং অ্যাপ আসল সাবস্ক্রিপশন চালু করবে, অথচ টাকা আসবে না।

**সমাধান:** আসল store ID/password ও `SSLCOMMERZ_SANDBOX=false` দিন। আসল অ্যাকাউন্ট না পাওয়া পর্যন্ত store ID খালি রাখুন। কোডে নিয়ম দিন: `isProduction()` হলে sandbox থাকলে `isConfigured()` = false।

### V-05 · MEDIUM · লগইন ছাড়া আপলোড দিয়ে ডিস্ক ভরা যায়

- **ফাইল:** `app/Http/Controllers/Customer/UploadController.php:73`, `app/Services/Uploads/ChunkedUploadService.php:66`
- **Route:** `POST /s/{shop}/uploads`
- **প্রমাণ:** কোড থেকে নিশ্চিত (লোড টেস্ট করা হয়নি)।

সীমা শুধু IP প্রতি: মিনিটে ২০টি নতুন আপলোড ও ৩০০টি ২ MB টুকরা, মানে এক IP থেকে মিনিটে প্রায় ৬০০ MB পর্যন্ত। দোকান প্রতি বা মোট কোনো সীমা নেই, আর এই route-এ Turnstile নেই (শুধু অর্ডারে আছে)। **একই হোস্টিংয়ে আপনার আরও সাইট আছে; কোটা ভরলে সেগুলোতেও লেখা বন্ধ হতে পারে।** V-03 থাকলে এই ফাইল মুছবেও না।

**সমাধান:** অসম্পূর্ণ আপলোডের মোট বাইটে দোকান প্রতি ও IP প্রতি সীমা, প্রথম টুকরায় Turnstile, ডিস্কে জায়গা কম থাকলে নতুন আপলোড বন্ধ, এবং upload TTL ১২০ থেকে ৩০ মিনিট।

### V-06 · MEDIUM · "পরিশোধিত" অবস্থা টাকার অঙ্কের সাথে মেলানো হয় না

- **ফাইল:** `app/Services/Payments/CustomerPayments.php:83,123,199`, `app/Http/Controllers/Customer/OrderController.php:93`
- **Route:** `GET /payments/bkash/callback`, `POST /o/{id}/items`
- **প্রমাণ:** দুই পথই টেস্টে প্রমাণিত।

1. **চেকআউটের পর দাম বাড়লে:** ৳৫-এর bKash চেকআউট শুরু, তারপর মোট ৳৫০০ হলো। ৳৫ দিলেই অর্ডার "পরিশোধিত"।
2. **পরিশোধের পর ফাইল যোগ:** দোকান "সমস্যা" জানালে গ্রাহক নতুন ফাইল দেয়। মোট ৳৩ → ৳৩০, তবু "পরিশোধিত"।

**ক্ষতি:** দোকান কম টাকা পেয়েও পুরো কাজ দিয়ে দেয়।
**সমাধান:** `callback()`-এ order সারি lock করে `$payment->amount >= $order->total` হলেই পরিশোধিত ধরুন। মোট বাড়লে মোট পরিশোধের সাথে তুলনা করে বাকি দেখান।

### V-07 · MEDIUM · এক অ্যাকাউন্টে যত খুশি ফ্রি ট্রায়াল

- **ফাইল:** `app/Http/Controllers/Dashboard/OnboardingController.php:34`, `app/Actions/Shops/CreateShop.php:60`
- **প্রমাণ:** টেস্টে প্রমাণিত: এক অ্যাকাউন্টে ৪টি দোকান, ৪টি ট্রায়াল।

ট্রায়াল শেষ হলে নতুন দোকান খুলে আবার ফ্রি চলে, তাই টাকা দেওয়ার দরকার হয় না। একাধিক দোকান রাখা বৈধ, কিন্তু প্রতিবার ট্রায়াল দেওয়া নয়।
**সমাধান:** ট্রায়াল শুধু মালিকের প্রথম দোকানে; পরের দোকান সাথে সাথে প্ল্যান কিনবে। একই যাচাই করা ফোনেও একবার। দোকান খোলায় throttle দিন।

### V-08 · MEDIUM · "শুধু প্রথম পেমেন্ট" কুপন বারবার চলে

- **ফাইল:** `app/Services/Billing/CheckoutService.php:59,65,173,186`
- **Route:** `POST /dashboard/billing/manual`, `POST /dashboard/billing/online`
- **প্রমাণ:** টেস্টে প্রমাণিত: এক দোকান ১০০% কুপন ৬ বার ব্যবহার করে মেয়াদ ২০৩২ পর্যন্ত নিয়েছে।

`hasPaid()` শুধু `amount > 0` পেমেন্ট গোনে, আর ১০০% কুপনে amount = 0। এছাড়া `max_uses` কোট করার সময় দেখা হয়, শেষ করার সময় নয়, তাই একসাথে অনেক অনুরোধে সীমা পার হতে পারে (এই অংশ কোড থেকে; পরীক্ষা হয়নি)।
**সমাধান:** এই কুপনে দোকানের যেকোনো Paid/Pending পেমেন্ট গুনুন। `complete()`-এ coupon সারি `lockForUpdate` করে সীমা আবার দেখুন।
**এখনকার জন্য:** ১০০% কুপনে সব সময় `max_uses` দিন।

### V-09 · MEDIUM · রিপোর্টের CSV-তে Excel formula ঢোকানো যায়

- **ফাইল:** `app/Http/Controllers/Dashboard/ReportController.php:84`
- **Route:** `GET /dashboard/reports/csv`
- **প্রমাণ:** টেস্টে প্রমাণিত: নাম `=HYPERLINK(...)` CSV-তে অপরিবর্তিত।

লগইন ছাড়া গ্রাহক নামের ঘরে formula লিখলে মালিকের Excel-এ সেটা চলে। ভুয়া লিংক বা তথ্য পাচার হতে পারে।
**সমাধান:** লেখার আগে মান `=`, `+`, `-`, `@`, tab বা CR দিয়ে শুরু হলে সামনে `'` বসান।

### V-10 · MEDIUM · লগইন, রেজিস্ট্রেশন ও পাসওয়ার্ড রিসেটে সীমা দুর্বল

- **ফাইল:** `app/Providers/FortifyServiceProvider.php:106`, `config/fortify.php`
- **Route:** `POST /login`, `/register`, `/forgot-password`
- **প্রমাণ:** রেজিস্টার ও রিসেটে পরপর ৪০টি অনুরোধে কোনো 429 নেই (টেস্টে প্রমাণিত)। লগইন অংশ কোড থেকে নিশ্চিত।

লগইনের সীমা শুধু "ইমেইল + IP" জুড়িতে। তাই এক IP থেকে হাজার ইমেইলে, বা অনেক IP থেকে এক ইমেইলে চেষ্টা আটকায় না। রেজিস্ট্রেশনে সীমা না থাকায় অন্যের ইমেইলে যাচাই মেইল পাঠিয়ে আপনার SMTP-র সুনাম নষ্ট করা যায়। রিসেট ফর্ম বলে দেয় ইমেইলটি আছে কি না।
**সমাধান:** লগইনে IP প্রতি (২০/মিনিট) ও ইমেইল প্রতি (২০/ঘণ্টা) আলাদা সীমা যোগ করুন, `/register` ও `/forgot-password`-এ ৫/মিনিট/IP ও Turnstile, আর রিসেটে সব সময় একই উত্তর।

### V-11 · MEDIUM · পাসওয়ার্ড বদলালেও অন্য ডিভাইসের লগইন থেকে যায়

- **ফাইল:** `app/Http/Controllers/Settings/SecurityController.php:56-58`, `bootstrap/app.php`
- **প্রমাণ:** কোড থেকে নিশ্চিত: `AuthenticateSession` বা `logoutOtherDevices` কোথাও নেই।

অ্যাকাউন্ট চুরি হলে মালিক পাসওয়ার্ড বদলেও চোরকে বের করতে পারেন না।
**সমাধান:** `bootstrap/app.php`-এ `$middleware->authenticateSessions()`, আর পাসওয়ার্ড বদল ও রিসেটের পর ওই ইউজারের বাকি `sessions` সারি মুছে `remember_token` বদলান।

### V-12 · MEDIUM · এজেন্ট তৈরির ধাপে supply-chain ঝুঁকি

- **ফাইল:** `.github/workflows/agent-release.yml:116,117,130`, `.github/workflows/tests.yml:74,77`
- **প্রমাণ:** কোড থেকে নিশ্চিত।

1. SumatraPDF নামানো হয় checksum ছাড়া, তারপর সই করা installer-এ ঢোকে।
2. `dtolnay/rust-toolchain@stable` ও `Swatinem/rust-cache@v2` চলমান tag। কেউ বদলালে সেই কোড সই করার key-র পাশে চলবে।
3. `SSH_PRIVATE_KEY` পুরো হোস্টিং অ্যাকাউন্টের, অর্থাৎ আপনার সব সাইটের।

**ক্ষতি:** auto-update দিয়ে সব দোকানের পিসিতে ক্ষতিকর কোড যেতে পারে।
**সমাধান:** সব action commit SHA-তে বাঁধুন; SumatraPDF-এর SHA-256 মিলিয়ে নিন; সই আলাদা job-এ, GitHub Environment-এর অনুমোদনসহ; সম্ভব হলে dokanprint-এর জন্য আলাদা হোস্টিং অ্যাকাউন্ট।

### V-13 · LOW · মালিক নিজের অ্যাকাউন্ট মুছতে পারেন না

`app/Http/Controllers/Settings/ProfileController.php:47-49`, `DELETE /settings/profile`। **টেস্টে প্রমাণিত:** `shops.owner_id`-র foreign key-তে আটকে ৫০০ error আসে, তার আগেই লগআউট হয়ে যায়। তথ্য মোছার অধিকার কাজ করে না।
**সমাধান:** দোকান থাকলে আগে দোকান হস্তান্তর বা মোছার ধাপ, ফাইলসহ; সফল হলে তারপর লগআউট।

### V-14 · LOW · ডেলিভারির পর অর্ডার বাতিল করে মাসিক সীমা এড়ানো

`app/Services/Billing/OrderUsage.php:27`, `POST /dashboard/orders/{order}/cancel`। **টেস্টে প্রমাণিত:** ডেলিভারি দেওয়া অর্ডার বাতিল করলে মাসের গণনা ১ থেকে ০ হয়।
**সমাধান:** প্রিন্ট বা ডেলিভারি হওয়া অর্ডার বাতিল হলেও গুনুন।

### V-15 · LOW · নিরাপত্তা header নেই

**লাইভে দেখা:** `Strict-Transport-Security`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` নেই; CSP শুধু `upgrade-insecure-requests`। HTTPS redirect আছে এবং cookie SameSite=Lax, তাই clickjacking-এর সুযোগ কম।
**সমাধান:** একটি middleware-এ header গুলো দিন। CSP প্রথমে `Report-Only`-তে চালান, কারণ WASM ও inline script আছে।

### V-16 · LOW · ছোট ফাইলে বিশাল মাপের ছবি

`app/Services/Cv/CvRenderer.php:58`, `app/Actions/CreateOrder.php:259`। **লোকালে মাপা:** ১১৫ KB-র ১১০০০×১১০০০ PNG খুলতে ২৪৮ MB memory লাগে (সার্ভারের সীমা ৫১২ MB)। কয়েকটি একসাথে এলে সাইট ধীর বা ৫০০ error হতে পারে।
**সমাধান:** খোলার আগে `getimagesize()` দিয়ে সর্বোচ্চ প্রায় ৪ কোটি পিক্সেল।

### V-17 · LOW · Telegram token log-এ যেতে পারে

`app/Services/Channels/Telegram/TelegramClient.php:50`। token URL-এর path-এ থাকে। সংযোগ ব্যর্থ হলে Laravel-এর error বার্তায় পুরো path আসে (নকল token দিয়ে **লোকালে প্রমাণিত**) এবং `report($e)` তা log-এ লেখে। লাইভে `LOG_LEVEL=debug` এবং একটাই log ফাইল, যা নিজে মোছে না।
**সমাধান:** এখানে exception ধরে token বাদ দিয়ে নতুন বার্তা দিন। `LOG_LEVEL=warning`, `LOG_STACK=daily`।

### V-18 · LOW · এজেন্ট HTTP সার্ভার ও যেকোনো সাইটের script মেনে নেয়

`agent/src-tauri/tauri.conf.json:25` (`script-src ... https: http:`), `agent/src-tauri/src/lib.rs` (`pair`)। ডিফল্ট ঠিকানা HTTPS। কেউ `http://` লিখলে device token খোলা অবস্থায় যায়, আর ওই নেটওয়ার্কের কেউ script ঢোকাতে পারে।
**সমাধান:** release build-এ localhost ছাড়া `http://` বাতিল; CSP-তে শুধু `https://dokanprint.com`।

### V-19 · LOW · সুপার অ্যাডমিনে 2FA বাধ্যতামূলক নয়

`app/Http/Middleware/EnsureSuperAdmin.php:14`, `app/Http/Controllers/Admin/ShopController.php:129`। এক পাসওয়ার্ডেই সব দোকানে "মালিক হিসেবে ঢোকা" ও পেমেন্ট অনুমোদন করা যায়।
**সমাধান:** অ্যাডমিন route-এ 2FA বা passkey চালু থাকা বাধ্যতামূলক; impersonate ও অনুমোদনে `password.confirm`। **আজই নিজের অ্যাকাউন্টে 2FA চালু করুন।**

### V-20 · LOW · `.env` ফাইলের permission ঢিলা

**লাইভে দেখা:** `.env` ও `laravel.log` = `644`; home = `710`। একই ইউজারে আপনার অন্য সাইটও চলে, তাই তার একটি হ্যাক হলে এই সাইটের `.env`-ও পড়া যাবে, permission বদলেও।
**সমাধান:** `chmod 600 .env`; অন্য সাইটগুলো আপডেট রাখুন; স্থায়ী সমাধান আলাদা হোস্টিং।

### V-21 · LOW · ভুল ফাইল দিলেও অর্ডারের অবস্থা বদলে যায়

`app/Http/Controllers/Customer/OrderController.php:93`। `addItems` আপলোড যাচাইয়ের আগেই অবস্থা "Processing" করে। ভুল `upload_id` দিলে দোকানের "সমস্যা" চিহ্ন হারিয়ে যায়। (কোড থেকে নিশ্চিত)
**সমাধান:** ফাইল যোগ সফল হওয়ার পর, একই transaction-এ অবস্থা বদলান।

### INFO

| # | বিষয় | জায়গা |
|---|---|---|
| I-1 | পুরো User মডেল নিজের ব্রাউজারে যায় (গোপন ঘরগুলো লুকানো) | `HandleInertiaRequests.php:54`; দরকারি ঘরগুলোই পাঠান |
| I-2 | `local` disk-এ `serve => true`, ব্যবহার হয় না (signed URL ছাড়া ৪০৪) | `config/filesystems.php:36`; `false` করুন |
| I-3 | `npm audit`: ২টি high (`protobufjs` ← `onnx-proto`) | শুধু build-এ লাগে, ব্রাউজারে যায় না; production dependency-তে ০টি |
| I-4 | `X-Powered-By: PHP/8.3.37` দেখা যায় | hPanel-এ `expose_php = Off` |
| I-5 | SSLCommerz-এর `risk_level` দেখা হয় না | ঝুঁকিপূর্ণ পেমেন্ট Pending রেখে হাতে দেখুন |

### সন্দেহ করেছিলাম, কিন্তু সমস্যা নয়

- **CDN-এর পেছনে সবার IP এক দেখানো:** না। session-এ আলাদা আলাদা IP আসে, আর নকল `X-Forwarded-For`, `X-Real-IP` ও `CF-Connecting-IP` মানা হয় না।
- **Session cookie:** লাইভে `Secure`, `HttpOnly`, `SameSite=Lax` আছে।
- **ডেভেলপার route** (`_inertia/devtools`): লাইভে ৪০৪।
- **`Access-Control-Allow-Origin: *`:** শুধু `/api`-তে; সেখানে cookie চলে না, token লাগে।

---

## C. চেকলিস্ট

| বিষয় | ফল | মন্তব্য |
|---|---|---|
| পাসওয়ার্ড নীতি ও hash | PASS | ১২+ অক্ষর, ফাঁস হওয়া পাসওয়ার্ড বাতিল, bcrypt |
| ইমেইল যাচাই | PASS | ড্যাশবোর্ডের সব route `verified` |
| লগইন brute-force | FAIL | V-10 |
| Session বাতিল | FAIL | V-11 |
| 2FA ও passkey | NEEDS REVIEW | আছে, অ্যাডমিনে বাধ্যতামূলক নয় (V-19) |
| IDOR ও দোকান আলাদা রাখা | PASS | অন্য দোকানের ID দিয়ে ৪৯টি route চেষ্টা: সব ৪০৩/৪০৪ |
| অ্যাডমিন route | PASS | মালিক হিসেবে সব route চেষ্টা: সব বন্ধ |
| Mass assignment | PASS | `is_super_admin`, `email_verified_at` বসানো যায়নি |
| SQL injection | PASS | raw SQL-এ ব্যবহারকারীর লেখা শুধু binding দিয়ে যায় |
| XSS | PASS | `v-html` শুধু সার্ভারের বানানো QR-এ; Blade-এ escape আছে |
| CSRF | PASS | ছাড় শুধু webhook ও gateway-তে, সেগুলো আলাদাভাবে যাচাই হয় |
| Command injection (সার্ভার) | PASS | `exec`-জাতীয় কিছু নেই |
| Command injection (এজেন্ট) | PASS | argument আলাদা যায়, PowerShell-এ quote escape আছে |
| Path traversal | PASS | UUID নাম; কাউন্টার ফোল্ডারে canonical path যাচাই |
| Open redirect | PASS | বাইরের ঠিকানা শুধু gateway থেকে |
| SSRF | PASS | ব্যবহারকারীর দেওয়া URL-এ সার্ভার যায় না |
| ফাইলের ধরন যাচাই | PASS | বিষয়বস্তু দেখে MIME |
| ফাইলের ভেতরের বিপদ | FAIL | V-01, V-16 |
| ফাইল প্রাইভেট রাখা | PASS | `storage/`, `.env`, `.git`, `vendor/` খোলে না |
| ফাইল মোছা | FAIL | V-03 |
| ডাটাবেসে গোপন তথ্য | PASS | bKash ও WhatsApp তথ্য encrypted, token hash করা |
| ডাটাবেস permission | PASS | শুধু নিজের ডাটাবেসে অধিকার |
| Telegram/WhatsApp webhook | PASS | secret/signature যাচাই; নকল অনুরোধ বাতিল হয়েছে |
| SSLCommerz callback | PASS | gateway থেকে আবার যাচাই: tran_id, অঙ্ক, মুদ্রা |
| SSLCommerz কনফিগ | FAIL | V-04 |
| গ্রাহকের পেমেন্ট | FAIL | V-06 |
| ট্রায়াল, কুপন, সীমা | FAIL | V-07, V-08, V-14 |
| Dashboard/API rate limit | NEEDS REVIEW | বেশিরভাগ ঠিক; আপলোডে V-05 |
| CSV export | FAIL | V-09 |
| HTTPS ও cookie | PASS | http → https; cookie ঠিক |
| নিরাপত্তা header | FAIL | V-15 |
| `APP_DEBUG` / `APP_ENV` | PASS | `false` / `production` |
| Log | FAIL | V-17 |
| PHP dependency | PASS | `composer audit`: ০ |
| JS dependency | PASS | production-এ ০; I-3 দেখুন |
| Git-এ গোপন তথ্য | PASS | পাওয়া যায়নি (phpunit-এর টেস্ট key ছাড়া) |
| এজেন্ট auto-update | PASS | সই যাচাই করে, তারপর বসায় |
| CI/CD | FAIL | V-12 |
| `/broadcasting`, GraphQL, OAuth | NOT APPLICABLE | নেই |

### হোস্টিং পর্যায়ে আপনাকে দেখতে হবে

- cron ও queue চালু (V-03)
- **backup:** ডাটাবেস ও `.env`-এর backup আছে কি না, restore করে দেখা
- `.env` permission (V-20), `expose_php` (I-4), HSTS
- hPanel ও GitHub অ্যাকাউন্টে 2FA
- GitHub-এ `main` branch protection, `SSH_HOST_KEY` secret
- একই অ্যাকাউন্টের অন্য সাইটগুলোর আপডেট

### যা চালানো হয়েছে

- প্রমাণ-টেস্ট: ১৩টি, in-memory SQLite-এ। একটিতে প্রথমে আমার টেস্ট-ডেটার ভুল ছিল; ঠিক করার পর সবগুলোর ফল ওপরে। ফাইলটি repo থেকে মুছে দেওয়া হয়েছে।
- নিজস্ব টেস্ট স্যুট: Pest ৩৫৬টি ও Vitest ৬৮টি, সব পাস।
- `composer audit`, `npm audit`, route তালিকা, git ইতিহাসে গোপন তথ্য খোঁজা।

### NOT TESTED

| বিষয় | কারণ |
|---|---|
| আসল Word-এ ম্যাক্রো চলা | এই পিসিতে Word নেই |
| আসল বা sandbox পেমেন্ট | আসল সেবায় লেনদেন না করার নির্দেশ |
| Gateway ও webhook key আসল কি না | লাইভে key সংক্রান্ত বাড়তি চেকের অনুমতি মেলেনি |
| অ্যাডমিন অ্যাকাউন্টে 2FA চালু কি না | একই কারণ |
| একসাথে অনেক অনুরোধ (race), লোড টেস্ট | লাইভে ঝুঁকিপূর্ণ; SQLite-এ MySQL-এর lock বোঝা যায় না |
| `cargo audit` | এই পিসিতে Rust নেই |
| PHPStan/Larastan | প্রকল্পে নেই |
| GitHub ও hPanel সেটিং, backup | প্রবেশাধিকার নেই |

---

## D. ঠিক করার ক্রম

**অগ্রাধিকার ১: দোকান নেওয়ার আগে**

1. V-01: Word ম্যাক্রো বন্ধ করে এজেন্টের নতুন সংস্করণ
2. V-02: পুরোনো লিংক রক্ষা
3. V-03: cron ও queue চালু (হোস্টিং)
4. V-04: SSLCommerz live key, বা আপাতত বন্ধ (হোস্টিং)
5. V-19: নিজের অ্যাডমিন অ্যাকাউন্টে 2FA

**অগ্রাধিকার ২: টাকা নেওয়া শুরুর আগে**

6. V-06, V-07, V-08: পেমেন্ট, ট্রায়াল, কুপন
7. V-05: আপলোডের সীমা
8. V-10, V-11: লগইনের সীমা ও session
9. V-09: CSV

**অগ্রাধিকার ৩: প্রথম মাসে**

10. V-12: CI/CD শক্ত করা
11. V-13, V-14, V-15, V-16, V-17, V-21

**অগ্রাধিকার ৪: দীর্ঘমেয়াদি**

12. V-18, V-20 (আলাদা হোস্টিং), I-1 থেকে I-5
13. CI-তে `composer audit`, `npm audit --omit=dev`, `cargo audit`, Larastan; বছরে একবার বাইরের কাউকে দিয়ে পরীক্ষা

---

## E. চূড়ান্ত মূল্যায়ন

### NOT READY

**আটকে রাখা বিষয়:**

1. **V-01:** যে কেউ Word ফাইল পাঠিয়ে দোকানের পিসিতে কোড চালাতে পারে
2. **V-02:** ছাপানো QR-এর গ্রাহক অন্যের দোকানে চলে যেতে পারে
3. **V-03:** গ্রাহকের NID ও ছবি মোছা হচ্ছে না
4. **V-04:** টেস্ট কার্ডে আসল সাবস্ক্রিপশন

**এই চারটি ঠিক হলে CONDITIONALLY READY:** অল্প কয়েকটি পরিচিত দোকান নিয়ে শুরু করা যাবে। অগ্রাধিকার ২ শেষ হলে এবং backup যাচাই হলে READY FOR PRODUCTION বিবেচনা করা যাবে।
