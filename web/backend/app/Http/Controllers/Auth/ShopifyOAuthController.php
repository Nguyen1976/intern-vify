<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\ShopifyDomain;
use Gnikyt\BasicShopifyAPI\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Osiset\ShopifyApp\Contracts\ApiHelper as IApiHelper;
use Osiset\ShopifyApp\Objects\Enums\AuthMode;
use Osiset\ShopifyApp\Util;
use Symfony\Component\HttpFoundation\Response;

/**
 * OAuth (authorization code grant) theo đúng quy trình Shopify:
 *
 *  1. GET /authenticate?shop=xxx.myshopify.com          (từ màn đăng nhập)
 *     -> kiểm tra tên miền, sinh `state` (nonce) lưu session, chuyển sang trang cấp quyền của Shopify.
 *  2. GET /authenticate?code=..&hmac=..&shop=..&state=..&host=..&timestamp=..   (Shopify gọi lại)
 *     -> kiểm tra HMAC + state + tên miền TRƯỚC khi đổi code lấy access token,
 *        cài shop, đồng bộ hồ sơ shop (after_authenticate_job), rồi mở app nhúng trong Admin.
 *
 * Không có bước nào tin tham số `shop` khi chưa được ký (HMAC) hoặc chưa được người dùng chủ động nhập.
 */
class ShopifyOAuthController extends Controller
{
    private const SESSION_KEY = 'shopify_oauth';

    public function __invoke(Request $request, IApiHelper $apiHelper, AuthenticateShop $authenticateShop): Response
    {
        return $request->has('code')
            ? $this->callback($request, $apiHelper, $authenticateShop)
            : $this->begin($request, $apiHelper);
    }

    /** Bước 1: bắt đầu OAuth cho tên miền người dùng nhập. */
    private function begin(Request $request, IApiHelper $apiHelper): RedirectResponse
    {
        $shop = ShopifyDomain::normalize($request->query('shop'));
        if ($shop === null) {
            return redirect('/login?error=invalid_shop');
        }

        $state = Str::random(40);
        $request->session()->put(self::SESSION_KEY, ['state' => $state, 'shop' => $shop]);

        $authUrl = $apiHelper
            ->make(new Session($shop))
            ->buildAuthUrl(AuthMode::OFFLINE(), (string) Util::getShopifyConfig('api_scopes'));

        return redirect()->away($authUrl.'&state='.urlencode($state));
    }

    /** Bước 2: Shopify gọi lại sau khi chủ shop cấp quyền. */
    private function callback(Request $request, IApiHelper $apiHelper, AuthenticateShop $authenticateShop): Response
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        $query = $request->query();
        $shop = ShopifyDomain::normalize($query['shop'] ?? null);

        $valid = $shop !== null
            && $apiHelper->make()->verifyRequest($query)                                   // chữ ký của Shopify
            && is_array($pending) && is_string($query['state'] ?? null)
            && hash_equals((string) $pending['state'], $query['state'])                   // chống CSRF
            && hash_equals((string) $pending['shop'], $shop);                             // đúng shop đã yêu cầu

        if (! $valid) {
            return response()->json(['message' => 'Yêu cầu xác thực OAuth không hợp lệ.'], Response::HTTP_UNAUTHORIZED);
        }

        [, $status] = $authenticateShop($request);
        if ($status !== true) {
            return redirect('/login?error=oauth_failed');
        }

        return redirect()->away($this->embeddedAppUrl($shop, $query['host'] ?? null));
    }

    /**
     * URL mở app nhúng trong Admin (chuẩn App Bridge). `host` nằm trong query đã được kiểm HMAC,
     * vẫn kiểm định dạng để không thể bị dùng làm open redirect.
     */
    private function embeddedAppUrl(string $shop, ?string $host): string
    {
        $apiKey = Util::getShopifyConfig('api_key');
        $decoded = is_string($host) ? base64_decode(strtr($host, '-_', '+/'), true) : false;

        if (is_string($decoded) && (
            preg_match('#^admin\.shopify\.com/store/[a-z0-9][a-z0-9-]*$#', $decoded)
            || $decoded === "{$shop}/admin"
        )) {
            return "https://{$decoded}/apps/{$apiKey}";
        }

        return "https://{$shop}/admin/apps/{$apiKey}";
    }
}
