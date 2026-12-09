<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook customers/redact
 *
 * GDPR: xoá dữ liệu của một khách (payload: customer{id,email,phone}, orders_to_redact[]). Hạn 30 ngày.
 *
 * TODO(bước 11): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class CustomersRedactJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 11');
    }
}
