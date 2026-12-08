<?php

use App\Http\Middleware\ShopifyIframeProtection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('login'))->name('login');

Route::post('/login', function (Request $request) {
    $shop = strtolower(trim($request->input('shop', '')));
    $shop = preg_replace('#^https?://#', '', $shop);
    $shop = rtrim($shop, '/');
    if (! str_ends_with($shop, '.myshopify.com')) {
        $shop .= '.myshopify.com';
    }

    if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $shop)) {
        return back()->withErrors(['shop' => 'Tên miền không hợp lệ'])->withInput();
    }

    return redirect()->route('authenticate', ['shop' => $shop]);
})->name('login.submit');

/*
| PRODUCTION: phục vụ bản build của web/frontend (npm run build -> public/spa).
| Khi dev, Vite phục vụ frontend nên các route này không được gọi tới.
*/
$spa = function () {
    $index = public_path('spa/index.html');
    abort_unless(is_file($index), 404, 'Frontend chưa được build: chạy `npm run build` trong web/frontend.');

    $html = str_replace('%SHOPIFY_API_KEY%', e(config('shopify-app.api_key')), file_get_contents($index));

    return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
};

Route::middleware(ShopifyIframeProtection::class)->group(function () use ($spa) {
    Route::get('/', $spa)->name('home');
    Route::get('/{path}', $spa)
        ->where('path', '^(?!api/|authenticate|webhook|login|billing|spa/|up$).*$');
});
