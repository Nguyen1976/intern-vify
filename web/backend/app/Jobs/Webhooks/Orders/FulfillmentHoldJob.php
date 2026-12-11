<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderFetcher;
use App\OrderHistory\OrderRecorder;

/**
 * Lớp cha của 2 webhook giữ / nhả giao hàng (fulfillment_orders/placed_on_hold, hold_released).
 *
 * Payload chỉ có fulfillment_order.id (GID), KHÔNG có id đơn → hỏi GraphQL fulfillmentOrder { order { id } }.
 * Giữ / nhả không đổi tiền → delta = 0 (nếu đã có snapshot). Không bao giờ relabel.
 */
abstract class FulfillmentHoldJob extends OrderWebhookJob
{
    abstract protected function eventType(): OrderEventType;

    protected function signal(): array
    {
        return ['order_id' => null, 'fulfillment_order_id' => $this->data->fulfillment_order->id ?? null];
    }

    protected function process(User $shop): void
    {
        $fulfillmentOrderId = $this->signal()['fulfillment_order_id'];
        if (! is_string($fulfillmentOrderId)) {
            return;
        }

        $this->releaseIfThrottled(function () use ($shop, $fulfillmentOrderId) {
            $orderId = app(OrderFetcher::class)->orderIdForFulfillmentOrder($shop, $fulfillmentOrderId);
            if ($orderId === null) {
                return null; // fulfillment order không còn / không thuộc shop
            }

            return app(OrderRecorder::class)->record(
                $shop, $orderId,
                type: $this->eventType(),
                details: ['fulfillment_order_id' => $fulfillmentOrderId] + $this->extraDetails(),
                headline: $this->eventType()->label(),
            );
        });
    }

    /** @return array<string, mixed> */
    protected function extraDetails(): array
    {
        return [];
    }
}
