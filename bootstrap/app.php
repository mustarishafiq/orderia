<?php

use App\Http\Controllers\BillWebhook;
use App\Http\Controllers\EasyParcelWebhook;
use App\Http\Controllers\MarketWebhook;
use App\Http\Controllers\PayWebhook;
use App\Http\Controllers\WhatsAppWebhook;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Dipanggil oleh sistem luar, jadi tiada sesi atau CSRF. Tandatangan disemak dalam controller.
        then: fn () => Route::middleware('throttle:1200,1')->group(function () {
            Route::get('webhooks/whatsapp/{hook}', [WhatsAppWebhook::class, 'verify'])->name('webhooks.whatsapp');
            Route::post('webhooks/whatsapp/{hook}', [WhatsAppWebhook::class, 'news']);
            Route::post('webhooks/payments/{hook}', PayWebhook::class)->name('webhooks.payments');
            Route::post('webhooks/billing/{hook}', BillWebhook::class)->name('webhooks.billing');
            Route::post('webhooks/easyparcel', EasyParcelWebhook::class)->name('webhooks.easyparcel');
            Route::post('webhooks/shopee', [MarketWebhook::class, 'shopee'])->name('webhooks.shopee');
            Route::post('webhooks/tiktok', [MarketWebhook::class, 'tiktok'])->name('webhooks.tiktok');
            Route::post('webhooks/lazada', [MarketWebhook::class, 'lazada'])->name('webhooks.lazada');
        }),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['tenant' => SetTenant::class]);
        $middleware->web(append: [SetLocale::class, SecureHeaders::class]);
        // Syarikat mesti ditetapkan sebelum rekod dalam URL dicari.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        $middleware->prependToPriorityList(before: SetTenant::class, prepend: SetLocale::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());
    })->create();
