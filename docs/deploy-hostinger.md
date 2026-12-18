# Hostinger শেয়ার্ড হোস্টিং-এ ডিপ্লয়

স্পেক §3.1 আর §18-8 অনুযায়ী। কোনো স্থায়ী প্রসেস নেই, `exec`/`proc_open` লাগে না, Node সার্ভারে লাগে না।

## ১. hPanel-এ আগে যা দেখে নেবেন

- PHP **8.3 বা 8.4**। এক্সটেনশন: `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `zip`।
- SSH চালু (hPanel → Advanced → SSH Access), Composer আছে (`composer -V`)।
- একটা MySQL ডাটাবেস + ইউজার (hPanel → Databases)। অ্যাপ থেকে host `127.0.0.1` বা `localhost`।
- Cron Jobs প্রতি মিনিটে চালানো যায়।
- SMTP (ইমেইল) — পরের ফেজে লাগবে।
- Hostinger CDN চালু থাকলে `/sig/` পাথ CDN cache থেকে বাদ দিন (signal ফাইল কখনো cache হওয়া চলবে না)।

## ২. ফোল্ডার কাঠামো

```
~/domains/<domain>/public_html/   ← পুরো Laravel অ্যাপ (app/ ফোল্ডারের ভেতরের সব)
├── .htaccess        ← সব request public/-এ পাঠায়, তাই বাকি ফাইল বাইরে থেকে দেখা যায় না
├── .env             ← শুধু সার্ভারে, git-এ নয়
├── storage/         ← আপলোড, লগ, ক্যাশ (ডিপ্লয়ে হাত দেওয়া হয় না)
└── public/
    ├── build/       ← Vite অ্যাসেট (GitHub Actions-এ বিল্ড)
    ├── models/ mediapipe/  ← Photo Engine মডেল ও WASM
    └── sig/         ← signal ফাইল — PHP শুধু এখানেই লেখে
```

`storage:link` লাগে না: লোগো, আপলোড, প্রিন্ট ফাইল `storage/app/private`-এ থাকে, আর দেওয়া হয় অনুমতি যাচাই করা route দিয়ে।

## ৩. প্রথমবার সেটআপ

ডিপ্লয় শুধু `SSH_PATH` secret-এর ফোল্ডারে কাজ করে, একই অ্যাকাউন্টের অন্য সাইটে হাত দেয় না। পাথটা `/dokanprint.com/public_html` দিয়ে শেষ না হলে ডিপ্লয় শুরুই হয় না। ফোল্ডারে আগে থেকে অন্য ফাইল থাকলে ডিপ্লয় কিছু না মুছে থেমে যায়: ব্যাকআপ নিয়ে ফোল্ডার খালি করে আবার চালান। এই ফোল্ডারের ভেতরে হাতে অন্য কিছু (যেমন সাবডোমেইনের ফোল্ডার) রাখবেন না, পরের ডিপ্লয়ে মুছে যাবে।

অন্য সাইটের PHP ভার্সনে হাত না দিতে hPanel-এ শুধু dokanprint.com-এর PHP 8.3 করুন। SSH-এ `php -v` পুরোনো দেখালে আগে চালান: `export PATH=/opt/alt/php83/usr/bin:$PATH`।

প্রথমে GitHub Actions থেকে ডিপ্লয় চালান (নিচে ৫ দেখুন)। ফাইল আপলোড হয়ে "Create .env first" বলে থামবে। তারপর SSH-এ:

```bash
cd ~/domains/<domain>/public_html
cp .env.example .env
nano .env
```

`.env`-এ যা বসাবেন:

```dotenv
APP_NAME=DokanPrint
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<domain>
APP_LOCALE=bn
APP_TIMEZONE=Asia/Dhaka

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=u123_dokanprint
DB_USERNAME=u123_dokanprint
DB_PASSWORD=...

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

# ইমেইল (hPanel → Emails থেকে SMTP তথ্য); না দিলে ইমেইল শুধু লগে লেখা হয়
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=no-reply@<domain>
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@<domain>

# log: প্রতিদিন নতুন ফাইল, শুধু সতর্কতা ও ভুল
LOG_STACK=daily
LOG_LEVEL=warning

# SSLCommerz: আসল অ্যাকাউন্ট না হওয়া পর্যন্ত id ফাঁকা রাখুন। sandbox true থাকলে লাইভ সাইটে
# অনলাইন পেমেন্ট দেখায় না।
SSLCOMMERZ_STORE_ID=
SSLCOMMERZ_STORE_PASSWORD=
SSLCOMMERZ_SANDBOX=false
```

তারপর:

```bash
export PATH="/opt/alt/php83/usr/bin:$PATH"   # এই সেশনে PHP 8.3
cd ~/domains/<domain>/public_html
chmod 600 .env
composer install --no-dev -o
php artisan key:generate
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
mkdir -p public/sig && chmod 755 public/sig
php artisan db:seed --force      # শুধু প্রথমবার: প্ল্যান আর প্রিসেট
php artisan dokanprint:doctor    # সব সবুজ কি না দেখুন (cron প্রথম মিনিট পর সবুজ হবে)
```

সুপার অ্যাডমিন: সাইটে রেজিস্টার করে phpMyAdmin-এ চালান `UPDATE users SET is_super_admin = 1 WHERE email = '...';` তারপর সেটিংস → নিরাপত্তা থেকে টু-ফ্যাক্টর বা পাসকি চালু করুন; না করলে লাইভ সাইটে অ্যাডমিন প্যানেল খোলে না।

`.env` পরে বদলালে `php artisan config:cache` চালান, নইলে নতুন মান ধরে না।

শেষে `https://<domain>/.env` খুলে দেখুন। 404 বা 403 আসতে হবে, ফাইলের লেখা নয়।

## ৪. Cron (hPanel → Advanced → Cron Jobs, প্রতি মিনিটে)

```
/opt/alt/php83/usr/bin/php /home/<user>/domains/<domain>/public_html/artisan schedule:run
/opt/alt/php83/usr/bin/php /home/<user>/domains/<domain>/public_html/artisan queue:work --stop-when-empty --max-time=50 --tries=3
```

Scheduler-এ শুধু `Schedule::call()` ব্যবহার করা হয়েছে (`Schedule::command()` ভেতরে `proc_open` চালায়): cron-heartbeat, আটকে থাকা প্রিন্ট job আবার লাইনে দেওয়া (প্রতি মিনিটে), ফাইল মোছা (প্রতি ঘণ্টায়)।

## ৫. GitHub Actions দিয়ে অটো-ডিপ্লয়

রিপোজিটরি → Settings → Secrets and variables → Actions:

| ধরন | নাম | মান |
|---|---|---|
| Secret | `SSH_HOST` | hPanel → SSH Access-এর IP |
| Secret | `SSH_PORT` | সাধারণত `65002` |
| Secret | `SSH_USERNAME` | `u123456789` |
| Secret | `SSH_PRIVATE_KEY` | ডিপ্লয়ের জন্য বানানো private key (public key hPanel-এ যোগ করুন) |
| Secret | `SSH_HOST_KEY` | সার্ভারের public key, `ssh-ed25519 AAAA...`। সার্ভারটা আসলেই আমাদের কি না মেলাতে লাগে। Hostinger সাইট অন্য সার্ভারে সরালে বদলাতে হবে। নতুন মান: `ssh-keyscan -t ed25519 -p 65002 <SSH_HOST>`-এর লাইন থেকে `ssh-ed25519`-সহ বাকি অংশ |
| Secret | `SSH_PATH` | সাইটের ফোল্ডারের পুরো পাথ: `/home/u123456789/domains/dokanprint.com/public_html` |
| Secret | `TAURI_SIGNING_PRIVATE_KEY` | এজেন্টের আপডেট সাইন করার private key (ব্যাকআপ রাখুন) |
| Variable | `DEPLOY_ENABLED` | `true` (সেট করলে `main`-এ push-এর পর `tests` পাস হলে ডিপ্লয়) |

Workflow (`.github/workflows/deploy.yml`) যা করে:

1. `tests` workflow-এর বানানো `production-build` artifact নামায় (`public/build`, `mediapipe`, `vendor`), আর বড় ছবির মডেলটা cache থেকে নেয়। এখানে নতুন করে বিল্ড হয় না। হাতে চালালে `main`-এর শেষ সফল `tests` রানের artifact নেয় (৩ দিন রাখা হয়; পুরোনো হলে আগে `tests` আবার চালান)।
2. `rsync` দিয়ে পুরো `app/` ফোল্ডার `public_html/`-এ পাঠায়। সার্ভারের `.env`, `storage`, `vendor` আর signal ফাইল অক্ষত থাকে।
3. SSH-এ (কমান্ডগুলো `deploy.yml`-এর ভেতরেই লেখা) চালায়। সব কমান্ড `nice -n 19` দিয়ে চলে, যাতে চলমান সাইট আর এজেন্ট আগে CPU পায়। ভারী কাজে অ্যাকাউন্টের CPU বা প্রসেস সীমা পার হলে Hostinger 429 দেয়।
   - `composer install --no-dev -o` চলে শুধু `composer.lock` বদলালে। শেষ লকের hash থাকে `vendor/.lock-hash`-এ।
   - তারপর `artisan down`, `migrate --force`, `optimize` (config, event, route, view cache একসাথে), `artisan up`, শেষে `dokanprint:doctor`। সাইট মাত্র কয়েক সেকেন্ড ৫০৩ দেয়।

হাতে চালাতে চাইলে: Actions → deploy → Run workflow।

প্রিন্ট এজেন্টের ইনস্টলার আলাদা workflow (`agent-release`) দিয়ে `public_html/public/agent/`-এ যায়, এজেন্টের কোড বদলালে নিজে থেকেই। দোকানের এজেন্ট সেখান থেকে নিজে আপডেট হয়। সার্ভারের `.env`-এ `DOKANPRINT_AGENT_URL` দেওয়ার দরকার নেই। সাইট ডিপ্লয় এই ফাইল মোছে না। নতুন রিলিজ লাগবে কি না, সেটা এই workflow সাইটের `/agent/latest.json` HTTPS দিয়ে পড়ে ঠিক করে, SSH দিয়ে নয়। ডিপ্লয় একই সময়ে SSH খোলে, আর পাশাপাশি অনেক SSH সংযোগ এলে Hostinger GitHub-এর IP আটকে দেয়। SSH শুধু শেষে ইনস্টলার আপলোডের সময় লাগে, বিল্ডের পরে।

## ৬. সমস্যা হলে

- `php artisan dokanprint:doctor`: PHP ভার্সন, এক্সটেনশন, `sig` লেখা যায় কি না, শেষ cron কখন চলেছে, ডিস্কের জায়গা।
- ড্যাশবোর্ড লাইভ আপডেট হচ্ছে না: `https://<domain>/sig/` থেকে কোনো `.json` খুলে দেখুন `Cache-Control: no-store` আসছে কি না, আর CDN বন্ধ কি না।
- আপলোড আটকে যাচ্ছে: chunk ২ MB, তাই `upload_max_filesize` কমপক্ষে 4M রাখুন।
- বড় হলে: hPanel-এর resource গ্রাফে CPU বা entry process সীমার কাছে গেলে আগে Cloud hosting, পরে VPS। কোড বদলাতে হবে না।
