<?php

use App\Http\Middleware\EnforceItemsPerAction;
use App\Http\Middleware\EnforcePlanQuota;
use App\Http\Middleware\VerifyStorefrontSessionToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Webhook Shopify: nạp không kèm middleware group nào (không session/CSRF), xem routes/webhooks.php.
        then: function () {
            Route::group([], base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            // Session token của UI extension phía Storefront (routes/api.php, nhóm /api/storefront)
            'verify.storefront' => VerifyStorefrontSessionToken::class,

            // Hạn mức gói (US2) — dùng được cho cả Admin API lẫn Storefront API, đặt SAU middleware xác thực:
            //   plan.quota:order_edits_per_month   mỗi request thành công tiêu 1 lượt của tháng
            //   plan.items:line_items              số phần tử của mảng line_items <= max_items_per_action
            'plan.quota' => EnforcePlanQuota::class,
            'plan.items' => EnforceItemsPerAction::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
