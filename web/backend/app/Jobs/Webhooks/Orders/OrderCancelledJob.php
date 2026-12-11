<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderRecorder;

/**
 * Webhook orders/cancelled — đơn bị huỷ. Phải ghi là order_cancelled, KHÔNG phải order_updated (TC1).
 *
 * delta = −(tổng trước khi huỷ): OrderRecorder tính đơn đã huỷ có tổng 0.
 * orders/updated cũng bắn kèm (trễ 30s) → thấy snapshot đã mới → bỏ qua. Nếu nó lỡ chạy trước thì
 * đợt "tổng về 0" của nó được đổi thành order_cancelled (relabel).
 */
class OrderCancelledJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return ['order_id' => $this->intOrNull($this->data->id ?? null), 'cancel_reason' => $this->data->cancel_reason ?? null];
    }

    protected function process(User $shop): void
    {
        $signal = $this->signal();
        if ($signal['order_id'] === null) {
            return;
        }

        $reason = $signal['cancel_reason']; // customer | fraud | inventory | declined | staff | other
        $this->releaseIfThrottled(fn () => app(OrderRecorder::class)->record(
            $shop, $signal['order_id'],
            type: OrderEventType::OrderCancelled,
            details: ['reason' => $reason],
            headline: $reason ? "Huỷ đơn (lý do: {$reason})" : 'Huỷ đơn',
        ));
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh order_cancelled';
    }
}
