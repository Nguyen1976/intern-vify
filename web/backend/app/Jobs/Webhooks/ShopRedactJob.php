<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook shop/redact
 *
 * GDPR: 48h sau khi shop gỡ app → xoá toàn bộ dữ liệu của shop (xoá ngay + job dự phòng 30 ngày).
 *
 * TODO(bước 12): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class ShopRedactJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 12');
    }
}
