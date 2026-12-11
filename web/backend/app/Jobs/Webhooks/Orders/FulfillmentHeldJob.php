<?php

namespace App\Jobs\Webhooks\Orders;

/**
 * Webhook fulfillment_orders/placed_on_hold — tạm giữ giao hàng.
 *
 * Payload chỉ có fulfillment_order.id (dạng GID), KHÔNG có id đơn → BE-6 hỏi GraphQL
 * fulfillmentOrder { order { id } } để biết thuộc đơn nào. Vì vậy order_id ở đây là null.
 */
class FulfillmentHeldJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => null, 'fulfillment_order_id' => $this->data->fulfillment_order->id ?? null];
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: tra đơn từ fulfillment order, sinh fulfillment_held';
    }
}
