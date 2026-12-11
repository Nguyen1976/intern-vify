<?php

namespace App\Jobs\Webhooks\Orders;

/**
 * Webhook refunds/create — có lần hoàn tiền. Payload là Refund (id riêng), đơn nằm ở `order_id`.
 */
class RefundCreatedJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => $this->intOrNull($this->data->order_id ?? null), 'refund_id' => $this->intOrNull($this->data->id ?? null)];
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh refund_created, delta = −số tiền hoàn';
    }
}
