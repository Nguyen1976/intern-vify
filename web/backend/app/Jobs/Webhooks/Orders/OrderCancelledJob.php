<?php

namespace App\Jobs\Webhooks\Orders;

/**
 * Webhook orders/cancelled — đơn bị huỷ. Phải ghi là order_cancelled, KHÔNG phải order_updated (TC1).
 * orders/updated cũng bắn kèm, nhưng trạng thái huỷ không nằm trong các trường so sánh (BE-3/BE-6).
 */
class OrderCancelledJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => $this->intOrNull($this->data->id ?? null), 'cancel_reason' => $this->data->cancel_reason ?? null];
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh order_cancelled, delta = −tổng trước khi huỷ';
    }
}
