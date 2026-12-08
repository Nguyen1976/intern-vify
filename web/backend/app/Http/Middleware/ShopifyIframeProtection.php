<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ShopifyIframeProtection
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $shop = auth()->user()?->name;  // domain lấy từ shop đã xác thực
        if (! $shop) {
            $q = strtolower((string) $request->query('shop', ''));
            // chỉ dùng cho header CSP, không dùng để xác thực
            $shop = preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $q) ? $q : null;
        }

        $ancestors = 'https://admin.shopify.com' . ($shop ? " https://{$shop}" : '');
        $response->headers->set('Content-Security-Policy', "frame-ancestors {$ancestors};");

        return $response;
    }
}