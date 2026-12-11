<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\OrderRecorder;

/**
 * Webhook orders/create — đơn mới.
 * Không sinh sự kiện: chỉ chụp snapshot đầu tiên làm MỐC, để lần sửa sau có cái để so (BE-3).
 */
class OrderCreatedJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => $this->intOrNull($this->data->id ?? null), 'updated_at' => $this->data->updated_at ?? null];
    }

    /** BE-3: đơn mới → OrderRecorder thấy chưa có snapshot → lưu làm mốc, không sinh sự kiện. */
    protected function process(User $shop): void
    {
        $orderId = $this->signal()['order_id'];
        if ($orderId !== null) {
            $this->releaseIfThrottled(fn () => app(OrderRecorder::class)->record($shop, $orderId, $this->data->updated_at ?? null));
        }
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-3: chụp snapshot đầu tiên của đơn';
    }
}
