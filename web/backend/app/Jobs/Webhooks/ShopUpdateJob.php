<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook shop/update
 *
 * Thông tin shop thay đổi (tên, email, tiền tệ, múi giờ...) → đồng bộ lại hồ sơ shop bằng GraphQL.
 *
 * TODO(bước 7): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class ShopUpdateJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 7');
    }
}
