<?php

namespace App\Jobs\Webhooks\Orders;

/**
 * Webhook fulfillment_orders/hold_released — nhả giao hàng. Giống FulfillmentHeldJob: payload chỉ có fulfillment order.
 */
class FulfillmentReleasedJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => null, 'fulfillment_order_id' => $this->data->fulfillment_order->id ?? null];
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: tra đơn từ fulfillment order, sinh fulfillment_released';
    }
}
