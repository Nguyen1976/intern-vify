<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Osiset\ShopifyApp\Exceptions\HttpException as ShopifyHttpException;
use Osiset\ShopifyApp\Exceptions\SignatureVerificationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chuẩn hoá lỗi xác thực của API về HTTP 401 (package trả 400/403 tuỳ trường hợp).
 *
 * Token thiếu/hỏng/hết hạn còn kèm header `X-Shopify-Retry-Invalid-Session-Request: 1`:
 * theo chuẩn Shopify, App Bridge thấy header này sẽ lấy session token mới và gửi lại request.
 * Giả mạo tên shop thì không kèm header (gửi lại cũng không hợp lệ).
 *
 * Đặt NGOÀI CÙNG nhóm middleware API.
 */
class NormalizeShopifyAuthErrors
{
    private const SHOP_MISMATCH = 'Request shop does not match session token.';

    /** Lỗi không thuộc về xác thực (giữ nguyên mã của package). */
    private const NOT_AUTH_ERRORS = [
        'Shop is not installed or missing data.',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $e = $response->exception ?? null;

        if ($e instanceof SignatureVerificationException) {
            return $this->unauthorized('Chữ ký yêu cầu không hợp lệ.', retry: false);
        }

        if (! $e instanceof ShopifyHttpException) {
            return $response;
        }

        if ($e->getMessage() === self::SHOP_MISMATCH) {
            return $this->unauthorized('Tên shop trong yêu cầu không khớp session token.', retry: false);
        }

        if (in_array($e->getMessage(), self::NOT_AUTH_ERRORS, true)) {
            return $response;
        }

        // Còn lại đều là lỗi session token: thiếu, sai định dạng, sai chữ ký, sai aud/iss, hết hạn...
        // (sai chữ ký package báo bằng message chung của thư viện Assert, nên không so khớp theo message)
        return $this->unauthorized('Session token không hợp lệ hoặc đã hết hạn.', retry: true);
    }

    private function unauthorized(string $message, bool $retry): Response
    {
        $response = response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED);

        if ($retry) {
            $response->headers->set('X-Shopify-Retry-Invalid-Session-Request', '1');
        }

        return $response;
    }
}
