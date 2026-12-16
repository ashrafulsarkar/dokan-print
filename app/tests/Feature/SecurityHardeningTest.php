<?php

use App\Enums\BillingCycle;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UploadKind;
use App\Models\Counter;
use App\Models\Coupon;
use App\Models\CreditCustomer;
use App\Models\Device;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SavedPhoto;
use App\Models\Shop;
use App\Models\ShopBkashSetting;
use App\Models\ShopInvitation;
use App\Models\ShopService;
use App\Models\Subscription;
use App\Models\Upload;
use App\Models\User;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\Gateways\SslcommerzGateway;
use App\Services\Billing\OrderUsage;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Credit\CreditLedger;
use App\Services\Files\ImagesToPdf;
use App\Services\Reports\ShopReport;
use App\Support\CurrentShop;
use App\Support\ImageSize;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Regression tests for docs/security-audit-2026-12-16.md. Each one reproduced the problem
 * before it was fixed.
 */
beforeEach(fn () => fakeStorage());

function pdfUpload(Shop $shop, int $pages): Upload
{
    return completedUpload($shop, UploadKind::Document, pdfBytes($pages), 'a.pdf', ['page_count' => $pages, 'page_count_verified' => true]);
}

function inProduction(): void
{
    app()->detectEnvironment(fn () => 'production');
}

/** A PNG that says it is 11000×11000 but is only a few bytes. */
function hugePng(): string
{
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $path = tempnam(sys_get_temp_dir(), 'dp');
    file_put_contents($path, "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 11000, 11000, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress('x')).$chunk('IEND', ''));

    return $path;
}

// --- Shops and trials (V-02, V-07) -----------------------------------------------------

test("a new shop cannot take another shop's old link", function () {
    [$victim] = makeShop(['name' => 'Victim']);
    $victim->update(['slug' => 'victim-old']);
    $victim->update(['slug' => 'victim-new']);

    $this->actingAs(User::factory()->create())
        ->post(route('onboarding.shop.store'), ['name' => 'Evil', 'slug' => 'victim-old'])
        ->assertSessionHasErrors('slug');

    expect(Shop::where('name', 'Evil')->exists())->toBeFalse();
});

test('the free trial is given once per owner', function () {
    seedCatalog();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.shop.store'), ['name' => 'First'])->assertRedirect(route('dashboard'));
    $this->post(route('onboarding.shop.store'), ['name' => 'Second'])->assertRedirect(route('billing'));

    expect(Subscription::withoutGlobalScopes()->count())->toBe(1);
    $this->get(route('billing'))->assertOk(); // a plan can be bought for the second shop
});

// --- Plan payments (V-04, V-08, V-14) --------------------------------------------------

test('a first-payment coupon for 100% works once', function () {
    [$shop, $owner] = makeShop();
    $plan = Plan::where('is_active', true)->where('is_visible', true)->where('monthly_price', '>', 0)->first();
    Coupon::create(['code' => 'FREE', 'type' => 'percent', 'value' => 100, 'first_payment_only' => true, 'is_active' => true]);
    $buy = fn (string $trx) => $this->actingAs($owner)->post(route('billing.manual'), [
        'plan_id' => $plan->id, 'cycle' => 'monthly', 'coupon' => 'FREE', 'gateway' => 'manual_bkash', 'transaction_id' => $trx, 'sender_number' => '01711111111',
    ]);

    $buy('ABCDEF121')->assertSessionHasNoErrors();
    $buy('ABCDEF122')->assertSessionHasErrors('coupon');

    expect(Payment::withoutGlobalScopes()->where('shop_id', $shop->id)->count())->toBe(1);
});

test('two free checkouts quoted at the same moment do not both use a one-time coupon', function () {
    [$a] = makeShop();
    [$b] = makeShop();
    $plan = Plan::where('is_active', true)->where('is_visible', true)->where('monthly_price', '>', 0)->first();
    $coupon = Coupon::create(['code' => 'ONCE', 'type' => 'percent', 'value' => 100, 'max_uses' => 1, 'is_active' => true]);
    $checkout = app(CheckoutService::class);
    $quotes = [$checkout->quote($a, $plan, BillingCycle::Monthly, 'ONCE'), $checkout->quote($b, $plan, BillingCycle::Monthly, 'ONCE')];

    $checkout->completeFree($a, $quotes[0]);

    expect(fn () => $checkout->completeFree($b, $quotes[1]))->toThrow(ValidationException::class)
        ->and($coupon->fresh()->used_count)->toBe(1)
        ->and(Payment::withoutGlobalScopes()->where('shop_id', $b->id)->exists())->toBeFalse();
});

test('the SSLCommerz sandbox is never offered on the live site', function () {
    config(['services.sslcommerz' => ['store_id' => 'x', 'store_password' => 'y', 'sandbox' => true]]);
    expect(app(SslcommerzGateway::class)->isConfigured())->toBeTrue();

    inProduction();
    expect(app(SslcommerzGateway::class)->isConfigured())->toBeFalse();

    config(['services.sslcommerz.sandbox' => false]);
    expect(app(SslcommerzGateway::class)->isConfigured())->toBeTrue();
});

test('cancelling a delivered order does not give the monthly allowance back', function () {
    [$shop, $owner] = makeShop();
    $delivered = quickOrder($shop);
    $unwanted = quickOrder($shop);
    $usage = app(OrderUsage::class);

    $this->actingAs($owner)->post(route('dashboard.orders.delivered', $delivered));
    $this->post(route('dashboard.orders.cancel', $delivered), ['reason' => 'x'])->assertSessionHasNoErrors();
    expect($usage->ordersThisMonth($shop))->toBe(2);

    // Never made: still free, as before.
    $this->post(route('dashboard.orders.cancel', $unwanted), ['reason' => 'x']);
    expect($usage->ordersThisMonth($shop))->toBe(1);
});

// --- Customer payments (V-06, V-21) ----------------------------------------------------

test('files added to a paid order leave the difference to pay', function () {
    [$shop, $owner] = makeShop();
    $shop = putOnPlan($shop, 'pro');
    ShopBkashSetting::withoutGlobalScopes()->create(['shop_id' => $shop->id, 'number' => '01711000000', 'number_type' => 'personal']);
    $order = placeOrder($shop, [['upload_id' => pdfUpload($shop, 1)->id, 'copies' => 1]]);
    $was = $order->total;

    $this->actingAs($owner)->post(route('dashboard.orders.paid', $order), ['paid' => true]);
    expect($order->fresh()->paid_amount)->toBe($was);
    $order->fresh()->forceFill(['status' => OrderStatus::NeedsCustomer])->save();

    $this->postJson(route('customer.order.items', $order->public_id), ['items' => [['upload_id' => pdfUpload($shop, 9)->id]]])
        ->assertOk()->assertJsonPath('payment.paid', false);

    $order = $order->fresh();
    expect($order->total)->toBeGreaterThan($was)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($order->amountDue())->toBe($order->total - $was);

    // The rest is paid with a TrxID, for the missing amount only.
    $this->postJson(route('customer.pay.trx', $order->public_id), ['trx_id' => 'BKX98765AB', 'sender_number' => '01812345678'])->assertOk();
    $payment = OrderPayment::withoutGlobalScopes()->sole();
    expect($payment->amount)->toBe($order->amountDue());

    $this->post(route('dashboard.order-payments.confirm', $payment));
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->fresh()->paid_amount)->toBe($order->total);
});

test('a checkout started at a low total does not settle a higher one', function () {
    [$shop] = makeShop();
    $shop = putOnPlan($shop, 'pro');
    $order = quickOrder($shop);
    $order->forceFill(['total' => 500])->save();
    ShopBkashSetting::withoutGlobalScopes()->create(['shop_id' => $shop->id, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p', 'sandbox' => true]);
    Http::fake([
        '*token/grant' => Http::response(['id_token' => 'T']),
        '*checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'P1', 'bkashURL' => 'https://x.test']),
        '*checkout/execute' => Http::response(['trxID' => 'T1', 'transactionStatus' => 'Completed', 'amount' => '5.00']),
    ]);

    $this->post(route('customer.pay.bkash', $order->public_id));
    $order->forceFill(['total' => 50000])->save();
    $this->get(route('customer.pay.bkash.callback', ['paymentID' => 'P1', 'status' => 'success']))->assertRedirect();

    $order = $order->fresh();
    expect($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($order->paid_amount)->toBe(500)
        ->and($order->amountDue())->toBe(49500);

    // The shop's report counts what came in and what is still due.
    app(CurrentShop::class)->set($shop);
    $report = app(ShopReport::class)->build(CarbonImmutable::now()->startOfDay(), CarbonImmutable::now()->endOfDay());
    expect($report['paid'])->toBe(500)->and($report['unpaid'])->toBe(49500);
});

test('a part-paid order goes on credit for the rest only, and the charge follows added files', function () {
    [$shop, $owner] = makeShop();
    $order = placeOrder($shop, [['upload_id' => pdfUpload($shop, 2)->id, 'copies' => 1]]);
    $order->forceFill(['paid_amount' => 100])->save();
    $customer = CreditCustomer::withoutGlobalScopes()->create(['shop_id' => $shop->id, 'name' => 'x', 'phone' => '01711111111']);

    app(CreditLedger::class)->chargeOrder($order, $customer, $owner);
    expect($customer->fresh()->balance)->toBe($order->total - 100);

    $order->forceFill(['status' => OrderStatus::NeedsCustomer])->save();
    $this->postJson(route('customer.order.items', $order->public_id), ['items' => [['upload_id' => pdfUpload($shop, 9)->id]]])->assertOk();
    expect($customer->fresh()->balance)->toBe($order->fresh()->total - 100);
});

test('a failed re-upload leaves the order waiting for the customer', function () {
    [$shop] = makeShop();
    $order = quickOrder($shop);
    $order->forceFill(['status' => OrderStatus::NeedsCustomer, 'problem_message' => 'Blurry'])->save();

    $this->postJson(route('customer.order.items', $order->public_id), ['items' => [['upload_id' => str_repeat('0', 26)]]])->assertUnprocessable();

    expect($order->fresh()->status)->toBe(OrderStatus::NeedsCustomer)
        ->and($order->fresh()->problem_message)->toBe('Blurry');
});

// --- Uploads and files (V-05, V-16, V-09) ----------------------------------------------

test('files waiting for an order may only take a limited part of the disk', function () {
    config(['dokanprint.waiting_uploads_mb' => ['visitor' => 2, 'shop' => 3, 'total' => 100]]);
    [$shop] = makeShop();
    $mb = 1024 * 1024;
    $start = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson(route('customer.uploads.store', $shop->slug), [
        'kind' => 'document', 'name' => 'a.pdf', 'size' => 3 * $mb, 'total_chunks' => 2, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->create('c', 2048),
    ]);
    $waiting = fn (string $ip, int $size) => Upload::withoutGlobalScopes()->forceCreate([
        'shop_id' => $shop->id, 'kind' => UploadKind::Document, 'original_name' => 'x', 'size_bytes' => $size, 'total_chunks' => 1, 'ip' => $ip,
    ]);

    $start('10.0.0.1')->assertUnprocessable()->assertJsonValidationErrors('file'); // 3 MB > 2 MB

    config(['dokanprint.waiting_uploads_mb.visitor' => 4]);
    $mine = $waiting('10.0.0.9', $mb);
    $start('10.0.0.1')->assertUnprocessable(); // the shop's 3 MB are partly used by someone else

    // An abandoned upload is cleared on the spot, even when the cron job is not running.
    $mine->forceFill(['created_at' => now()->subHours(3)])->save();
    $start('10.0.0.1')->assertOk();
    expect(Upload::withoutGlobalScopes()->find($mine->id))->toBeNull();
});

test('a small file with a huge picture is not decoded', function () {
    $path = hugePng();

    try {
        expect(getimagesize($path)[0])->toBe(11000)
            ->and(ImageSize::isDecodable($path))->toBeFalse()
            ->and(fn () => app(ImagesToPdf::class)->convert([$path]))->toThrow(RuntimeException::class, 'too many pixels');
    } finally {
        unlink($path);
    }
});

test('names typed by customers are not formulas in the CSV export', function () {
    [$shop, $owner] = makeShop();
    $shop = putOnPlan($shop, 'business');
    quickOrder($shop)->forceFill(['customer_name' => '=HYPERLINK("http://evil.test","x")'])->save();

    $csv = $this->actingAs($owner)->get(route('dashboard.reports.csv', ['period' => 'month']))->streamedContent();

    expect($csv)->toContain("'=HYPERLINK(")->not->toContain('"=HYPERLINK(');
});

// --- Accounts and sessions (V-10, V-11, V-13, V-19, I-1) -------------------------------

test('sign-up and password reset are limited per address', function () {
    foreach (['forgot-password', 'register'] as $i => $form) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.1.{$i}"]);
        foreach (range(1, 10) as $n) {
            expect($this->post("/{$form}", ['email' => "nobody{$n}@example.com"])->status())->not->toBe(429);
        }
        $this->post("/{$form}", ['email' => 'nobody@example.com'])->assertTooManyRequests();
    }
});

test('forgot password does not tell whether an account exists', function () {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
    $message = session('status');
    $this->flushSession();
    $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHasNoErrors();

    expect($message)->not->toBeEmpty()
        ->and(session('status'))->toBe($message)
        ->and($unknown->status())->toBe($known->status());
});

test('one computer cannot try passwords on many accounts', function () {
    foreach (range(1, 30) as $i) {
        expect($this->post(route('login.store'), ['email' => "u{$i}@example.com", 'password' => 'x'])->status())->not->toBe(429);
    }

    $this->post(route('login.store'), ['email' => 'u31@example.com', 'password' => 'x'])->assertTooManyRequests();
});

test('changing the password signs other devices out but not this one', function () {
    [, $owner] = makeShop();

    $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    $this->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'New-Password-123!', 'password_confirmation' => 'New-Password-123!'])
        ->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertOk();

    // Another device changes it: this session still has the old hash.
    $owner->forceFill(['password' => 'Another-Password-1!'])->save();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a super admin can enter a shop and come back', function () {
    [$shop, $owner] = makeShop();
    $admin = User::factory()->create(['password' => 'a-different-password']);
    $admin->forceFill(['is_super_admin' => true])->save();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    $this->post(route('admin.shops.impersonate', $shop))->assertRedirect();
    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($owner);
});

test('deleting an account deletes the shops it owns, with their files', function () {
    [$shop, $owner] = makeShop();
    [$other] = makeShop();
    $order = placeOrder($shop, [['upload_id' => pdfUpload($shop, 1)->id]]);
    $kept = quickOrder($other);
    $waiting = pdfUpload($shop, 1);
    $disk = Storage::disk('local');
    $file = $order->items->first()->original_path;
    expect($disk->exists($file))->toBeTrue();

    $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

    $this->assertGuest();
    expect(User::find($owner->id))->toBeNull()
        ->and(Shop::find($shop->id))->toBeNull()
        ->and(Order::withoutGlobalScopes()->pluck('id')->all())->toBe([$kept->id])
        ->and($disk->exists($file))->toBeFalse()
        ->and($disk->exists($waiting->path))->toBeFalse()
        ->and(Shop::find($other->id))->not->toBeNull();
});

test('on the live site the admin panel needs a second factor', function () {
    $admin = User::factory()->create(['two_factor_confirmed_at' => null]);
    $admin->forceFill(['is_super_admin' => true])->save();
    inProduction();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('security.edit'));

    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->get(route('admin.dashboard'))->assertOk();

    // Everyone else still sees nothing there.
    $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertNotFound();
});

test('pages get only the needed fields of the signed-in user', function () {
    [, $owner] = makeShop();
    $owner->forceFill(['phone' => '01799999999'])->save();

    $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('auth.user.email', $owner->email)->missing('auth.user.phone')->missing('auth.user.two_factor_confirmed_at'));
});

test('nobody can register as an admin or as already verified', function () {
    $this->post('/register', [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'Password-12345!', 'password_confirmation' => 'Password-12345!',
        'is_super_admin' => 1, 'email_verified_at' => '2020-01-01',
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'x@example.com')->sole();
    expect((bool) $user->is_super_admin)->toBeFalse()->and($user->email_verified_at)->toBeNull();
});

// --- Headers, secrets, webhooks (V-15, V-17) -------------------------------------------

test('every response has the security headers; HSTS only on the live site over https', function () {
    $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy')->assertHeaderMissing('Strict-Transport-Security');

    inProduction();
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

test('a Telegram connection error does not contain the bot token', function () {
    config(['services.telegram.bot_token' => '123:SECRET-TOKEN', 'services.telegram.bot_username' => 'bot']);
    Http::fake(fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url()));

    try {
        app(TelegramClient::class)->download('file');
        $this->fail('No exception.');
    } catch (RuntimeException $e) {
        expect((string) $e)->not->toContain('SECRET-TOKEN')->and($e->getPrevious())->toBeNull();
    }
});

test('forged webhooks are refused', function () {
    config(['services.telegram.webhook_secret' => 'abcdefghijklmnop1', 'services.whatsapp.app_secret' => 's']);

    $this->postJson('/channels/telegram/webhook', [])->assertNotFound();
    $this->postJson('/channels/whatsapp/webhook', [], ['X-Hub-Signature-256' => 'sha256=bad'])->assertForbidden();
});

// --- Tenant isolation ------------------------------------------------------------------

test("no dashboard route opens another shop's record, and no admin route opens for an owner", function () {
    [$mine, $owner] = makeShop();
    [$other, $otherOwner] = makeShop();
    putOnPlan($mine, 'business');
    $other = putOnPlan($other, 'business');
    $order = quickOrder($other);
    $make = fn (string $model, array $data) => $model::withoutGlobalScopes()->create(['shop_id' => $other->id] + $data)->id;
    $customer = $make(CreditCustomer::class, ['name' => 'x', 'phone' => '01711111111']);
    $payment = $make(Payment::class, ['gateway' => 'manual_bkash', 'amount' => 1, 'status' => 'paid']);

    $ids = [
        'order' => $order->id,
        'item' => $order->items()->withoutGlobalScopes()->first()->id,
        'customer' => $customer,
        'entry' => $make(LedgerEntry::class, ['credit_customer_id' => $customer, 'type' => 'adjustment', 'amount' => 5, 'occurred_at' => now()]),
        'counter' => $make(Counter::class, ['name' => 'c']),
        'device' => $make(Device::class, ['name' => 'd']),
        'service' => $make(ShopService::class, ['name' => 's', 'price' => 1]),
        'invitation' => $make(ShopInvitation::class, ['email' => 'q@example.com', 'role' => 'staff', 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]),
        'photo' => $make(SavedPhoto::class, ['phone' => '01711111111', 'consented_at' => now(), 'expires_at' => now()->addDay()]),
        'payment' => $make(OrderPayment::class, ['order_id' => $order->id, 'method' => 'bkash_manual', 'amount' => 1, 'trx_id' => 'ABCDEFGH']),
        'invoice' => DB::table('invoices')->insertGetId(['shop_id' => $other->id, 'payment_id' => $payment, 'number' => 'X1', 'period_start' => now(), 'period_end' => now(), 'subtotal' => 1, 'discount' => 0, 'total' => 1, 'created_at' => now(), 'updated_at' => now()]),
        'user' => $otherOwner->id,
        'kind' => 'print', 'month' => '2026-12', 'size' => 'A4',
    ];
    $this->actingAs($owner);
    $opened = [];
    $tried = 0;

    foreach (Route::getRoutes() as $route) {
        $dashboard = str_starts_with($route->uri(), 'dashboard/') && str_contains($route->uri(), '{') && ! str_contains($route->uri(), 'poster');

        if (! $dashboard && ! str_starts_with($route->uri(), 'admin')) {
            continue;
        }

        $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $dashboard ? ($ids[$m[1]] ?? 'x') : '1', $route->uri());
        $status = $this->json($route->methods()[0], '/'.$uri)->status();
        $tried++;

        if (! in_array($status, [403, 404], true)) {
            $opened[] = $route->methods()[0].' '.$uri.' '.$status;
        }
    }

    expect($opened)->toBe([])->and($tried)->toBeGreaterThan(40);
});
