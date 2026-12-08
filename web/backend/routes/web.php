<?php

use App\Http\Controllers\Auth\ShopifyOAuthController;
use App\Http\Middleware\ShopifyIframeProtection;
use Illuminate\Support\Facades\Route;

/*
| OAuth: bắt đầu từ màn đăng nhập (React /login) và nhận callback từ Shopify.
| Thay cho route `authenticate` của package (xem manual_routes trong config/shopify-app.php).
*/
Route::get('/authenticate', ShopifyOAuthController::class)->name('authenticate');

/*
| PRODUCTION: phục vụ bản build của web/frontend (npm run build -> public/spa), kể cả /login.
| Khi dev, Vite phục vụ frontend nên các route này không được gọi tới.
*/
$spa = function () {
    $index = public_path('spa/index.html');
    abort_unless(is_file($index), 404, 'Frontend chưa được build: chạy `npm run build`.');

    $html = str_replace('%SHOPIFY_API_KEY%', e(config('shopify-app.api_key')), file_get_contents($index));

    return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
};

Route::middleware(ShopifyIframeProtection::class)->group(function () use ($spa) {
    Route::get('/', $spa)->name('home');
    Route::get('/login', $spa)->name('login');
    Route::get('/{path}', $spa)
        ->where('path', '^(?!api/|authenticate|webhook|billing|spa/|up$).*$');
});
