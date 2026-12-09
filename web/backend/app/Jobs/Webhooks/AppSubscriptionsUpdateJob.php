<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook app_subscriptions/update
 *
 * Gói đăng ký của app đổi trạng thái (payload: app_subscription{status, name, ...}) → lưu lại.
 *
 * TODO(bước 8): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class AppSubscriptionsUpdateJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 8');
    }
}
