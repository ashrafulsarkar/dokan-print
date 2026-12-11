<?php

use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Customer\ShopPageController;
use App\Http\Controllers\Customer\UploadController;
use App\Http\Controllers\Dashboard\DeviceController;
use App\Http\Controllers\Dashboard\ItemController;
use App\Http\Controllers\Dashboard\OnboardingController;
use App\Http\Controllers\Dashboard\OrderActionController;
use App\Http\Controllers\Dashboard\OrderBoardController;
use App\Http\Controllers\Dashboard\PosterController;
use App\Http\Controllers\Dashboard\ShopSettingsController;
use App\Http\Middleware\ResolveCurrentShop;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

/*
| Customer side — no login (§5). Shops are looked up by slug.
*/
Route::get('s/{shop:slug}', [ShopPageController::class, 'show'])->name('customer.shop');
Route::post('s/{shop:slug}/uploads', [UploadController::class, 'store'])
    ->middleware('throttle:customer-chunks')->name('customer.uploads.store');
Route::post('s/{shop:slug}/uploads/{upload}/photo', [UploadController::class, 'photo'])
    ->middleware('throttle:customer-chunks')->name('customer.uploads.photo');
Route::post('s/{shop:slug}/orders', [CustomerOrderController::class, 'store'])->name('customer.orders.store');
Route::get('o/{publicId}', [CustomerOrderController::class, 'show'])->name('customer.order');
Route::get('o/{publicId}/status', [CustomerOrderController::class, 'status'])->name('customer.order.status');
Route::post('o/{publicId}/items', [CustomerOrderController::class, 'addItems'])
    ->middleware('throttle:customer-chunks')->name('customer.order.items');
Route::get('logo/{shop:slug}', [ShopSettingsController::class, 'logo'])->name('shop.logo');

/*
| Shop dashboard (§8).
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('onboarding/shop', [OnboardingController::class, 'create'])->name('onboarding.shop');
    Route::post('onboarding/shop', [OnboardingController::class, 'store'])->name('onboarding.shop.store');
    Route::post('shops/{shop}/switch', [OnboardingController::class, 'switch'])->name('shops.switch');

    Route::middleware(ResolveCurrentShop::class)->group(function () {
        Route::get('dashboard', [OrderBoardController::class, 'index'])->name('dashboard');
        Route::get('dashboard/history', [OrderBoardController::class, 'history'])->name('dashboard.history');

        Route::prefix('dashboard/items/{item}')->name('dashboard.items.')->group(function () {
            Route::post('print', [ItemController::class, 'print'])->name('print');
            Route::put('document', [ItemController::class, 'updateDocument'])->name('document');
            Route::put('photo-options', [ItemController::class, 'updatePhotoOptions'])->name('photo-options');
            Route::post('photo', [ItemController::class, 'savePhoto'])->name('photo');
            Route::post('auto-result', [ItemController::class, 'autoResult'])->name('auto-result');
            Route::get('files/{kind}', [ItemController::class, 'file'])->name('file');
        });

        Route::prefix('dashboard/orders/{order}')->name('dashboard.orders.')->group(function () {
            Route::post('print-all', [OrderActionController::class, 'printAll'])->name('print-all');
            Route::post('problem', [OrderActionController::class, 'problem'])->name('problem');
            Route::post('paid', [OrderActionController::class, 'paid'])->name('paid');
            Route::post('delivered', [OrderActionController::class, 'delivered'])->name('delivered');
            Route::post('cancel', [OrderActionController::class, 'cancel'])->name('cancel');
            Route::put('price', [OrderActionController::class, 'price'])->name('price');
            Route::post('reprint', [OrderActionController::class, 'reprint'])->name('reprint');
        });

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

            Route::get('poster', [PosterController::class, 'index'])->name('poster');
            Route::get('poster/{size}.pdf', [PosterController::class, 'pdf'])->name('poster.pdf');
            Route::get('poster/qr.svg', [PosterController::class, 'qr'])->name('poster.qr');
        });
    });
});

require __DIR__.'/settings.php';
