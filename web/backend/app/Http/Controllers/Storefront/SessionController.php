<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/storefront/session — extension gọi để kiểm tra kết nối/xác thực với backend.
 * Mọi dữ liệu lấy từ token đã được verify.storefront kiểm, không đọc tham số nào từ client.
 */
class SessionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'shop' => $request->attributes->get('storefront.shop')->name,
                // Chỉ trả có/không: không cần đưa gid khách ngược về trình duyệt
                'customer_signed_in' => $request->attributes->get('storefront.customer_id') !== null,
            ],
        ]);
    }
}
