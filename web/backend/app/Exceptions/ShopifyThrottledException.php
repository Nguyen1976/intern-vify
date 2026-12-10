<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Shopify GraphQL từ chối vì hết "điểm" rate limit (lỗi THROTTLED, HTTP vẫn là 200).
 *
 * GraphQL Admin API dùng leaky bucket theo điểm chi phí: mỗi query tốn N điểm,
 * bucket hồi `restoreRate` điểm/giây. Response cho biết sẵn:
 *   extensions.cost.requestedQueryCost             — query này cần bao nhiêu điểm
 *   extensions.cost.throttleStatus.currentlyAvailable — bucket đang còn bao nhiêu
 *   extensions.cost.throttleStatus.restoreRate     — hồi bao nhiêu điểm mỗi giây
 * → số giây phải chờ = ceil((cần - còn) / tốc độ hồi). Chính xác hơn mọi bảng backoff cố định.
 */
class ShopifyThrottledException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct("Shopify GraphQL throttled, retry after {$retryAfter}s");
    }

    /** Đọc body GraphQL; trả về exception nếu là lỗi THROTTLED, ngược lại null. */
    public static function fromGraphBody(array $body): ?self
    {
        $throttled = collect($body['errors'] ?? [])
            ->contains(fn ($e) => ($e['extensions']['code'] ?? null) === 'THROTTLED');

        if (! $throttled) {
            return null;
        }

        $cost = $body['extensions']['cost'] ?? [];
        $needed = (float) ($cost['requestedQueryCost'] ?? 0);
        $available = (float) ($cost['throttleStatus']['currentlyAvailable'] ?? 0);
        $restoreRate = (float) ($cost['throttleStatus']['restoreRate'] ?? 0);

        $wait = $restoreRate > 0 ? (int) ceil(($needed - $available) / $restoreRate) : 10;

        return new self(max(1, $wait));
    }
}
