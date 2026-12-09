<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook customers/data_request
 *
 * GDPR: khách yêu cầu xem dữ liệu → xuất JSON dữ liệu của khách, gửi email cho chủ shop. Hạn 30 ngày.
 *
 * TODO(bước 10): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class CustomersDataRequestJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 10');
    }
}
