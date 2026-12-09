<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;

/**
 * Hỏi Shopify: app còn đang được cài trên shop này không? (bằng cách thử token đang lưu)
 *
 * Tách riêng thành service để:
 *  - test thay bằng bản giả (không gọi mạng thật);
 *  - dùng lại ở chỗ khác cần biết "token còn sống không".
 */
class ShopInstallationChecker
{
    /**
     *   200          → true  (token còn dùng được → app đang được cài)
     *   401 / 403    → false (token đã bị thu hồi → app đã bị gỡ)
     *   khác (mạng, 5xx, 429) → ném lỗi: chưa kết luận được, để queue thử lại theo backoff
     */
    public function isInstalled(User $shop): bool
    {
        if ($shop->password === '') {
            return false; // không có token thì chắc chắn không gọi được
        }

        $response = $shop->api()->graph('{ shop { id } }');
        $status = $response['status'] ?? null;

        if ($status === 200) {
            return true;
        }

        if (in_array($status, [401, 403], true)) {
            return false;
        }

        throw new RuntimeException('Không kiểm tra được trạng thái cài app (HTTP '.($status ?? 'n/a').')');
    }
}
