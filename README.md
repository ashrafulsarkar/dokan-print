# DokanPrint

কম্পিউটার/প্রিন্টের দোকানের জন্য অটো-প্রিন্ট সার্ভিস। কাস্টমার QR স্ক্যান করে ফাইল বা ছবি পাঠান, দোকানের কম্পিউটারে চলা প্রিন্ট এজেন্ট নিজে থেকে প্রিন্ট করে। পুরো স্পেসিফিকেশন: [`docs/SPEC.md`](docs/SPEC.md)।

```
app/      Laravel 13 + Inertia 3 + Vue 3 (TypeScript) — ওয়েব অ্যাপ, API, Photo Engine
agent/    প্রিন্ট এজেন্ট — core/ (Rust লাইব্রেরি + CLI), src-tauri/ (Tauri 2 tray app), src/ (Vue UI)
push/     Cloudflare Worker: নতুন অর্ডারের খবর সাথে সাথে (docs/push-cloudflare.md)
docs/     স্পেসিফিকেশন, Hostinger ডিপ্লয় গাইড, সিদ্ধান্তের তালিকা
.github/  CI (tests), Hostinger auto-deploy, Windows এজেন্ট রিলিজ
```

## লোকাল সেটআপ (ওয়েব অ্যাপ)

দরকার: PHP 8.3+ (`gd`, `zip`, `mbstring`, `fileinfo`, `pdo_sqlite`), Composer 2, Node 22।

```bash
cd app
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed     # ডেমো দোকান, ৩টা প্ল্যান, প্রিসেট, অ্যাডমিন, নমুনা অর্ডার
npm install
npm run build                         # অথবা ডেভেলপমেন্টে: composer dev
php artisan serve
```

| | |
|---|---|
| কাস্টমার পেজ | http://127.0.0.1:8000/s/demo |
| দোকানদার | `owner@dokanprint.test` / `password` → http://127.0.0.1:8000/dashboard |
| সুপার অ্যাডমিন | `admin@dokanprint.test` / `password` |
| সার্ভার চেক | `php artisan dokanprint:doctor` |

লোকালে scheduler চালাতে: `php artisan schedule:work` (অথবা প্রতি মিনিটে `schedule:run`)।

### টেস্ট

```bash
cd app
composer ci:check        # Pint, Vite+ lint/format, vue-tsc, Vitest (Photo Engine), Pest
php artisan test         # শুধু Pest
npm run test:js          # শুধু Vitest

# ব্রাউজার e2e (Playwright/Chromium) — অ্যাপ চালু থাকতে হবে (migrate:fresh --seed + serve)
node tests/e2e/customer-flow.mjs           # Pixel 5, ৪x CPU থ্রটল, ১৫ সেকেন্ডের মধ্যে টোকেন
(cd ../agent && cargo build -p dokanprint-agent-core)
AGENT_BIN=../agent/target/debug/dokanprint-agent node tests/e2e/agent-flow.mjs
                                            # আপলোড → এজেন্ট pair → প্রিন্ট (dry-run) → "রেডি" → ডেলিভারি
AGENT_BIN=../agent/target/debug/dokanprint-agent node tests/e2e/phase2-flow.mjs
                                            # ফেজ ২: PDF জোড়া, কার্ড কপি, mask brush, সার্ভিস, বাকি, রাখা ছবি
                                            # (queue worker চালু থাকতে হবে: php artisan queue:work)
node tests/e2e/phase3-flow.mjs              # ফেজ ৩: প্রাইসিং টগল, বিকাশ TrxID → অ্যাডমিন অনুমোদন, ইনভয়েস, মালিক হিসেবে লগইন
node tests/e2e/phase4-flow.mjs              # ফেজ ৪: ডিরেক্টরি, এলাকার পেজ, sitemap, কাস্টমারের বিকাশ TrxID → দোকানের কনফার্ম
node tests/e2e/phase5-flow.mjs              # ফেজ ৫: কাউন্টার, ব্র্যান্ডের রং, CV প্রিভিউ ও পাঠানো, PWA অফলাইন পেজ
node tests/e2e/site-flow.mjs                # পাবলিক পেজ: ৩৬০px আর ডেস্কটপ, মোবাইল মেনু, FAQ, ভাষা বদল
```

### বিলিং (ফেজ ৩)

- প্রাইসিং পেজ: http://127.0.0.1:8000/pricing · দোকানের বিলিং: `/dashboard/billing` · সুপার অ্যাডমিন প্যানেল: `/admin`
- ম্যানুয়াল বিকাশ/নগদ নম্বর আর রেফারেলের দিন সেট করুন `/admin/settings`-এ।
- অনলাইন পেমেন্ট (SSLCommerz): `.env`-এ `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`, `SSLCOMMERZ_SANDBOX=true` (লাইভে `false`)। না দিলে বিলিং পেজে শুধু ম্যানুয়াল পেমেন্ট দেখায়। IPN URL: `/payments/sslcommerz/ipn`।
- মেয়াদ, গ্রেস আর রিমাইন্ডার ঘণ্টায় একবার scheduler-এ চলে (`billing-tick`)।

### QR কোড আর দোকানের লিংক

- QR-এ থাকে `APP_URL/s/<দোকানের-লিংক>`। লাইভে `.env`-এ `APP_ENV=production` আর `APP_URL=https://আপনার-ডোমেইন` দিন, তাহলে QR আর পোস্টার সবসময় এই ঠিকানা দিয়ে তৈরি হবে। ডোমেইন বদলালে পোস্টার আবার প্রিন্ট করতে হবে।
- দোকান প্রোফাইলে লিংক বদলালে পুরোনো লিংক নতুনটায় চলে যায় (301), তাই আগে ছাপানো QR কাজ করতে থাকে।

### ডিরেক্টরি, Telegram, WhatsApp, কাস্টমারের বিকাশ (ফেজ ৪)

- ডিরেক্টরি: `/shops`, `/shops/{জেলা}`, `/shops/{জেলা}/{উপজেলা}`, দোকানের পেজ `/shop/{slug}`, আর `/sitemap.xml` ও `/robots.txt`। দোকান দেখাতে প্রোফাইলে "ডিরেক্টরিতে দেখান" চালু করুন।
- **Telegram (পুরো প্ল্যাটফর্মের একটা বট):** @BotFather থেকে বট বানিয়ে `.env`-এ `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, `TELEGRAM_WEBHOOK_SECRET` (১৬+ অক্ষর) দিন, তারপর `php artisan telegram:webhook` চালান (APP_URL https হতে হবে)। প্রতিটা দোকানের লিংক `t.me/<bot>?start=<slug>`, দেখা যায় "Telegram ও WhatsApp" পেজে, কাস্টমার পেজে আর QR পোস্টার পেজে।
- **WhatsApp Cloud API:** Meta Tech Provider অনুমোদনের পর `.env`-এ `META_APP_ID`, `META_APP_SECRET`, `WHATSAPP_CONFIG_ID` (Embedded Signup configuration), `WHATSAPP_VERIFY_TOKEN` দিন। Meta অ্যাপের webhook URL: `https://<domain>/channels/whatsapp/webhook`, field `messages` সাবস্ক্রাইব করুন। ২৪ ঘণ্টা পরে "রেডি" জানাতে অনুমোদিত template লাগে: `WHATSAPP_TEMPLATE_READY` (body-তে {{1}} = টোকেন, {{2}} = দোকান), একইভাবে `_NEEDS_CUSTOMER`, `_CANCELLED`। এগুলো না দিলে দোকানদার "শিগগির আসছে" দেখেন।
- **কাস্টমারের বিকাশ:** দোকানদার `/dashboard/shop/payments`-এ নিজের বিকাশ নম্বর আর/অথবা বিকাশ মার্চেন্ট (Tokenized Checkout) তথ্য দেন। টাকা সরাসরি দোকানের অ্যাকাউন্টে যায়। প্ল্যানে `online_payment` লাগে।
- Telegram আর WhatsApp-এর ফাইল আর "রেডি" বার্তা queue-তে চলে, তাই `php artisan queue:work` চালু রাখুন।

### SMS, কাউন্টার, ব্র্যান্ডিং, CV, মোবাইল অ্যাপ (ফেজ ৫)

> SMS, WhatsApp আর Telegram আপাতত বন্ধ রাখা হয়েছে। নিচের key বা টোকেন `.env`-এ দিলেই সেটা চালু হয়, আর তখনই পাবলিক পেজ, দাম পেজ আর ড্যাশবোর্ডে দেখাতে শুরু করে। একটা একটা করে চালু করা যায়। `.env` বদলানোর পর `php artisan config:cache` চালান।

- **SMS (BulkSMSBD, খরচ প্ল্যাটফর্মের):** `.env`-এ `BULKSMSBD_API_KEY` আর `BULKSMSBD_SENDER_ID` দিন। না দিলে SMS কোথাও দেখায় না। প্রতিটা প্ল্যানের মাসিক সীমা `/admin/plans`-এ (`sms_per_month`)। দোকানদার "Telegram ও WhatsApp" পেজে SMS বন্ধ/চালু করতে পারেন আর এই মাসের ব্যবহার দেখতে পারেন।
- **কাউন্টার:** `/dashboard/shop/counters` (বিজনেস প্ল্যান)। দুটো কাউন্টার হলে চালু হয়। প্রতিটার QR প্রিন্ট করে কাউন্টারে লাগান, আর "প্রিন্ট এজেন্ট" পেজে প্রতিটা কম্পিউটারকে তার কাউন্টার দিন।
- **ব্র্যান্ডিং:** প্রোফাইল পেজে লোগো আর রং (বিজনেস প্ল্যান)। কাস্টমার পেজ, স্ট্যাটাস পেজ আর QR পোস্টারে দেখায়।
- **CV বিল্ডার:** কাস্টমার `/s/{slug}/cv`, দোকান `/dashboard/cv`। বন্ধ করতে "দাম ও ডিফল্ট" পেজ।
- **মোবাইল অ্যাপ (PWA):** ফোনের Chrome-এ ড্যাশবোর্ড খুলে সাইডবারের "অ্যাপ ইনস্টল করুন" চাপুন (আইফোনে Safari → Share → Add to Home Screen)। ইনস্টলের জন্য সাইট https-এ থাকতে হবে।

### পাবলিক পেজ

- হোম `/`, `/features`, `/pricing`, `/faq`, `/about`, `/contact`, `/privacy`, `/terms`, `/refund`। লেখা বদলাতে `lang/bn/site.php` আর `lang/en/site.php` এডিট করুন (দুটোতে একই key রাখতে হবে)।
- যোগাযোগের তথ্য আর প্রতিষ্ঠানের নাম দিন `/admin/settings`-এর "যোগাযোগের তথ্য" অংশে। ফুটার, যোগাযোগ পেজ আর নীতিমালার পেজে দেখাবে।
- গোপনীয়তা নীতি, শর্তাবলি আর রিফান্ড নীতি খসড়া। লাইভের আগে যাচাই করে নিন (`docs/decisions.md` ৮১)।

## প্রিন্ট এজেন্ট

### টেস্ট ও CLI

```bash
cd agent
cargo test                 # core: SumatraPDF/CUPS আর্গুমেন্ট, dry-run, কনফিগ, কাউন্টার ফোল্ডার
cargo test --workspace     # Tauri অ্যাপসহ (Linux-এ WebKitGTK লাগবে, নিচে দেখুন)

# হেডলেস CLI — একই worker, প্রিন্টার ছাড়া টেস্টের জন্য dry-run
cargo run -p dokanprint-agent-core -- pair --server http://127.0.0.1:8000 --code ABCD2345
cargo run -p dokanprint-agent-core -- run --dry-run /tmp/printed      # §9.6
cargo run -p dokanprint-agent-core -- run --once --dry-run /tmp/printed
cargo run -p dokanprint-agent-core -- counter --print                 # কাউন্টার ফোল্ডারের ফাইল → অর্ডার
```

`DOKANPRINT_HOME` দিয়ে কনফিগ ফোল্ডার বদলানো যায় (একই পিসিতে একাধিক এজেন্ট/টেস্ট)।

### Tauri অ্যাপ বিল্ড

```bash
cd agent
npm install
# Linux-এ একবার: sudo apt install libwebkit2gtk-4.1-dev libayatana-appindicator3-dev librsvg2-dev libxdo-dev
npx tauri dev                         # ডেভেলপমেন্ট
npx tauri build --bundles nsis        # Windows ইনস্টলার (Windows-এ)
```

Windows ইনস্টলারে `SumatraPDF.exe` থাকে (`src-tauri/resources/`)। রিলিজ workflow নিজে ডাউনলোড করে বসায়। হাতে বানালে ফাইলটা সেখানে রাখুন।

রিলিজ নিজে থেকে হয়: `main`-এ push করার পর `tests` পাস করলে, আর এজেন্টের কোড বদলে থাকলে, `.github/workflows/agent-release.yml` Windows ইনস্টলার বানিয়ে সাইন করে সার্ভারে তোলে (`https://<domain>/agent/DokanPrint-Agent-Setup.exe`)। ভার্সন নম্বরও নিজে বাড়ে। দোকানের এজেন্ট `agent/latest.json` দেখে নতুন ভার্সন নামায়, আর প্রিন্ট না চললে নিজে ইনস্টল করে আবার চালু হয়। GitHub secret লাগে: deploy-এর SSH secrets আর `TAURI_SIGNING_PRIVATE_KEY`। এই key হারালে আগে ইনস্টল করা এজেন্ট আর অটো-আপডেট পাবে না, তাই ব্যাকআপ রাখুন।

## Hostinger-এ ডিপ্লয়

বিস্তারিত: [`docs/deploy-hostinger.md`](docs/deploy-hostinger.md)। সংক্ষেপে:

- পুরো Laravel অ্যাপ থাকবে `~/domains/<domain>/public_html`-এ। [`app/.htaccess`](app/.htaccess) সব request `public/`-এ পাঠায়, তাই `.env` আর কোড বাইরে থেকে দেখা যায় না।
- অ্যাসেট (public/build, MediaPipe) GitHub Actions-এ বিল্ড হয়। সার্ভারে Node লাগে না।
- সার্ভারে SSH দিয়ে চলে: `composer install --no-dev -o`, `migrate --force`, `config/route/view:cache`। `storage:link` লাগে না। PHP শুধু `public/sig` ফোল্ডারে লেখে।
- hPanel → Cron Jobs-এ প্রতি মিনিটে দুই লাইন:
  ```
  /opt/alt/php83/usr/bin/php /home/<user>/domains/<domain>/public_html/artisan schedule:run
  /opt/alt/php83/usr/bin/php /home/<user>/domains/<domain>/public_html/artisan queue:work --stop-when-empty --max-time=50 --tries=3
  ```
- `main`-এ push করার পর `tests` পাস করলে `.github/workflows/deploy.yml` অটো-ডিপ্লয় করে (secrets আর `DEPLOY_ENABLED` ভেরিয়েবল সেট করার পর)।
