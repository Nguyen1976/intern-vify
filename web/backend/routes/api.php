<?php

use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\OrderEventController;
use App\Http\Controllers\Api\OrderHistorySettingsController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Storefront\SessionController as StorefrontSessionController;
use App\Http\Middleware\InstallShopFromSessionToken;
use App\Http\Middleware\NormalizeShopifyAuthErrors;
use App\Http\Middleware\RequireAdminSessionToken;
use Illuminate\Support\Facades\Route;

/*
| API cho frontend React. MỌI request bắt buộc mang session token JWT của Shopify
| (Authorization: Bearer <id_token>, do App Bridge cấp):
|   NormalizeShopifyAuthErrors   lỗi xác thực -> 401 (+ header retry chuẩn App Bridge)
|   RequireAdminSessionToken     chỉ nhận token Admin (có sid, iss = https://{shop}/admin), chặn token extension
|   InstallShopFromSessionToken  shop mới (managed install) -> token exchange lấy access token
|   verify.shopify               kiểm chữ ký/hạn/aud của JWT, từ chối shop giả mạo, đăng nhập shop
| Shop luôn lấy từ token ($request->user()), không bao giờ từ tham số.
*/
Route::middleware([NormalizeShopifyAuthErrors::class, RequireAdminSessionToken::class, InstallShopFromSessionToken::class, 'verify.shopify'])
    ->group(function () {
        Route::get('/session', SessionController::class);

        Route::get('/shop', [ShopController::class, 'show']);
        Route::post('/shop/sync', [ShopController::class, 'sync']);

        Route::get('/products', [ProductController::class, 'index']);

        // Gói cước + lượt đã dùng tháng này (US2). Chỉ Admin — Storefront không được xem thông tin gói.
        Route::get('/billing', [BillingController::class, 'show']);
        // Chọn gói: trả phí → URL duyệt charge của Shopify; Free → huỷ gói trả phí
        Route::post('/billing/subscribe', [BillingController::class, 'subscribe']);

        // Lịch sử thay đổi đơn hàng (US5) — hợp đồng JSON: diagram/us5/04-dashboard-api
        Route::get('/order-events/types', [OrderEventController::class, 'types']);
        Route::get('/order-events', [OrderEventController::class, 'index']);
        // Không dùng whereNumber: route lạ phải qua xác thực trước (401), controller tự trả 404 nếu id không phải số
        Route::get('/orders/{orderId}/events', [OrderEventController::class, 'forOrder']);
        Route::get('/settings/order-history', [OrderHistorySettingsController::class, 'show']);
        Route::put('/settings/order-history', [OrderHistorySettingsController::class, 'update']);
    });

/*
| API cho phía Storefront: gọi từ UI extension của Shopify (customer account / checkout), KHÔNG phải từ Admin.
| Bắt buộc session token JWT của extension (Authorization: Bearer, lấy bằng shopify.sessionToken.get()),
| kiểm bởi verify.storefront. Shop lấy từ claim `dest` của token, không bao giờ từ tham số.
| CORS chỉ mở cho nhóm này (config/cors.php) vì extension chạy ở origin của Shopify.
*/
Route::prefix('storefront')
    ->middleware('verify.storefront')
    ->group(function () {
        Route::get('/session', StorefrontSessionController::class);
    });
