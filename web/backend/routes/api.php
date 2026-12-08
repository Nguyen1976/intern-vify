<?php

use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Middleware\InstallShopFromSessionToken;
use Illuminate\Support\Facades\Route;

/*
| API cho frontend React. Mọi request phải mang session token (Authorization: Bearer <id_token>)
| do App Bridge cấp. InstallShopFromSessionToken lo cài shop lần đầu, verify.shopify xác thực
| token và đăng nhập shop ($request->user()).
*/
Route::middleware([InstallShopFromSessionToken::class, 'verify.shopify'])->group(function () {
    Route::get('/shop', [ShopController::class, 'show']);
    Route::post('/shop/sync', [ShopController::class, 'sync']);

    Route::get('/products', [ProductController::class, 'index']);
});
