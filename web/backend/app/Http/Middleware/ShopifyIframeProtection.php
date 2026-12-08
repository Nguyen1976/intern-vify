<?php

namespace App\Http\Middleware;

use App\Support\ShopifyDomain;
use Closure;
use Illuminate\Http\Request;
use Osiset\ShopifyApp\Contracts\ApiHelper as IApiHelper;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Header CSP frame-ancestors: chỉ cho phép nhúng app trong Shopify Admin.
 * Tên miền shop chỉ được thêm vào khi lấy từ shop đã xác thực, hoặc từ query có chữ ký HMAC hợp lệ
 * của Shopify, không bao giờ tin tham số `shop` truyền thẳng.
 */
class ShopifyIframeProtection
{
    public function __construct(private IApiHelper $apiHelper) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $shop = $this->verifiedShop($request);
        $ancestors = 'https://admin.shopify.com'.($shop ? " https://{$shop}" : '');
        $response->headers->set('Content-Security-Policy', "frame-ancestors {$ancestors};");

        return $response;
    }

    private function verifiedShop(Request $request): ?string
    {
        $user = $request->user();
        if ($user && method_exists($user, 'getDomain')) {
            return ShopifyDomain::normalize($user->getDomain()->toNative());
        }

        $query = $request->query();
        if (! isset($query['shop'], $query['hmac'], $query['timestamp'])) {
            return null;
        }

        try {
            return $this->apiHelper->make()->verifyRequest($query)
                ? ShopifyDomain::normalize($query['shop'])
                : null;
        } catch (Throwable) {
            return null;
        }
    }
}
