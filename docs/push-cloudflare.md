# নতুন অর্ডারের খবর সাথে সাথে (Cloudflare Worker)

এজেন্ট আর অর্ডার বোর্ড আগে প্রতি ৩ সেকেন্ডে `/sig/….json` পড়ত। এখন তারা `push/`-এর Worker-এ একটা WebSocket খোলা রাখে। দোকানে কিছু বদলালে Laravel Worker-কে জানায়, Worker এজেন্ট আর বোর্ডকে জানায়, আর তারা তখনই signal ফাইল পড়ে।

- **বার্তায় কোনো তথ্য থাকে না**, শুধু "বদলেছে"। Worker কাস্টমার বা অর্ডারের কিছুই জানে না।
- **Worker বন্ধ থাকলে বা কানেকশন কাটলে** সব আগের মতো ৩ সেকেন্ডের পোলিংয়ে ফেরে। কানেক্ট থাকলেও ৫ মিনিটে একবার ফাইল পড়া হয়।
- `.env`-এ দুটো মান না দিলে push পুরো বন্ধ। পুরনো এজেন্ট আগের নিয়মেই চলে।
- কাস্টমারের স্ট্যাটাস পেজ আগের মতোই পোল করে।

## চালু করা (একবার)

1. একটা গোপন মান বানান: `openssl rand -hex 32`। এটা কাউকে বা চ্যাটে দেবেন না।
2. Cloudflare → **Compute (Workers) → Workers & Pages → Create → Import a repository** → GitHub থেকে `dokan-print` বাছুন।
   - Project name: `dokanprint-push` (হুবহু এটাই)
   - Production branch: `main`
   - Build command: ফাঁকা
   - Deploy command: `npx wrangler deploy`
   - Root directory (Advanced): `push`
3. ডিপ্লয় হলে Worker → **Settings → Variables and Secrets → Add**: Type `Secret`, নাম `PUSH_SECRET`, মান ধাপ ১-এর গোপন মান।
4. Worker-এর ঠিকানা খুলুন (`https://dokanprint-push.<নাম>.workers.dev`)। `ok` দেখালে ঠিক আছে।
5. সার্ভারের `.env`-এ যোগ করুন, তারপর `php artisan config:cache`:

   ```
   DOKANPRINT_PUSH_URL=https://dokanprint-push.<নাম>.workers.dev
   DOKANPRINT_PUSH_SECRET=<ধাপ ১-এর একই মান>
   ```

`push/`-এর কোড main-এ বদলালে Cloudflare নিজে ডিপ্লয় করে। Settings → Build → Build watch paths-এ `push/*` দিলে অন্য কোড বদলালে অকারণে ডিপ্লয় হয় না।

বন্ধ করতে `.env`-এর `DOKANPRINT_PUSH_URL` ফাঁকা করে `php artisan config:cache` চালান।

## লোকালে

```bash
cd push && npm install && npm test
echo 'PUSH_SECRET=dev' > .dev.vars && npm run dev   # http://localhost:8787
```
