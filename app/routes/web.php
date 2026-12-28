<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\ReferralController as AdminReferralController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\Admin\SystemController as AdminSystemController;
use App\Http\Controllers\Agents\AgentReadyController;
use App\Http\Controllers\Channels\TelegramWebhookController;
use App\Http\Controllers\Channels\WhatsAppWebhookController;
use App\Http\Controllers\Customer\CardController as CustomerCardController;
use App\Http\Controllers\Customer\CvController as CustomerCvController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Customer\OrderPaymentController as CustomerOrderPaymentController;
use App\Http\Controllers\Customer\ShopPageController;
use App\Http\Controllers\Customer\UploadController;
use App\Http\Controllers\Dashboard\BillingController;
use App\Http\Controllers\Dashboard\CardCopyController as DashboardCardCopyController;
use App\Http\Controllers\Dashboard\ChannelController;
use App\Http\Controllers\Dashboard\CounterController;
use App\Http\Controllers\Dashboard\CreditController;
use App\Http\Controllers\Dashboard\CvController as DashboardCvController;
use App\Http\Controllers\Dashboard\DerivedItemController;
use App\Http\Controllers\Dashboard\DeviceController;
use App\Http\Controllers\Dashboard\ItemController;
use App\Http\Controllers\Dashboard\OnboardingController;
use App\Http\Controllers\Dashboard\OrderActionController;
use App\Http\Controllers\Dashboard\OrderBoardController;
use App\Http\Controllers\Dashboard\OrderPaymentController as DashboardOrderPaymentController;
use App\Http\Controllers\Dashboard\PaymentSettingsController;
use App\Http\Controllers\Dashboard\PosterController;
use App\Http\Controllers\Dashboard\ReportController;
use App\Http\Controllers\Dashboard\SavedPhotoController;
use App\Http\Controllers\Dashboard\ServiceController;
use App\Http\Controllers\Dashboard\ShopSettingsController;
use App\Http\Controllers\Dashboard\StaffController;
use App\Http\Controllers\Dashboard\SupportController;
use App\Http\Controllers\Directory\DirectoryController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\Site\SiteController;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\ResolveCurrentShop;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
foreach (SiteController::PAGES as $sitePage) {
    Route::get($sitePage, [SiteController::class, 'show'])->defaults('page', $sitePage)->name("site.{$sitePage}");
}

/*
| Pricing, plan choice and shop referral links (§10.1, §10.5).
*/
Route::get('pricing', [PricingController::class, 'index'])->name('pricing');
Route::get('start/{plan}', [PricingController::class, 'start'])->name('pricing.start');
Route::get('r/{code}', [PricingController::class, 'referral'])->name('referral.link');

/*
| Payment gateway returns and IPN (§10.4). CSRF-exempt; verified with the gateway.
*/
Route::post('payments/sslcommerz/return/{result}', [PaymentCallbackController::class, 'sslReturn'])
    ->whereIn('result', ['success', 'fail', 'cancel'])->name('payments.sslcommerz.return');
Route::post('payments/sslcommerz/ipn', [PaymentCallbackController::class, 'sslIpn'])->name('payments.sslcommerz.ipn');

/*
| Customer side — no login (§5). Shops are looked up by slug.
*/
// Messaging channels (Phase 4): webhooks, no CSRF (signed or secret header instead).
Route::post('channels/telegram/webhook', TelegramWebhookController::class)->middleware('throttle:600,1')->name('channels.telegram.webhook');
Route::get('channels/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify'])->name('channels.whatsapp.verify');
Route::post('channels/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:1200,1')->name('channels.whatsapp.webhook');

// Public shop directory (§5.6) — plain HTML for search engines.
Route::get('shops', [DirectoryController::class, 'index'])->name('directory.index');
Route::get('shops/{district}', [DirectoryController::class, 'district'])->where('district', '[a-z-]+')->name('directory.district');
Route::get('shops/{district}/{upazila}', [DirectoryController::class, 'upazila'])->where(['district' => '[a-z-]+', 'upazila' => '[a-z0-9-]+'])->name('directory.upazila');
Route::get('shop/{slug}', [DirectoryController::class, 'shop'])->name('directory.shop');
Route::get('sitemap.xml', [DirectoryController::class, 'sitemap'])->name('sitemap');
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('robots.txt', [DirectoryController::class, 'robots'])->name('robots');

// AI agents: a summary, the read-only MCP server and its card. No session or cookies.
Route::withoutMiddleware('web')->group(function () {
    Route::get('llms.txt', [AgentReadyController::class, 'llms'])->name('llms');
    Route::get('.well-known/mcp/server-card.json', [AgentReadyController::class, 'card'])->name('mcp.card');
    Route::post('mcp', [AgentReadyController::class, 'mcp'])->middleware('throttle:120,1')->name('mcp');
});

Route::get('s/{shop:slug}', [ShopPageController::class, 'show'])->name('customer.shop');
Route::post('s/{shop:slug}/uploads', [UploadController::class, 'store'])
    ->middleware('throttle:customer-chunks')->name('customer.uploads.store');
Route::post('s/{shop:slug}/uploads/{upload}/photo', [UploadController::class, 'photo'])
    ->middleware('throttle:customer-chunks')->name('customer.uploads.photo');
Route::post('s/{shop:slug}/orders', [CustomerOrderController::class, 'store'])->name('customer.orders.store');
// CV builder (Phase 5)
Route::get('s/{shop:slug}/card', [CustomerCardController::class, 'show'])->name('customer.card');
Route::post('s/{shop:slug}/card', [CustomerCardController::class, 'store'])->middleware('throttle:10,1')->name('customer.card.store');
Route::get('s/{shop:slug}/cv', [CustomerCvController::class, 'show'])->name('customer.cv');
Route::post('s/{shop:slug}/cv/preview', [CustomerCvController::class, 'preview'])->middleware('throttle:20,1')->name('customer.cv.preview');
Route::post('s/{shop:slug}/cv', [CustomerCvController::class, 'store'])->middleware('throttle:10,1')->name('customer.cv.store');
Route::get('o/{publicId}', [CustomerOrderController::class, 'show'])->name('customer.order');
Route::get('o/{publicId}/status', [CustomerOrderController::class, 'status'])->name('customer.order.status');
Route::post('o/{publicId}/items', [CustomerOrderController::class, 'addItems'])
    ->middleware('throttle:customer-chunks')->name('customer.order.items');
Route::post('o/{publicId}/reprint', [CustomerOrderController::class, 'reprint'])
    ->middleware('throttle:customer-chunks')->name('customer.order.reprint');
Route::post('o/{publicId}/forget-photos', [CustomerOrderController::class, 'forgetPhotos'])
    ->middleware('throttle:customer-chunks')->name('customer.order.forget-photos');
// Customer pays the shop with bKash (§17 ফেজ ৪)
Route::post('o/{publicId}/pay/bkash', [CustomerOrderPaymentController::class, 'checkout'])
    ->middleware('throttle:10,1')->name('customer.pay.bkash');
Route::get('payments/bkash/callback', [CustomerOrderPaymentController::class, 'callback'])->name('customer.pay.bkash.callback');
Route::post('o/{publicId}/pay/trx', [CustomerOrderPaymentController::class, 'trx'])
    ->middleware('throttle:10,1')->name('customer.pay.trx');
Route::get('logo/{shop:slug}', [ShopSettingsController::class, 'logo'])->name('shop.logo');

/*
| Staff invitation link (§8.7). Guests are sent to sign in / register and come back here.
*/
Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('auth')->name('invitations.accept');

/*
| Shop dashboard (§8).
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('onboarding/shop', [OnboardingController::class, 'create'])->name('onboarding.shop');
    Route::post('onboarding/shop', [OnboardingController::class, 'store'])->name('onboarding.shop.store');
    Route::post('shops/{shop}/switch', [OnboardingController::class, 'switch'])->name('shops.switch');

    Route::middleware([ResolveCurrentShop::class, EnsureSubscriptionActive::class])->group(function () {
        Route::get('dashboard', [OrderBoardController::class, 'index'])->name('dashboard');
        Route::get('dashboard/billing', [BillingController::class, 'index'])->name('billing');
        Route::get('dashboard/billing/quote', [BillingController::class, 'quote'])->name('billing.quote');
        Route::post('dashboard/billing/manual', [BillingController::class, 'manual'])->name('billing.manual');
        Route::post('dashboard/billing/online', [BillingController::class, 'online'])->name('billing.online');
        Route::get('dashboard/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
        Route::get('dashboard/history', [OrderBoardController::class, 'history'])->name('dashboard.history');
        Route::get('dashboard/reports', [ReportController::class, 'index'])->name('dashboard.reports');
        Route::get('dashboard/reports/csv', [ReportController::class, 'csv'])->name('dashboard.reports.csv');

        Route::prefix('dashboard/items/{item}')->name('dashboard.items.')->group(function () {
            Route::post('print', [ItemController::class, 'print'])->name('print');
            Route::put('document', [ItemController::class, 'updateDocument'])->name('document');
            Route::put('photo-options', [ItemController::class, 'updatePhotoOptions'])->name('photo-options');
            Route::post('photo', [ItemController::class, 'savePhoto'])->name('photo');
            Route::post('auto-result', [ItemController::class, 'autoResult'])->name('auto-result');
            Route::get('files/{kind}', [ItemController::class, 'file'])->name('file');
            Route::post('convert', [ItemController::class, 'convert'])->name('convert');
            Route::put('service', [ServiceController::class, 'updateItem'])->name('service');
            Route::post('done', [ServiceController::class, 'done'])->name('done');
            Route::delete('service', [ServiceController::class, 'removeItem'])->name('service.destroy');
            Route::delete('derived', [DerivedItemController::class, 'destroy'])->name('derived.destroy');
        });

        Route::prefix('dashboard/orders/{order}')->name('dashboard.orders.')->group(function () {
            Route::post('print-all', [OrderActionController::class, 'printAll'])->name('print-all');
            Route::post('problem', [OrderActionController::class, 'problem'])->name('problem');
            Route::post('paid', [OrderActionController::class, 'paid'])->name('paid');
            Route::post('ready', [OrderActionController::class, 'ready'])->name('ready');
            Route::post('delivered', [OrderActionController::class, 'delivered'])->name('delivered');
            Route::post('cancel', [OrderActionController::class, 'cancel'])->name('cancel');
            Route::post('reopen', [OrderActionController::class, 'reopen'])->name('reopen');
            Route::post('keep-photos', [OrderActionController::class, 'keepPhotos'])->middleware('feature:saved_photos')->name('keep-photos');
            Route::put('price', [OrderActionController::class, 'price'])->name('price');
            Route::post('reprint', [OrderActionController::class, 'reprint'])->name('reprint');
            Route::put('counter', [OrderActionController::class, 'counter'])->name('counter');
            Route::post('credit', [OrderActionController::class, 'credit'])->middleware('feature:credit_ledger')->name('credit');
            Route::delete('credit', [OrderActionController::class, 'uncredit'])->name('uncredit');
            Route::post('services', [ServiceController::class, 'addToOrder'])->middleware('feature:manual_services')->name('services');
            Route::post('card-copy', [DerivedItemController::class, 'cardCopy'])->middleware('feature:nid_tool')->name('card-copy');
            Route::post('tool-result', [DerivedItemController::class, 'toolResult'])->middleware('feature:nid_tool')->name('tool-result');
            Route::post('combine-photos', [DerivedItemController::class, 'combinePhotos'])->name('combine-photos');
        });

        Route::post('dashboard/order-payments/{payment}/confirm', [DashboardOrderPaymentController::class, 'confirm'])->name('dashboard.order-payments.confirm');
        Route::post('dashboard/order-payments/{payment}/reject', [DashboardOrderPaymentController::class, 'reject'])->name('dashboard.order-payments.reject');

        // বাকির খাতা (§8.10)
        Route::prefix('dashboard/credit')->name('dashboard.credit')->group(function () {
            Route::get('/', [CreditController::class, 'index']);
            Route::post('/', [CreditController::class, 'store'])->middleware('feature:credit_ledger')->name('.store');
            Route::get('search', [CreditController::class, 'search'])->name('.search');
            Route::get('order-customers', [CreditController::class, 'orderCustomers'])->name('.order-customers');
            Route::delete('entries/{entry}', [CreditController::class, 'destroyEntry'])->name('.entries.destroy');
            Route::get('{customer}', [CreditController::class, 'show'])->name('.show');
            Route::put('{customer}', [CreditController::class, 'update'])->name('.update');
            Route::delete('{customer}', [CreditController::class, 'destroy'])->name('.destroy');
            Route::post('{customer}/payments', [CreditController::class, 'payment'])->name('.payments');
            Route::post('{customer}/adjustments', [CreditController::class, 'adjustment'])->name('.adjustments');
            Route::get('{customer}/statement/{month}', [CreditController::class, 'statement'])->name('.statement');
        });

        // Card copy at the counter (walk-in customers)
        Route::get('dashboard/card-copy', [DashboardCardCopyController::class, 'create'])->middleware('feature:nid_tool')->name('dashboard.card-copy');
        Route::post('dashboard/card-copy', [DashboardCardCopyController::class, 'store'])->middleware(['feature:nid_tool', 'throttle:30,1'])->name('dashboard.card-copy.store');

        // CV builder at the counter (Phase 5)
        Route::get('dashboard/cv', [DashboardCvController::class, 'create'])->name('dashboard.cv');
        Route::post('dashboard/cv/preview', [DashboardCvController::class, 'preview'])->middleware('throttle:30,1')->name('dashboard.cv.preview');
        Route::post('dashboard/cv', [DashboardCvController::class, 'store'])->name('dashboard.cv.store');

        // Support tickets; stay open for a shop whose plan has expired.
        Route::prefix('dashboard/support')->name('support')->scopeBindings()->group(function () {
            Route::get('/', [SupportController::class, 'index']);
            Route::post('/', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('.store');
            Route::get('{ticket}', [SupportController::class, 'show'])->name('.show');
            Route::post('{ticket}/reply', [SupportController::class, 'reply'])->middleware('throttle:20,1')->name('.reply');
            Route::post('{ticket}/close', [SupportController::class, 'close'])->name('.close');
            Route::get('{ticket}/images/{message}', [SupportController::class, 'image'])->name('.image');
        });

        // সংরক্ষিত ছবি (§8.11)
        Route::get('dashboard/saved-photos', [SavedPhotoController::class, 'index'])->name('dashboard.saved-photos');
        Route::post('dashboard/saved-photos/reprint', [SavedPhotoController::class, 'reprint'])->middleware('feature:saved_photos')->name('dashboard.saved-photos.reprint');
        Route::get('dashboard/saved-photos/{photo}/image', [SavedPhotoController::class, 'image'])->name('dashboard.saved-photos.image');
        Route::delete('dashboard/saved-photos/{photo}', [SavedPhotoController::class, 'destroy'])->name('dashboard.saved-photos.destroy');

        Route::prefix('dashboard/shop')->name('shop.')->group(function () {
            Route::get('profile', [ShopSettingsController::class, 'profile'])->name('profile');
            Route::post('profile', [ShopSettingsController::class, 'updateProfile'])->name('profile.update');
            Route::post('toggle-open', [ShopSettingsController::class, 'toggleOpen'])->name('toggle-open');
            Route::get('pricing', [ShopSettingsController::class, 'pricing'])->name('pricing');
            Route::put('pricing', [ShopSettingsController::class, 'updatePricing'])->name('pricing.update');

            Route::get('devices', [DeviceController::class, 'index'])->name('devices');
            Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
            Route::post('devices/{device}/code', [DeviceController::class, 'code'])->name('devices.code');
            Route::put('devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
            Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

            Route::get('services', [ServiceController::class, 'index'])->middleware('feature:manual_services')->name('services');
            Route::post('services', [ServiceController::class, 'store'])->middleware('feature:manual_services')->name('services.store');
            Route::put('services/{service}', [ServiceController::class, 'update'])->middleware('feature:manual_services')->name('services.update');
            Route::delete('services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');

            Route::get('staff', [StaffController::class, 'index'])->name('staff');
            Route::post('staff', [StaffController::class, 'invite'])->name('staff.invite');
            Route::delete('staff/invitations/{invitation}', [StaffController::class, 'cancel'])->name('staff.invitations.destroy');
            Route::delete('staff/{user}', [StaffController::class, 'remove'])->name('staff.destroy');

            Route::get('counters', [CounterController::class, 'index'])->name('counters');
            Route::post('counters', [CounterController::class, 'store'])->middleware('feature:branches')->name('counters.store');
            Route::put('counters/{counter}', [CounterController::class, 'update'])->middleware('feature:branches')->name('counters.update');
            Route::delete('counters/{counter}', [CounterController::class, 'destroy'])->name('counters.destroy');

            Route::get('payments', [PaymentSettingsController::class, 'edit'])->name('payments');
            Route::put('payments', [PaymentSettingsController::class, 'update'])->middleware('feature:online_payment')->name('payments.update');

            Route::get('channels', [ChannelController::class, 'index'])->name('channels');
            Route::put('channels/sms', [ChannelController::class, 'sms'])->name('channels.sms');
            Route::post('channels/whatsapp', [ChannelController::class, 'connect'])->middleware('throttle:10,1')->name('channels.whatsapp.connect');
            Route::delete('channels/whatsapp', [ChannelController::class, 'disconnect'])->name('channels.whatsapp.disconnect');

            Route::get('poster', [PosterController::class, 'index'])->name('poster');
            Route::get('poster/{size}.pdf', [PosterController::class, 'pdf'])->name('poster.pdf');
            Route::get('poster/qr.svg', [PosterController::class, 'qr'])->name('poster.qr');
        });
    });
});

/*
| Super admin panel (§11). Not tied to a shop: no current shop, so every shop is visible.
*/
Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('plans', [AdminPlanController::class, 'index'])->name('plans');
    Route::post('plans', [AdminPlanController::class, 'store'])->name('plans.store');
    Route::post('plans/preview', [AdminPlanController::class, 'preview'])->name('plans.preview');
    Route::post('plans/reorder', [AdminPlanController::class, 'reorder'])->name('plans.reorder');
    Route::put('plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
    Route::post('plans/{plan}/archive', [AdminPlanController::class, 'archive'])->name('plans.archive');

    Route::get('settings', [AdminSettingsController::class, 'edit'])->name('settings');
    Route::put('settings', [AdminSettingsController::class, 'update'])->name('settings.update');

    Route::get('coupons', [AdminCouponController::class, 'index'])->name('coupons');
    Route::post('coupons', [AdminCouponController::class, 'store'])->name('coupons.store');
    Route::put('coupons/{coupon}', [AdminCouponController::class, 'update'])->name('coupons.update');
    Route::delete('coupons/{coupon}', [AdminCouponController::class, 'destroy'])->name('coupons.destroy');

    Route::get('shops', [AdminShopController::class, 'index'])->name('shops');
    Route::get('shops/{shop}', [AdminShopController::class, 'show'])->name('shops.show');
    Route::post('shops/{shop}/plan', [AdminShopController::class, 'changePlan'])->name('shops.plan');
    Route::post('shops/{shop}/extend', [AdminShopController::class, 'extend'])->name('shops.extend');
    Route::post('shops/{shop}/suspend', [AdminShopController::class, 'suspend'])->name('shops.suspend');
    Route::post('shops/{shop}/impersonate', [AdminShopController::class, 'impersonate'])->name('shops.impersonate');

    Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments');
    Route::post('payments/{payment}/approve', [AdminPaymentController::class, 'approve'])->name('payments.approve');
    Route::post('payments/{payment}/reject', [AdminPaymentController::class, 'reject'])->name('payments.reject');
    Route::post('payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->name('payments.refund');
    Route::get('payments/invoices/{invoice}', [AdminPaymentController::class, 'invoice'])->name('payments.invoice');

    Route::prefix('support')->name('support')->scopeBindings()->group(function () {
        Route::get('/', [AdminSupportController::class, 'index']);
        Route::get('{ticket}', [AdminSupportController::class, 'show'])->name('.show');
        Route::post('{ticket}/reply', [AdminSupportController::class, 'reply'])->name('.reply');
        Route::post('{ticket}/close', [AdminSupportController::class, 'close'])->name('.close');
        Route::get('{ticket}/images/{message}', [AdminSupportController::class, 'image'])->name('.image');
    });

    Route::get('referrals', [AdminReferralController::class, 'index'])->name('referrals');
    Route::post('referrals/{referral}/reject', [AdminReferralController::class, 'reject'])->name('referrals.reject');

    Route::get('system', [AdminSystemController::class, 'index'])->name('system');
    Route::post('system/presets', [AdminSystemController::class, 'storePreset'])->name('system.presets.store');
    Route::put('system/presets/{preset}', [AdminSystemController::class, 'updatePreset'])->name('system.presets.update');
    Route::post('system/jobs/{uuid}/retry', [AdminSystemController::class, 'retry'])->name('system.jobs.retry');
    Route::delete('system/jobs/{uuid}', [AdminSystemController::class, 'forget'])->name('system.jobs.forget');
});

// Back from "login as shop owner" (the session is the owner's now, so outside `admin`).
Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonate.stop');

require __DIR__.'/settings.php';
