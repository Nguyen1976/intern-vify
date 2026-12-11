<?php

namespace App\Jobs\Webhooks\Orders;

use App\OrderHistory\OrderEventType;

/**
 * Webhook fulfillment_orders/hold_released — nhả giao hàng → fulfillment_released.
 */
class FulfillmentReleasedJob extends FulfillmentHoldJob
{
    protected function eventType(): OrderEventType
    {
        return OrderEventType::FulfillmentReleased;
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh fulfillment_released';
    }
}
