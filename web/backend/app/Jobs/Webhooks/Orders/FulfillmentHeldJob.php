<?php

namespace App\Jobs\Webhooks\Orders;

use App\OrderHistory\OrderEventType;

/**
 * Webhook fulfillment_orders/placed_on_hold — tạm giữ giao hàng → fulfillment_held.
 * Payload có `created_fulfillment_hold.reason` (vd awaiting_payment, incorrect_address, other) → ghi vào `after`.
 */
class FulfillmentHeldJob extends FulfillmentHoldJob
{
    protected function eventType(): OrderEventType
    {
        return OrderEventType::FulfillmentHeld;
    }

    protected function extraDetails(): array
    {
        return ['reason' => $this->data->created_fulfillment_hold->reason ?? null];
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh fulfillment_held';
    }
}
