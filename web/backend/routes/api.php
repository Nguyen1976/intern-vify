<?php

use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Middleware\InstallShopFromSessionToken;
use App\Http\Middleware\NormalizeShopifyAuthErrors;
use Illuminate\Support\Facades\Route;

/*
| API cho frontend React. MỌI request bắt buộc mang session token JWT của Shopify
| (Authorization: Bearer <id_token>, do App Bridge cấp):
|   NormalizeShopifyAuthErrors   lỗi xác thực -> 401 (+ header retry chuẩn App Bridge)
|   InstallShopFromSessionToken  shop mới (managed install) -> token exchange lấy access token
|   verify.shopify               kiểm chữ ký/hạn/aud của JWT, từ chối shop giả mạo, đăng nhập shop
| Shop luôn lấy từ token ($request->user()), không bao giờ từ tham số.
*/
Route::middleware([NormalizeShopifyAuthErrors::class, InstallShopFromSessionToken::class, 'verify.shopify'])
    ->group(function () {
        Route::get('/session', SessionController::class);

        Route::get('/shop', [ShopController::class, 'show']);
        Route::post('/shop/sync', [ShopController::class, 'sync']);

        Route::get('/products', [ProductController::class, 'index']);
    });
