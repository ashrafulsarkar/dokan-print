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
~/domains/<domain>/
├── dokanprint/          ← Laravel অ্যাপ (ওয়েব থেকে দেখা যায় না)
│   ├── .env             ← শুধু সার্ভারে, git-এ নয়
│   └── storage/         ← আপলোড, লগ, ক্যাশ (ডিপ্লয়ে হাত দেওয়া হয় না)
└── public_html/         ← app/public/-এর ভেতরের সব ফাইল
    ├── index.php        ← app/deploy/hostinger/index.php (পাথ ঠিক করা)
    ├── build/           ← Vite অ্যাসেট (GitHub Actions-এ বিল্ড)
    ├── models/ mediapipe/  ← Photo Engine মডেল ও WASM
    └── sig/             ← signal ফাইল — PHP শুধু এখানেই লেখে
```

`storage:link` লাগে না: লোগো, আপলোড, প্রিন্ট ফাইল `storage/app/private`-এ থাকে, আর দেওয়া হয় অনুমতি যাচাই করা route দিয়ে।

## ৩. প্রথমবার সেটআপ (SSH)

```bash
mkdir -p ~/domains/<domain>/dokanprint
# প্রথম ডিপ্লয় GitHub Actions করবে (নিচে ৫ দেখুন); অথবা হাতে rsync/scp করুন।
cd ~/domains/<domain>/dokanprint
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

DOKANPRINT_SIGNAL_DIR=/home/<user>/domains/<domain>/public_html/sig
DOKANPRINT_AGENT_URL=https://github.com/<owner>/<repo>/releases/latest
```

তারপর:

```bash
php artisan key:generate
bash deploy/hostinger/remote-deploy.sh ~/domains/<domain>/dokanprint ~/domains/<domain>/public_html
php artisan db:seed --force      # শুধু প্রথমবার: প্ল্যান, প্রিসেট, সুপার অ্যাডমিন
php artisan dokanprint:doctor    # সব সবুজ কি না দেখুন (cron প্রথম মিনিট পর সবুজ হবে)
```

> প্রোডাকশনে `DemoSeeder` চালাবেন না। শুধু `PlanSeeder` আর `PhotoPresetSeeder` চালান, সুপার অ্যাডমিন হাতে বানান, অথবা `DatabaseSeeder` চালিয়ে পরে ডেমো দোকান মুছে দিন।

## ৪. Cron (hPanel → Advanced → Cron Jobs, প্রতি মিনিটে)

```
/usr/bin/php /home/<user>/domains/<domain>/dokanprint/artisan schedule:run
/usr/bin/php /home/<user>/domains/<domain>/dokanprint/artisan queue:work --stop-when-empty --max-time=50 --tries=3
```

Scheduler-এ শুধু `Schedule::call()` ব্যবহার করা হয়েছে (`Schedule::command()` ভেতরে `proc_open` চালায়): cron-heartbeat, আটকে থাকা প্রিন্ট job আবার লাইনে দেওয়া (প্রতি মিনিটে), ফাইল মোছা (প্রতি ঘণ্টায়)।

## ৫. GitHub Actions দিয়ে অটো-ডিপ্লয়

রিপোজিটরি → Settings → Secrets and variables → Actions:

| ধরন | নাম | মান |
|---|---|---|
| Secret | `SSH_HOST` | hPanel → SSH Access-এর IP |
| Secret | `SSH_PORT` | সাধারণত `65002` |
| Secret | `SSH_USER` | `u123456789` |
| Secret | `SSH_KEY` | ডিপ্লয়ের জন্য বানানো private key (public key hPanel-এ যোগ করুন) |
| Secret | `DEPLOY_DOMAIN` | `dokanprint.com` |
| Variable | `DEPLOY_ENABLED` | `true` (সেট করলে `main`-এ push করলেই ডিপ্লয়) |

Workflow (`.github/workflows/deploy.yml`) যা করে:

1. `npm ci && npm run build`। এতে `public/build` আর MediaPipe WASM তৈরি হয় (Wayfinder-এর জন্য composer-ও চলে)।
2. `rsync` দিয়ে `app/` থেকে `dokanprint/`-এ পাঠায়। `.env`, `storage`, `vendor`, `public` বাদ যায়।
3. `app/public/` থেকে `public_html/`-এ পাঠায়। `sig/` রেখে দেয়, `index.php` বদলে Hostinger সংস্করণ বসায়।
4. SSH-এ `deploy/hostinger/remote-deploy.sh` চালায়: `artisan down`, `composer install --no-dev -o`, `migrate --force`, `config:cache`, `route:cache`, `view:cache`, তারপর `artisan up` আর `dokanprint:doctor`।

হাতে চালাতে চাইলে: Actions → deploy → Run workflow।

## ৬. সমস্যা হলে

- `php artisan dokanprint:doctor`: PHP ভার্সন, এক্সটেনশন, `sig` লেখা যায় কি না, শেষ cron কখন চলেছে, ডিস্কের জায়গা।
- ড্যাশবোর্ড লাইভ আপডেট হচ্ছে না: `https://<domain>/sig/` থেকে কোনো `.json` খুলে দেখুন `Cache-Control: no-store` আসছে কি না, আর CDN বন্ধ কি না।
- আপলোড আটকে যাচ্ছে: chunk ২ MB, তাই `upload_max_filesize` কমপক্ষে 4M রাখুন।
- বড় হলে: hPanel-এর resource গ্রাফে CPU বা entry process সীমার কাছে গেলে আগে Cloud hosting, পরে VPS। কোড বদলাতে হবে না।
