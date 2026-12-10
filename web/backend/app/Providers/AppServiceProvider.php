<?php

namespace App\Providers;

use App\Http\Middleware\ShopifyIframeProtection;
use App\Shopify\ShopCommand;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Osiset\ShopifyApp\Contracts\Commands\Shop;
use Osiset\ShopifyApp\Http\Middleware\IframeProtection;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            IframeProtection::class,
            ShopifyIframeProtection::class
        );

        // US2 · BE-8: bản ghi shop không còn cột plan_id → thay lệnh ghi shop của package (xem App\Shopify\ShopCommand).
        // Provider của app đăng ký SAU provider package nên bản này đè lên singleton của package.
        $this->app->singleton(
            Shop::class,
            fn ($app) => new ShopCommand($app->make(\Osiset\ShopifyApp\Contracts\Queries\Shop::class))
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
