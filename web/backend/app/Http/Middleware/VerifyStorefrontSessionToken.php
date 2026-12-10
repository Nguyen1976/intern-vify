<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ShopifyDomain;
use Closure;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Xác thực request từ phía Storefront (UI extension của Shopify: customer account, checkout).
 *
 * Extension lấy token bằng `shopify.sessionToken.get()` rồi gửi `Authorization: Bearer <jwt>`.
 * Token là JWT HS256, ký bằng app secret (chỉ Shopify và backend mình biết) → giả mạo là không thể
 * nếu kiểm đúng chữ ký. Claim dùng tới:
 *   aud  = client id (API key) của app      → token cấp cho ĐÚNG app này
 *   dest = tên miền shop                     → shop của request (nguồn sự thật DUY NHẤT về shop)
 *   sub  = gid khách hàng (chỉ có khi khách đăng nhập + app có read_customers) — có thể vắng
 *   exp / nbf / iat                          → còn hạn (token sống ~5 phút)
 *
 * Khác token của Admin (do verify.shopify kiểm): token extension thường KHÔNG có `iss` và `sub` là khách hàng,
 * không phải nhân viên shop. Vì vậy dùng middleware riêng, không dùng chung verify.shopify.
 *
 * Kết quả đặt vào request attributes để controller dùng (KHÔNG đăng nhập vào guard, request không có trạng thái):
 *   storefront.shop         User (shop đang cài app)
 *   storefront.customer_id  string|null  gid khách hàng
 *
 * Mọi lỗi → 401 JSON { message, code }. Shop chỉ lấy từ token, mọi tham số `shop` khác token → 401.
 */
class VerifyStorefrontSessionToken
{
    /** Cho phép lệch đồng hồ giữa server mình và Shopify (giây). */
    private const LEEWAY_SECONDS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $jwt = $request->bearerToken();
        if (! $jwt) {
            return $this->deny($request, 'token_missing', 'Thiếu session token.');
        }

        // 1) Chữ ký + hạn dùng. decode() ném exception nếu: sai chữ ký, sai thuật toán (chỉ nhận HS256),
        //    hết hạn (exp), chưa tới hạn dùng (nbf/iat ở tương lai), JWT hỏng.
        try {
            $previousLeeway = JWT::$leeway;
            JWT::$leeway = self::LEEWAY_SECONDS;
            $claims = (array) JWT::decode($jwt, new Key((string) config('shopify-app.api_secret'), 'HS256'));
        } catch (Throwable $e) {
            return $this->deny($request, 'token_invalid', 'Session token không hợp lệ hoặc đã hết hạn.', ['error' => class_basename($e)]);
        } finally {
            JWT::$leeway = $previousLeeway ?? 0;
        }

        // decode() chỉ kiểm exp khi token CÓ exp → bắt buộc phải có, token vô hạn là không chấp nhận.
        if (! isset($claims['exp'])) {
            return $this->deny($request, 'token_invalid', 'Session token thiếu thời hạn.');
        }

        // 2) Token phải được cấp cho app này. aud có thể là chuỗi hoặc mảng.
        $audiences = (array) ($claims['aud'] ?? []);
        if (! in_array((string) config('shopify-app.api_key'), $audiences, true)) {
            return $this->deny($request, 'token_wrong_audience', 'Session token không dành cho ứng dụng này.');
        }

        // 3) Shop lấy từ `dest`. Chấp nhận cả "shop.myshopify.com" và "https://shop.myshopify.com".
        $shopDomain = ShopifyDomain::normalize($claims['dest'] ?? null);
        if ($shopDomain === null) {
            return $this->deny($request, 'token_invalid_shop', 'Session token không có shop hợp lệ.');
        }

        // Nếu token có `iss` (vd token Admin) thì nó phải chỉ về cùng shop với `dest`.
        if (isset($claims['iss']) && ShopifyDomain::normalize(parse_url((string) $claims['iss'], PHP_URL_HOST)) !== $shopDomain) {
            return $this->deny($request, 'token_invalid_shop', 'Session token có iss và dest không khớp.');
        }

        // 4) Không tin mọi nguồn "shop" khác: có gửi kèm thì phải trùng với token, lệch là giả mạo.
        if ($this->hasConflictingShop($request, $shopDomain)) {
            return $this->deny($request, 'shop_mismatch', 'Tham số shop không khớp với session token.', ['shop' => $shopDomain]);
        }

        // 5) Shop phải đang cài app: có bản ghi chưa soft-delete và còn access token.
        //    (Gỡ app → AppUninstalledJob soft-delete + xoá token → token extension cũ không còn tác dụng.)
        $shop = User::where('name', $shopDomain)->first();
        if ($shop === null || blank($shop->password)) {
            return $this->deny($request, 'shop_not_installed', 'Ứng dụng chưa được cài trên cửa hàng này.', ['shop' => $shopDomain]);
        }

        $request->attributes->set('storefront.shop', $shop);
        $request->attributes->set('storefront.customer_id', isset($claims['sub']) ? (string) $claims['sub'] : null);

        return $next($request);
    }

    private function hasConflictingShop(Request $request, string $shopDomain): bool
    {
        $candidates = [
            $request->query('shop'),
            $request->query('shopDomain'),
            $request->input('shop'),
            $request->input('shopDomain'),
            $request->header('X-Shop-Domain'),
            $request->header('X-Shopify-Shop-Domain'),
        ];

        foreach ($candidates as $value) {
            if ($value !== null && ShopifyDomain::normalize($value) !== $shopDomain) {
                return true;
            }
        }

        return false;
    }

    private function deny(Request $request, string $code, string $message, array $context = []): JsonResponse
    {
        // Không log token (là credential); chỉ log lý do + đường dẫn để điều tra.
        Log::warning('shopify.storefront.auth_rejected', ['code' => $code, 'path' => $request->path()] + $context);

        return response()->json(['message' => $message, 'code' => $code], Response::HTTP_UNAUTHORIZED);
    }
}
