<?php

namespace App\Webhooks;

use App\Jobs\AppUninstalledJob;
use App\Jobs\Webhooks\AppScopesUpdateJob;
use App\Jobs\Webhooks\AppSubscriptionsUpdateJob;
use App\Jobs\Webhooks\CustomersDataRequestJob;
use App\Jobs\Webhooks\CustomersRedactJob;
use App\Jobs\Webhooks\Orders\FulfillmentHeldJob;
use App\Jobs\Webhooks\Orders\FulfillmentReleasedJob;
use App\Jobs\Webhooks\Orders\OrderCancelledJob;
use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderEditedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Jobs\Webhooks\Orders\RefundCreatedJob;
use App\Jobs\Webhooks\ShopRedactJob;
use App\Jobs\Webhooks\ShopUpdateJob;

/**
 * Danh sách webhook topic mà app CHẤP NHẬN (allowlist) và job xử lý tương ứng.
 *
 * Đây là nơi DUY NHẤT quyết định topic nào được xử lý:
 *  - Topic không có trong MAP  -> controller từ chối (404), không bao giờ chạy code nào.
 *  - Ngược với package cũ (dựng tên class từ URL: /webhook/abc -> AbcJob), ở đây URL
 *    không thể khiến app chạy một class tuỳ ý.
 *
 * Khoá dùng ĐÚNG tên topic Shopify gửi trong header X-Shopify-Topic (có dấu "/"),
 * nên kiểm tra "topic trên URL có khớp header không" chỉ là một phép so sánh ===.
 *
 * Thêm topic mới: thêm 1 dòng vào MAP + khai báo topic trong shopify.app*.toml.
 */
final class WebhookTopics
{
    /** @var array<string, class-string> topic => job xử lý */
    public const MAP = [
        // Vòng đời app / shop
        'app/uninstalled' => AppUninstalledJob::class,
        'app/scopes_update' => AppScopesUpdateJob::class,
        'shop/update' => ShopUpdateJob::class,
        'app_subscriptions/update' => AppSubscriptionsUpdateJob::class,

        // US5 lịch sử đơn hàng — webhook là tín hiệu, job hỏi lại GraphQL (orders/updated chạy trễ 30s)
        'orders/create' => OrderCreatedJob::class,
        'orders/updated' => OrderUpdatedJob::class,
        'orders/edited' => OrderEditedJob::class,
        'orders/cancelled' => OrderCancelledJob::class,
        'refunds/create' => RefundCreatedJob::class,
        'fulfillment_orders/placed_on_hold' => FulfillmentHeldJob::class,
        'fulfillment_orders/hold_released' => FulfillmentReleasedJob::class,

        // GDPR (compliance_topics trong toml) — bắt buộc để lên App Store
        'customers/data_request' => CustomersDataRequestJob::class,
        'customers/redact' => CustomersRedactJob::class,
        'shop/redact' => ShopRedactJob::class,
    ];

    /** Job xử lý topic, hoặc null nếu app không nhận topic này. */
    public static function jobFor(string $topic): ?string
    {
        return self::MAP[$topic] ?? null;
    }
}
