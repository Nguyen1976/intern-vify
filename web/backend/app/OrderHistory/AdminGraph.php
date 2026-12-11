<?php

namespace App\OrderHistory;

use App\Exceptions\ShopifyThrottledException;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * US5: gọi Admin GraphQL cho các lớp lịch sử đơn — xử lý chung throttle + lỗi, trả về `data`.
 *
 *   THROTTLED          → ShopifyThrottledException (job release đúng số giây)
 *   lỗi HTTP / GraphQL → RuntimeException (job thử lại theo backoff), log message lỗi, KHÔNG log body
 *   userErrors của mutation KHÔNG phải lỗi ở đây: nằm trong `data`, nơi gọi tự quyết định.
 */
class AdminGraph
{
    /** @return array<string, mixed> */
    public function query(User $shop, string $query, array $variables = []): array
    {
        $response = $shop->api()->graph($query, $variables);
        $body = $this->toArray($response['body'] ?? null);

        if ($throttled = ShopifyThrottledException::fromGraphBody($body)) {
            throw $throttled;
        }

        if (! empty($response['errors']) || ! empty($body['errors'])) {
            // Không log body / variables đầy đủ: có thể chứa dữ liệu khách
            Log::error('order_history.graphql_failed', [
                'shop' => $shop->name,
                'status' => $response['status'] ?? null,
                'errors' => array_column($body['errors'] ?? [], 'message'),
            ]);
            throw new RuntimeException('Shopify GraphQL lỗi khi xử lý lịch sử đơn hàng');
        }

        return $body['data'] ?? [];
    }

    /** Body của package có thể là ResponseAccess / mảng / chuỗi JSON → mảng thuần. */
    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }
        $decoded = json_decode(is_string($value) ? $value : (string) json_encode($value), true);

        return is_array($decoded) ? $decoded : [];
    }
}
