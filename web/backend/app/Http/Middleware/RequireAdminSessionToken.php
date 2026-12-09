<?php

namespace App\Http\Middleware;

use App\Support\ShopifyDomain;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * API Admin chỉ nhận session token do App Bridge cấp cho NHÂN VIÊN shop trong Shopify Admin.
 *
 * Vì sao cần: verify.shopify của package cố ý chấp nhận cả token của checkout/customer account extension
 * (token không có `sid` thì package bỏ qua bước kiểm `iss`). Token extension cũng ký bằng app secret nên
 * chữ ký vẫn đúng — nhưng nó được cấp cho KHÁCH HÀNG ngoài storefront, ai cũng lấy được trong trình duyệt
 * của mình. Nếu để lọt, khách gọi được /api/shop (email, địa chỉ thanh toán của shop) như chủ shop.
 *
 * Token Admin luôn có:  sid (phiên của nhân viên) và  iss = "https://{shop}/admin" khớp với dest.
 * Thiếu một trong hai → 401, không cho tới verify.shopify / InstallShopFromSessionToken.
 *
 * Middleware này CHỈ TỪ CHỐI, không cấp quyền gì: nó đọc payload mà chưa kiểm chữ ký,
 * việc kiểm chữ ký/hạn/aud vẫn do verify.shopify làm ngay sau đó. Token hỏng định dạng thì cho đi tiếp
 * để verify.shopify trả lỗi chuẩn (kèm header retry của App Bridge).
 */
class RequireAdminSessionToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $jwt = $request->bearerToken();
        if (! $jwt) {
            return $next($request); // thiếu token: verify.shopify xử lý
        }

        $claims = self::payload($jwt);
        if ($claims === null) {
            return $next($request); // hỏng định dạng: verify.shopify xử lý
        }

        $shop = ShopifyDomain::normalize(is_string($claims['dest'] ?? null) ? parse_url($claims['dest'], PHP_URL_HOST) ?? $claims['dest'] : null);
        $isAdminToken = ! empty($claims['sid'])
            && $shop !== null
            && ($claims['iss'] ?? null) === "https://{$shop}/admin";

        if (! $isAdminToken) {
            Log::warning('shopify.admin.non_admin_token_rejected', ['path' => $request->path(), 'shop' => $shop]);

            return response()->json([
                'message' => 'Session token không phải của Shopify Admin.',
                'code' => 'not_admin_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }

    /** Giải mã phần payload (base64url JSON) — KHÔNG kiểm chữ ký. */
    private static function payload(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : null;
    }
}
