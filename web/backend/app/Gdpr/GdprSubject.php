<?php

namespace App\Gdpr;

/**
 * "Đối tượng" của một yêu cầu GDPR: shop nào, và (nếu có) khách hàng nào của shop đó.
 * Dựng từ payload webhook (đã HMAC xác thực + đối chiếu shop ở cổng).
 */
final class GdprSubject
{
    /**
     * @param  string  $shopDomain  vd "abc.myshopify.com"
     * @param  int|null  $shopUserId  id bản ghi shop trong bảng users (null nếu app không còn bản ghi)
     * @param  string|null  $customerId  id khách trên Shopify (null với shop/redact)
     * @param  list<string>  $orderIds  đơn hàng liên quan (orders_requested / orders_to_redact)
     */
    public function __construct(
        public readonly string $shopDomain,
        public readonly ?int $shopUserId = null,
        public readonly ?string $customerId = null,
        public readonly ?string $customerEmail = null,
        public readonly ?string $customerPhone = null,
        public readonly array $orderIds = [],
    ) {}
}
