<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Osiset\ShopifyApp\Contracts\Queries\Shop as IShopQuery;
use Osiset\ShopifyApp\Objects\Values\SessionToken;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * FE và BE tách riêng nên Laravel không thấy request mở trang đầu tiên (có id_token + hmac).
 * Shopify tự cài app (managed install, scopes khai trong shopify.app.toml); ở request API đầu tiên
 * của một shop chưa có access token, middleware này dùng session token (Bearer) để token-exchange
 * lấy offline access token, rồi chạy các bước sau cài đặt (webhooks, after_authenticate_job).
 *
 * Đặt TRƯỚC verify.shopify.
 */
class InstallShopFromSessionToken
{
    public function __construct(
        private IShopQuery $shopQuery,
        private AuthenticateShop $authenticateShop,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if (! $bearer) {
            return $next($request);
        }

        try {
            // Xác thực chữ ký + hạn của token; token lỗi thì để verify.shopify trả lỗi chuẩn
            $token = SessionToken::fromNative($bearer);
        } catch (Throwable) {
            return $next($request);
        }

        $shop = $this->shopQuery->getByDomain($token->getShopDomain(), [], true);
        $needsInstall = ! $shop
            || $shop->trashed()
            || $shop->getAccessToken()->isEmpty()
            || $shop->hasCorruptExpiringTokenState();

        if ($needsInstall) {
            [$result, $status] = ($this->authenticateShop)(Request::create('/', 'GET', [
                'shop' => $token->getShopDomain()->toNative(),
                'id_token' => $bearer,
            ]));

            if ($status !== true) {
                return response()->json([
                    'message' => 'Không cài đặt được app cho shop này.',
                    'reauthorize_url' => $result['url'] ?? null,
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }
}
