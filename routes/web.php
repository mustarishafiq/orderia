<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BasketController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BundleController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CodController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\CourierLinkController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HourController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvoiceAskController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceLinkController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\MarketShipController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PackController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PickController;
use App\Http\Controllers\PointController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopfrontController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TillController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\TwoStepController;
use App\Http\Controllers\WaitController;
use App\Http\Controllers\WarehouseController;
use App\Models\Shopfront;
use App\Support\Photos;
use Illuminate\Support\Facades\Route;

Route::post('language/{locale}', [SettingController::class, 'language'])->middleware('throttle:60,1')->name('language');
Route::get('docs/api', [DeveloperController::class, 'guide'])->middleware('throttle:awam')->name('docs');
Route::get('docs/woocommerce.zip', [DeveloperController::class, 'woo'])->middleware('throttle:20,1,woo')->name('docs.woo');
Route::get('pricing', [BillingController::class, 'plans'])->middleware('throttle:awam')->name('pricing');
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'login'])->name('login');
    Route::post('login', [AuthController::class, 'enter'])->middleware('throttle:masuk');
    Route::get('login/code', [TwoStepController::class, 'ask'])->name('login.code');
    Route::post('login/code', [TwoStepController::class, 'enter'])->middleware('throttle:langkah');
    Route::get('register', [AuthController::class, 'register'])->name('register');
    Route::post('register', [AuthController::class, 'signUp'])->middleware('throttle:daftar');
    Route::get('forgot-password', [AuthController::class, 'forgot'])->name('password.request');
    Route::post('forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:daftar');
    Route::get('password/{token}', [AuthController::class, 'reset'])->name('password.reset');
    Route::post('password', [AuthController::class, 'saveReset'])->middleware('throttle:masuk')->name('password.save');
});
Route::get('invite/{token}', [AuthController::class, 'invite'])->middleware('throttle:masuk')->name('invite');
Route::post('invite/{token}', [AuthController::class, 'accept'])->middleware('throttle:masuk');

// Halaman awam untuk pembeli minta e-Invois. Pendek, sebab dicetak sebagai QR kecil pada label.
Route::prefix('e/{code}')->where(['code' => '[a-z0-9]{8}', 'number' => '[0-9]{1,9}'])->middleware('throttle:awam')->group(function () {
    Route::get('/', [InvoiceAskController::class, 'index'])->name('ask');
    Route::post('/', [InvoiceAskController::class, 'find'])->middleware('throttle:cari-order');
    Route::get('{number}', [InvoiceAskController::class, 'show'])->name('ask.order');
    Route::post('{number}', [InvoiceAskController::class, 'store'])->middleware('throttle:10,1');
});

// Kedai online. Pembeli tak perlu akaun: troli dalam sesi, dan halaman order dibuka dengan tanda yang tak boleh diteka.
Route::prefix('s/{slug}')->where(['slug' => Shopfront::SLUG, 'item' => '[0-9]{1,12}', 'number' => '[0-9]{1,9}', 'key' => '[a-f0-9]{12}'])->group(function () {
    Route::get('photos/{file}', [ShopController::class, 'photo'])->where('file', '[A-Za-z0-9]+\.webp')->middleware('throttle:kedai-gambar')->name('shop.photo');
    Route::middleware('throttle:kedai')->group(function () {
        Route::get('/', [ShopController::class, 'index'])->name('shop');
        Route::get('items/{item}', [ShopController::class, 'item'])->name('shop.item');
        Route::post('items/{item}/wait', [ShopController::class, 'wait'])->middleware('throttle:kedai-tunggu')->name('shop.wait');
        Route::delete('items/{item}/wait', [ShopController::class, 'unwait'])->middleware('throttle:kedai-tunggu');
        Route::post('cart', [ShopController::class, 'cart'])->name('shop.cart');
        Route::get('checkout', [ShopController::class, 'checkout'])->name('shop.checkout');
        Route::post('checkout', [ShopController::class, 'buy'])->middleware('throttle:kedai-beli');
        Route::post('shipping', [ShopController::class, 'shipping'])->name('shop.shipping');
        Route::post('keep', [ShopController::class, 'keep'])->withoutMiddleware('web')->middleware('throttle:kedai-simpan')->name('shop.keep');
        Route::get('carts/{basket}', [ShopController::class, 'basket'])->where('basket', '[A-Za-z0-9]{24}')->name('shop.basket');
        Route::post('code', [ShopController::class, 'code'])->middleware('throttle:kedai-kod')->name('shop.code');
        Route::get('orders/{number}/{key}', [ShopController::class, 'order'])->name('shop.order');
        Route::post('orders/{number}/{key}', [ShopController::class, 'proof'])->middleware('throttle:10,1');
        Route::post('orders/{number}/{key}/points', [ShopController::class, 'points'])->middleware('throttle:10,1')->name('shop.points');
        Route::post('orders/{number}/{key}/reviews', [ShopController::class, 'review'])->middleware('throttle:10,1')->name('shop.review');
    });
});

// Bayaran online. Pautan ni dihantar kepada pembeli, jadi kuncinya panjang dan rawak.
Route::prefix('pay/{key}')->where(['key' => '[a-z0-9]{24}', 'payment' => '[0-9]{1,12}'])->middleware('throttle:awam')->group(function () {
    Route::get('/', [PayController::class, 'show'])->name('pay.show');
    Route::post('/', [PayController::class, 'start'])->middleware('throttle:bayar')->name('pay.start');
    Route::get('{payment}', [PayController::class, 'back'])->name('pay.back');
    Route::match(['get', 'post'], '{payment}/demo', [PayController::class, 'demo'])->name('pay.demo');
});

Route::middleware(['auth', 'auth.session', 'tenant'])->group(function () {
    Route::post('logout', [AuthController::class, 'leave'])->name('logout');
    Route::get('/', HomeController::class)->name('home');
    Route::middleware('can:staff')->prefix('alerts')->group(function () {
        Route::get('/', [AlertController::class, 'show'])->name('alerts');
        Route::put('/', [AlertController::class, 'choose']);
        Route::post('seen', [AlertController::class, 'seen'])->name('alerts.seen');
        Route::get('settings', [AlertController::class, 'settings'])->name('alerts.settings');
        Route::put('send', [AlertController::class, 'send'])->name('alerts.send');
        Route::post('devices', [AlertController::class, 'device'])->middleware('throttle:20,1')->name('alerts.device');
        Route::delete('devices/{device}', [AlertController::class, 'forget'])->whereNumber('device')->name('alerts.forget');
        Route::post('test', [AlertController::class, 'test'])->middleware('throttle:5,1')->name('alerts.test');
    });
    Route::post('guide', [HomeController::class, 'guide'])->middleware(['can:staff', 'can:admin'])->name('guide');
    Route::get('photos/{path}', fn (string $path) => Photos::respond($path))->where('path', '.*')->name('photo');
    Route::get('account', [SettingController::class, 'account'])->name('account');
    Route::put('account', [SettingController::class, 'saveAccount']);
    Route::get('account/two-step', [TwoStepController::class, 'show'])->name('two');
    Route::middleware('throttle:langkah')->group(function () {
        Route::post('account/two-step', [TwoStepController::class, 'on'])->name('two.on');
        Route::put('account/two-step', [TwoStepController::class, 'codes'])->name('two.codes');
        Route::delete('account/two-step', [TwoStepController::class, 'off'])->name('two.off');
    });

    // Langganan kedai ni sendiri.
    Route::middleware(['can:staff', 'can:admin'])->prefix('billing')->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('billing');
        Route::get('checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
        Route::post('checkout', [BillingController::class, 'pay'])->middleware('throttle:10,1');
        Route::get('{bill}', [BillingController::class, 'back'])->whereNumber('bill')->name('billing.back');
        Route::match(['get', 'post'], '{bill}/demo', [BillingController::class, 'demo'])->whereNumber('bill')->name('billing.demo');
        Route::get('{bill}/receipt', [BillingController::class, 'receipt'])->whereNumber('bill')->name('billing.receipt');
    });

    // Pemilik sistem sahaja.
    Route::middleware(['can:staff', 'can:operator'])->prefix('owner')->group(function () {
        Route::get('/', [OwnerController::class, 'index'])->name('owner');
        Route::get('shops/{team}', [OwnerController::class, 'show'])->whereNumber('team')->name('owner.shop');
        Route::post('shops/{team}/payments', [OwnerController::class, 'record'])->whereNumber('team')->name('owner.record');
        Route::put('shops/{team}/terms', [OwnerController::class, 'terms'])->whereNumber('team')->name('owner.terms');
        Route::post('shops/{team}/pause', [OwnerController::class, 'pause'])->whereNumber('team')->name('owner.pause');
        Route::get('payments', [OwnerController::class, 'bills'])->name('owner.bills');
        Route::get('payments/export.csv', [OwnerController::class, 'csv'])->middleware('throttle:10,1')->name('owner.csv');
        Route::get('payments/{bill}/receipt', [OwnerController::class, 'receipt'])->whereNumber('bill')->name('owner.receipt');
        Route::post('payments/{bill}/settle', [OwnerController::class, 'solve'])->whereNumber('bill')->name('owner.solve');
        Route::get('plans', [OwnerController::class, 'plans'])->name('owner.plans');
        Route::post('plans', [OwnerController::class, 'savePlan'])->name('owner.plan.new');
        Route::put('plans/{plan}', [OwnerController::class, 'savePlan'])->whereNumber('plan')->name('owner.plan');
        Route::delete('plans/{plan}', [OwnerController::class, 'dropPlan'])->whereNumber('plan');
        Route::get('backups', [BackupController::class, 'index'])->name('owner.backups');
        Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:6,1');
        Route::post('backups/{backup}', [BackupController::class, 'download'])->whereNumber('backup')->middleware('throttle:10,1')->name('owner.backup');
        Route::get('settings', [OwnerController::class, 'settings'])->name('owner.settings');
        Route::put('settings', [OwnerController::class, 'save']);
        Route::post('settings/power', [OwnerController::class, 'power'])->name('owner.power');
        Route::post('settings/gateway', [OwnerController::class, 'connect'])->middleware('throttle:10,1')->name('owner.gateway');
        Route::delete('settings/gateway', [OwnerController::class, 'disconnect']);
    });

    // Staf jualan dan ejen hanya nampak komisen sendiri. Semakan ada dalam controller.
    Route::middleware('can:commission')->group(function () {
        Route::get('commission', [CommissionController::class, 'index'])->name('commission');
        Route::get('commission/{seller}', [CommissionController::class, 'show'])->whereNumber('seller')->name('commission.show');
        Route::get('commission/{seller}/export.csv', [CommissionController::class, 'csv'])->whereNumber('seller')->middleware('throttle:10,1')->name('commission.orders');
        Route::get('commission/payments/{payout}', [CommissionController::class, 'payment'])->whereNumber('payout')->name('commission.payment');
        Route::get('commission/payments/{payout}/print', [CommissionController::class, 'sheet'])->whereNumber('payout')->name('commission.print');
    });

    // Ejen luar hanya boleh sampai ke sini dan ke laluan di atas.
    Route::middleware('can:agent')->prefix('my')->group(function () {
        Route::get('orders', [AgentController::class, 'index'])->name('my.orders');
        Route::get('orders/new', [AgentController::class, 'create'])->name('my.create');
        Route::post('orders', [AgentController::class, 'store'])->middleware('throttle:60,1')->name('my.store');
        Route::post('orders/courier', [AutomationController::class, 'quote'])->middleware('throttle:240,1')->name('my.courier');
        Route::get('orders/{order}', [AgentController::class, 'show'])->whereNumber('order')->name('my.show');
        Route::put('orders/{order}', [AgentController::class, 'update'])->whereNumber('order')->name('my.update');
        Route::post('orders/{order}/cancel', [AgentController::class, 'cancel'])->whereNumber('order')->name('my.cancel');
        Route::post('orders/code', [PromotionController::class, 'check'])->middleware('throttle:60,1')->name('my.code');
        Route::get('products', [AgentController::class, 'products'])->name('my.products');
    });

    // Halaman kedai, untuk staf sahaja.
    Route::middleware('can:staff')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders');
        Route::match(['get', 'post'], 'orders/labels', [OrderController::class, 'labels'])->name('orders.labels');
        Route::post('orders/move', [OrderController::class, 'move'])->name('orders.move');
        Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('orders/{order}/warehouse', [OrderController::class, 'rehome'])->whereNumber('order')->name('orders.warehouse');
        Route::put('orders/{order}/tracking', [OrderController::class, 'tracking'])->name('orders.tracking');
        Route::middleware('can:sales')->group(function () {
            Route::get('orders/new', [OrderController::class, 'create'])->name('orders.create');
            Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
            Route::post('orders/courier', [AutomationController::class, 'quote'])->middleware('throttle:240,1')->name('orders.courier');
            Route::post('orders/code', [PromotionController::class, 'check'])->middleware('throttle:120,1')->name('orders.code');
            Route::get('orders/export.csv', [OrderController::class, 'csv'])->middleware('throttle:10,1')->name('orders.csv');
            Route::put('orders/{order}', [OrderController::class, 'update'])->name('orders.update');
            Route::post('orders/{order}/seller', [OrderController::class, 'seller'])->whereNumber('order')->middleware('can:admin')->name('orders.seller');
            Route::post('orders/{order}/paid', [OrderController::class, 'paid'])->name('orders.paid');
            Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

            Route::get('carts', [BasketController::class, 'index'])->name('baskets');
            Route::post('carts/{basket}', [BasketController::class, 'remind'])->whereNumber('basket')->name('baskets.remind');
            Route::delete('carts/{basket}', [BasketController::class, 'destroy'])->whereNumber('basket')->name('baskets.destroy');
            Route::get('waiting', [WaitController::class, 'index'])->name('waits');
            Route::post('waiting/{wait}', [WaitController::class, 'tell'])->whereNumber('wait')->name('waits.tell');
            Route::delete('waiting/{wait}', [WaitController::class, 'destroy'])->whereNumber('wait')->name('waits.destroy');
            Route::get('reviews', [ReviewController::class, 'index'])->name('reviews');
            Route::post('reviews', [ReviewController::class, 'many'])->name('reviews.many');
            Route::put('reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review')->name('reviews.update');
            Route::get('points', [PointController::class, 'index'])->name('points');
            Route::put('points', [PointController::class, 'update'])->middleware('can:admin')->name('points.update');
            Route::post('points/customers/{customer}', [PointController::class, 'swap'])->whereNumber('customer')->middleware('throttle:60,1')->name('points.swap');
            Route::post('points/customers/{customer}/adjust', [PointController::class, 'adjust'])->whereNumber('customer')->middleware('can:admin')->name('points.adjust');
            Route::delete('points/codes/{coupon}', [PointController::class, 'undo'])->whereNumber('coupon')->name('points.undo');
            Route::get('promotions', [PromotionController::class, 'index'])->name('promotions');
            Route::middleware('can:admin')->group(function () {
                Route::post('promotions/codes', [PromotionController::class, 'storeCode'])->name('coupons.store');
                Route::put('promotions/codes/{coupon}', [PromotionController::class, 'updateCode'])->whereNumber('coupon')->name('coupons.update');
                Route::delete('promotions/codes/{coupon}', [PromotionController::class, 'destroyCode'])->whereNumber('coupon')->name('coupons.destroy');
                Route::get('promotions/new', [PromotionController::class, 'create'])->name('promos.create');
                Route::post('promotions', [PromotionController::class, 'store'])->name('promos.store');
                Route::get('promotions/{promo}/edit', [PromotionController::class, 'edit'])->whereNumber('promo')->name('promos.edit');
                Route::put('promotions/{promo}', [PromotionController::class, 'update'])->whereNumber('promo')->name('promos.update');
                Route::delete('promotions/{promo}', [PromotionController::class, 'destroy'])->whereNumber('promo')->name('promos.destroy');
                Route::get('promotions/wholesale/{product}', [PromotionController::class, 'tiers'])->whereNumber('product')->name('wholesale.edit');
                Route::put('promotions/wholesale/{product}', [PromotionController::class, 'saveTiers'])->whereNumber('product')->name('wholesale.update');
            });

            Route::get('counter', [TillController::class, 'index'])->name('counter');
            Route::post('counter', [TillController::class, 'open'])->middleware('throttle:20,1');
            Route::get('counter/shifts', [TillController::class, 'shifts'])->name('counter.shifts');
            Route::get('counter/shifts/{shift}', [TillController::class, 'show'])->whereNumber('shift')->name('counter.shift');
            Route::post('counter/shifts/{shift}/sell', [TillController::class, 'sell'])->whereNumber('shift')->name('counter.sell');
            Route::post('counter/shifts/{shift}/cash', [TillController::class, 'cash'])->whereNumber('shift')->name('counter.cash');
            Route::post('counter/shifts/{shift}/close', [TillController::class, 'close'])->whereNumber('shift')->name('counter.close');
            Route::get('counter/shifts/{shift}/print', [TillController::class, 'sheet'])->whereNumber('shift')->name('counter.print');
            Route::get('orders/{order}/receipt', [TillController::class, 'receipt'])->whereNumber('order')->name('counter.receipt');

            Route::get('chats', [ChatController::class, 'index'])->name('chats');
            Route::post('chats/refresh', [ChatController::class, 'refresh'])->middleware('throttle:12,1')->name('chats.refresh');
            Route::post('chats/replies', [ChatController::class, 'save'])->name('chats.replies');
            Route::put('chats/replies/{reply}', [ChatController::class, 'save'])->name('chats.replies.save');
            Route::delete('chats/replies/{reply}', [ChatController::class, 'drop']);
            Route::post('chats/orders/{order}', [ChatController::class, 'open'])->middleware('throttle:30,1')->name('chats.open');
            Route::get('chats/{chat}', [ChatController::class, 'index'])->whereNumber('chat')->name('chats.show');
            Route::post('chats/{chat}', [ChatController::class, 'reply'])->whereNumber('chat')->middleware('throttle:60,1')->name('chats.reply');
            Route::post('chats/{chat}/done', [ChatController::class, 'done'])->whereNumber('chat')->name('chats.done');
            Route::put('chats/staff', [ChatController::class, 'staff'])->middleware('can:admin')->name('chats.staff');
            Route::post('chats/{chat}/holder', [ChatController::class, 'hold'])->whereNumber('chat')->name('chats.hold');
            Route::post('chats/{chat}/notes', [ChatController::class, 'note'])->whereNumber('chat')->middleware('throttle:60,1')->name('chats.note');
            Route::delete('chats/{chat}/notes/{message}', [ChatController::class, 'unnote'])->whereNumber('chat')->name('chats.unnote');
            Route::get('chats/{chat}/files/{message}', [ChatController::class, 'file'])->whereNumber('chat')->name('chats.file');
            Route::post('chats/{chat}/files/{message}', [ChatController::class, 'fetch'])->whereNumber('chat')->middleware('throttle:30,1')->name('chats.fetch');
            Route::post('chats/{chat}/again/{message}', [ChatController::class, 'again'])->whereNumber('chat')->middleware('throttle:60,1')->name('chats.again');
            Route::get('messages', [MessageController::class, 'index'])->name('messages');
            Route::post('messages/again', [MessageController::class, 'againAll'])->middleware('throttle:6,1')->name('messages.all');
            Route::post('messages/{message}/again', [MessageController::class, 'again'])->middleware('throttle:60,1')->name('messages.again');

            Route::get('payments', [PaymentController::class, 'index'])->name('payments');
            Route::get('payments/export.csv', [PaymentController::class, 'csv'])->middleware('throttle:10,1')->name('payments.csv');
            Route::post('payments/{payment}/settle', [PaymentController::class, 'solve'])->whereNumber('payment')->name('payments.solve');
            Route::post('orders/{order}/payment', [PaymentController::class, 'ask'])->whereNumber('order')->middleware('throttle:20,1')->name('payments.ask');

            Route::get('customers', [CustomerController::class, 'index'])->name('customers');
            Route::get('customers/find', [CustomerController::class, 'find'])->middleware('throttle:120,1')->name('customers.find');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
            Route::get('customers/old-orders', [CustomerController::class, 'past'])->name('past');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        });

        Route::get('orders/{order}/return', [ReturnController::class, 'create'])->whereNumber('order')->name('returns.create');
        Route::post('orders/{order}/return', [ReturnController::class, 'store'])->whereNumber('order');
        Route::get('returns', [ReturnController::class, 'index'])->name('returns');
        Route::get('returns/find', [ReturnController::class, 'find'])->name('returns.find');
        Route::get('returns/{ret}', [ReturnController::class, 'show'])->whereNumber('ret')->name('returns.show');
        Route::post('returns/{ret}/receive', [ReturnController::class, 'receive'])->middleware('can:stock')->name('returns.receive');
        Route::post('returns/{ret}/refund', [ReturnController::class, 'refund'])->middleware('can:sales')->name('returns.refund');
        Route::post('returns/{ret}/cancel', [ReturnController::class, 'cancel'])->name('returns.cancel');

        Route::middleware('can:stock')->group(function () {
            Route::get('pack', [PackController::class, 'index'])->name('pack');
            Route::get('pack/find', [PackController::class, 'find'])->name('pack.find');
            Route::get('pack/{order}', [PackController::class, 'show'])->whereNumber('order')->name('pack.show');
            Route::post('pack/{order}', [PackController::class, 'store'])->whereNumber('order')->name('pack.store');
            Route::post('picks', [PickController::class, 'store'])->name('picks.store');
            Route::get('picks/{pick}', [PickController::class, 'show'])->whereNumber('pick')->name('picks.show');
            Route::get('picks/{pick}/print', [PickController::class, 'sheet'])->whereNumber('pick')->name('picks.print');
            Route::post('picks/{pick}/tick', [PickController::class, 'tick'])->whereNumber('pick')->name('picks.tick');
            Route::post('picks/{pick}/finish', [PickController::class, 'finish'])->whereNumber('pick')->name('picks.finish');
            Route::delete('picks/{pick}', [PickController::class, 'destroy'])->whereNumber('pick')->name('picks.destroy');
        });

        Route::match(['get', 'post'], 'shipments/labels', [ShipmentController::class, 'labels'])->middleware('throttle:30,1')->name('shipments.labels');
        Route::middleware('can:stock')->group(function () {
            Route::post('shipments/pick', [ShipmentController::class, 'pick'])->name('shipments.pick');
            Route::get('shipments/new', [ShipmentController::class, 'create'])->name('shipments.create');
            Route::post('shipments', [ShipmentController::class, 'store'])->name('shipments.store');
            Route::get('shipments/{batch}', [ShipmentController::class, 'show'])->whereNumber('batch')->name('shipments.show');
            Route::post('shipments/{batch}/resend', [ShipmentController::class, 'resend'])->whereNumber('batch')->name('shipments.resend');
            Route::post('shipments/{batch}/give-up', [ShipmentController::class, 'giveUp'])->whereNumber('batch')->name('shipments.giveup');
            Route::post('shipments/refresh', [ShipmentController::class, 'refresh'])->middleware('throttle:20,1')->name('shipments.refresh');
            Route::post('shipments/{shipment}/cancel', [ShipmentController::class, 'cancel'])->whereNumber('shipment')->name('shipments.cancel');
        });

        Route::post('market/orders/{order}/refresh', [MarketShipController::class, 'refresh'])->middleware('throttle:30,1')->name('market.refresh');
        Route::post('market/orders/{order}/reload', [StoreController::class, 'refresh'])->middleware('throttle:30,1')->name('store.refresh');
        Route::middleware('can:sales')->group(function () {
            Route::post('market/orders/{order}/send', [StoreController::class, 'send'])->middleware('throttle:30,1')->name('store.send');
            Route::post('market/orders/{order}/checked', [StoreController::class, 'done'])->name('store.done');
        });
        Route::post('market/orders/{order}/answer', [MarketShipController::class, 'answer'])->middleware('can:sales')->name('market.answer');
        Route::middleware('can:stock')->group(function () {
            Route::post('market/ship/pick', [MarketShipController::class, 'pick'])->name('market.pick');
            Route::get('market/ship', [MarketShipController::class, 'create'])->name('market.ship');
            Route::post('market/ship', [MarketShipController::class, 'store']);
        });
        Route::middleware('can:admin')->group(function () {
            Route::get('market', [MarketController::class, 'index'])->name('market');
            Route::post('market/connect', [MarketController::class, 'connect'])->name('market.connect');
            Route::get('market/callback', [MarketController::class, 'callback'])->name('market.callback');
            Route::get('market/listings', [MarketController::class, 'listings'])->name('market.listings');
            Route::post('market/listings/products', [MarketController::class, 'make'])->name('market.make');
            Route::put('market/listings/{listing}', [MarketController::class, 'link'])->name('market.link');
            Route::post('market/{shop}/sync', [MarketController::class, 'sync'])->middleware('throttle:20,1')->name('market.sync');
            Route::put('market/{shop}/store', [StoreController::class, 'update'])->name('market.store');
            Route::put('market/{shop}/stock', [MarketController::class, 'stock'])->name('market.stock');
            Route::delete('market/{shop}', [MarketController::class, 'disconnect'])->name('market.off');
        });

        Route::middleware('can:sales')->group(function () {
            Route::get('cod', [CodController::class, 'index'])->name('cod');
            Route::post('cod/pick', [CodController::class, 'pick'])->name('cod.pick');
            Route::get('cod/new', [CodController::class, 'create'])->name('cod.create');
            Route::post('cod/new', [CodController::class, 'store']);
            Route::get('cod/{payout}', [CodController::class, 'show'])->whereNumber('payout')->name('cod.show');
            Route::post('cod/{payout}/undo', [CodController::class, 'undo'])->whereNumber('payout')->name('cod.undo');
        });

        Route::middleware('can:sales')->group(function () {
            Route::get('einvoices', [InvoiceController::class, 'index'])->name('einvoices');
            Route::post('einvoices/requests', [InvoiceController::class, 'approve'])->middleware('throttle:12,1')->name('einvoices.approve');
            Route::post('orders/{order}/einvoice/decline', [InvoiceController::class, 'decline'])->whereNumber('order')->name('einvoices.decline');
            Route::post('einvoices/settle', [InvoiceController::class, 'settle'])->middleware('throttle:30,1')->name('einvoices.settle');
            Route::get('einvoices/months/{month}', [InvoiceController::class, 'month'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('einvoices.month');
            Route::post('einvoices/months/{month}', [InvoiceController::class, 'storeMonth'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->middleware('throttle:10,1');
            Route::get('einvoices/{einvoice}', [InvoiceController::class, 'show'])->whereNumber('einvoice')->name('einvoices.show');
            Route::get('einvoices/{einvoice}/print', [InvoiceController::class, 'sheet'])->whereNumber('einvoice')->name('einvoices.print');
            Route::post('einvoices/{einvoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('einvoice')->middleware('throttle:12,1')->name('einvoices.cancel');
            Route::get('orders/{order}/einvoice', [InvoiceController::class, 'create'])->whereNumber('order')->name('einvoices.create');
            Route::post('orders/{order}/einvoice', [InvoiceController::class, 'store'])->whereNumber('order')->middleware('throttle:30,1');
        });

        Route::middleware('can:admin')->group(function () {
            Route::get('commission/export.csv', [CommissionController::class, 'summary'])->middleware('throttle:10,1')->name('commission.csv');
            Route::get('commission/rates', [CommissionController::class, 'rates'])->name('commission.rates');
            Route::put('commission/rates', [CommissionController::class, 'saveRate'])->name('commission.usual');
            Route::post('commission/rates/products', [CommissionController::class, 'special'])->name('commission.special');
            Route::delete('commission/rates/products/{product}', [CommissionController::class, 'plain'])->whereNumber('product')->name('commission.plain');
            Route::post('commission/sellers', [CommissionController::class, 'store'])->name('sellers.store');
            Route::put('commission/sellers/{seller}', [CommissionController::class, 'update'])->whereNumber('seller')->name('sellers.update');
            Route::post('commission/sellers/{seller}/login', [CommissionController::class, 'login'])->whereNumber('seller')->name('sellers.login');
            Route::delete('commission/sellers/{seller}/login', [CommissionController::class, 'logout'])->whereNumber('seller')->name('sellers.logout');
            Route::get('commission/{seller}/pay', [CommissionController::class, 'create'])->whereNumber('seller')->name('commission.pay');
            Route::post('commission/{seller}/pay', [CommissionController::class, 'pay'])->whereNumber('seller');
            Route::post('commission/payments/{payout}/undo', [CommissionController::class, 'undo'])->whereNumber('payout')->name('commission.undo');
        });

        Route::middleware('can:sales')->group(function () {
            Route::get('reports', [ReportController::class, 'index'])->name('reports');
            Route::get('reports/export.csv', [ReportController::class, 'csv'])->middleware('throttle:10,1')->name('reports.csv');
        });

        Route::middleware('can:stock')->group(function () {
            Route::get('warehouses', [WarehouseController::class, 'index'])->name('warehouses');
            Route::get('transfers/new', [TransferController::class, 'create'])->name('transfers.create');
            Route::post('transfers', [TransferController::class, 'store'])->name('transfers.store');
            Route::get('transfers/{transfer}', [TransferController::class, 'show'])->whereNumber('transfer')->name('transfers.show');
            Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->whereNumber('transfer')->name('transfers.receive');
            Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->whereNumber('transfer')->name('transfers.cancel');
        });
        Route::middleware('can:admin')->group(function () {
            Route::post('warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
            Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('warehouses.update');
            Route::post('warehouses/{warehouse}/raise', [WarehouseController::class, 'raise'])->whereNumber('warehouse')->name('warehouses.raise');
            Route::post('warehouses/{warehouse}/toggle', [WarehouseController::class, 'toggle'])->whereNumber('warehouse')->name('warehouses.toggle');
            Route::put('market/{shop}/warehouse', [MarketController::class, 'warehouse'])->name('market.warehouse');
        });

        Route::middleware('can:stock')->group(function () {
            Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases');
            Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
            Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->whereNumber('purchase')->name('purchases.receive');
        });
        Route::middleware('can:admin')->group(function () {
            Route::post('purchases/pick', [PurchaseController::class, 'pick'])->name('purchases.pick');
            Route::get('purchases/new', [PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
            Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->whereNumber('purchase')->name('purchases.edit');
            Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->whereNumber('purchase')->name('purchases.update');
            Route::get('purchases/{purchase}/print', [PurchaseController::class, 'sheet'])->whereNumber('purchase')->name('purchases.print');
            Route::post('purchases/{purchase}/order', [PurchaseController::class, 'order'])->whereNumber('purchase')->name('purchases.order');
            Route::post('purchases/{purchase}/close', [PurchaseController::class, 'close'])->whereNumber('purchase')->name('purchases.close');
            Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->whereNumber('purchase')->name('purchases.cancel');
            Route::post('purchases/{purchase}/pay', [PurchaseController::class, 'pay'])->whereNumber('purchase')->name('purchases.pay');
            Route::delete('purchases/{purchase}/pay', [PurchaseController::class, 'unpay'])->whereNumber('purchase')->name('purchases.unpay');
            Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers');
            Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        });

        Route::middleware('can:sales')->group(function () {
            Route::get('import', [ImportController::class, 'index'])->name('import');
            Route::get('import/template/{kind}', [ImportController::class, 'template'])->whereIn('kind', ['products', 'orders', 'customers', 'past'])->middleware('throttle:20,1')->name('import.template');
            Route::post('import', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('import.store');
            Route::get('import/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('import.show');
            Route::put('import/{import}', [ImportController::class, 'update'])->whereNumber('import')->name('import.update');
            Route::post('import/{import}/run', [ImportController::class, 'run'])->whereNumber('import')->name('import.run');
            Route::get('import/{import}/problems', [ImportController::class, 'problems'])->whereNumber('import')->name('import.problems');
            Route::post('import/{import}/undo', [ImportController::class, 'undo'])->whereNumber('import')->middleware('can:admin')->name('import.undo');
            Route::get('move', [ImportController::class, 'move'])->middleware('can:admin')->name('move');
            Route::delete('import/{import}', [ImportController::class, 'destroy'])->whereNumber('import')->name('import.destroy');
        });

        Route::get('products', [ProductController::class, 'index'])->name('products');
        Route::get('stock', [ProductController::class, 'stock'])->name('stock');
        Route::get('stock/history', [ProductController::class, 'history'])->name('stock.history');
        Route::get('stock/{product}', [ProductController::class, 'place'])->whereNumber('product')->name('stock.show');
        Route::put('stock/{product}/shelf', [ProductController::class, 'shelf'])->whereNumber('product')->middleware('can:stock')->name('stock.shelf');
        Route::post('stock/{product}', [ProductController::class, 'adjust'])->middleware('can:stock')->name('stock.adjust');
        Route::middleware('can:admin')->group(function () {
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::get('bundles/new', [BundleController::class, 'create'])->name('bundles.create');
            Route::post('bundles', [BundleController::class, 'store'])->name('bundles.store');
            Route::get('bundles/{product}/edit', [BundleController::class, 'edit'])->whereNumber('product')->name('bundles.edit');
            Route::put('bundles/{product}', [BundleController::class, 'update'])->whereNumber('product')->name('bundles.update');
            Route::get('shopfront', [ShopfrontController::class, 'show'])->name('shopfront');
            Route::put('shopfront', [ShopfrontController::class, 'save']);
            Route::post('shopfront', [ShopfrontController::class, 'flip'])->name('shopfront.flip');
            Route::get('shopfront/poster', [ShopfrontController::class, 'poster'])->name('shopfront.poster');
            Route::get('shopfront/products', [ShopfrontController::class, 'products'])->name('shopfront.products');
            Route::put('shopfront/products', [ShopfrontController::class, 'all'])->name('shopfront.all');
            Route::put('shopfront/products/{product}', [ShopfrontController::class, 'one'])->whereNumber('product')->name('shopfront.one');
            Route::get('activity', [ActivityController::class, 'index'])->name('activity');
            Route::get('activity/{src}', [ActivityController::class, 'show'])->whereIn('src', ['log', 'order', 'stock'])->name('activity.show');
            Route::get('export', [ExportController::class, 'index'])->name('export');
            Route::post('export', [ExportController::class, 'store'])->middleware('throttle:10,60,export');
            Route::post('export/{export}', [ExportController::class, 'download'])->whereNumber('export')->middleware('throttle:10,1,exportdl')->name('export.download');
            Route::delete('export/{export}', [ExportController::class, 'destroy'])->whereNumber('export')->name('export.destroy');
            Route::get('settings/developer', [DeveloperController::class, 'index'])->name('developer');
            Route::post('settings/developer/keys', [DeveloperController::class, 'key'])->middleware('throttle:10,1,devkey')->name('developer.key');
            Route::delete('settings/developer/keys/{key}', [DeveloperController::class, 'dropKey'])->whereNumber('key')->name('developer.key.drop');
            Route::post('settings/developer/webhooks', [DeveloperController::class, 'hook'])->middleware('throttle:10,1,devhook')->name('developer.hook');
            Route::put('settings/developer/webhooks/{hook}', [DeveloperController::class, 'saveHook'])->whereNumber('hook')->name('developer.hook.save');
            Route::delete('settings/developer/webhooks/{hook}', [DeveloperController::class, 'dropHook'])->whereNumber('hook');
            Route::post('settings/developer/webhooks/{hook}/secret', [DeveloperController::class, 'secret'])->whereNumber('hook')->name('developer.secret');
            Route::post('settings/developer/webhooks/{hook}/test', [DeveloperController::class, 'test'])->whereNumber('hook')->middleware('throttle:10,1,devtest')->name('developer.test');
            Route::post('settings/developer/sends', [DeveloperController::class, 'all'])->middleware('throttle:6,1,devall')->name('developer.all');
            Route::post('settings/developer/sends/{send}', [DeveloperController::class, 'again'])->whereNumber('send')->name('developer.again');
            Route::get('settings', [SettingController::class, 'index'])->name('settings');
            Route::put('settings', [SettingController::class, 'save']);
            Route::get('settings/courier', [CourierLinkController::class, 'show'])->name('courier');
            Route::put('settings/courier', [CourierLinkController::class, 'save']);
            Route::post('settings/courier/connect', [CourierLinkController::class, 'connect'])->name('courier.connect');
            Route::get('settings/courier/callback', [CourierLinkController::class, 'callback'])->name('courier.callback');
            Route::delete('settings/courier', [CourierLinkController::class, 'disconnect'])->name('courier.off');
            Route::get('settings/hours', [HourController::class, 'index'])->name('hours');
            Route::put('settings/hours', [HourController::class, 'save']);
            Route::post('settings/hours/closed', [HourController::class, 'addOff'])->name('hours.off');
            Route::delete('settings/hours/closed', [HourController::class, 'dropOff']);
            Route::put('settings/hours/away', [HourController::class, 'away'])->name('hours.away');
            Route::get('settings/automation', [AutomationController::class, 'index'])->name('automation');
            Route::put('settings/automation/process', [AutomationController::class, 'process'])->name('automation.process');
            Route::post('settings/automation/process', [AutomationController::class, 'catchUp'])->name('automation.catchup');
            Route::put('settings/automation/cancel', [AutomationController::class, 'cancel'])->name('automation.cancel');
            Route::put('settings/automation/courier', [AutomationController::class, 'usual'])->name('automation.usual');
            Route::post('settings/automation/rules', [AutomationController::class, 'store'])->name('automation.store');
            Route::put('settings/automation/rules/{rule}', [AutomationController::class, 'update'])->whereNumber('rule')->name('automation.update');
            Route::post('settings/automation/rules/{rule}/raise', [AutomationController::class, 'raise'])->whereNumber('rule')->name('automation.raise');
            Route::delete('settings/automation/rules/{rule}', [AutomationController::class, 'destroy'])->whereNumber('rule')->name('automation.destroy');
            Route::get('settings/messages', [MessageController::class, 'settings'])->name('notices');
            Route::put('settings/messages', [MessageController::class, 'save']);
            Route::post('settings/messages/test', [MessageController::class, 'test'])->middleware('throttle:10,1')->name('notices.test');
            Route::post('settings/messages/whatsapp', [MessageController::class, 'connect'])->middleware('throttle:10,1')->name('notices.connect');
            Route::post('settings/messages/templates', [MessageController::class, 'templates'])->middleware('throttle:10,1')->name('notices.templates');
            Route::delete('settings/messages/whatsapp', [MessageController::class, 'disconnect'])->name('notices.off');
            Route::get('settings/payments', [PaymentController::class, 'settings'])->name('gateway');
            Route::post('settings/payments', [PaymentController::class, 'connect'])->middleware('throttle:10,1');
            Route::put('settings/payments', [PaymentController::class, 'save']);
            Route::delete('settings/payments', [PaymentController::class, 'disconnect']);
            Route::get('settings/einvoice', [InvoiceLinkController::class, 'show'])->name('einvoice.link');
            Route::put('settings/einvoice', [InvoiceLinkController::class, 'save']);
            Route::post('settings/einvoice', [InvoiceLinkController::class, 'connect'])->middleware('throttle:10,1');
            Route::delete('settings/einvoice', [InvoiceLinkController::class, 'disconnect']);
            Route::put('settings/einvoice/requests', [InvoiceLinkController::class, 'ask'])->name('einvoice.ask');
            Route::get('settings/einvoice/poster', [InvoiceLinkController::class, 'poster'])->name('einvoice.poster');
            Route::post('settings/staff', [SettingController::class, 'addStaff'])->name('staff.store');
            Route::put('settings/staff/{user}', [SettingController::class, 'saveStaff'])->name('staff.update');
            Route::post('settings/staff/{user}/invite', [SettingController::class, 'invite'])->name('staff.invite');
            Route::put('settings/two-step', [TwoStepController::class, 'need'])->name('staff.two');
            Route::delete('settings/staff/{user}/two-step', [TwoStepController::class, 'reset'])->middleware('throttle:langkah')->name('staff.two.off');
        });
    });
});

// Supaya halaman 404 pun ikut bahasa pilihan.
Route::fallback(fn () => abort(404));
