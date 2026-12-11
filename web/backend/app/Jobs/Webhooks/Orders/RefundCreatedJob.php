<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderDiff;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderFetcher;
use App\OrderHistory\OrderRecorder;

/**
 * Webhook refunds/create — có lần hoàn tiền. Payload là Refund (id riêng), đơn nằm ở `order_id`.
 *
 * Số tiền hoàn hỏi lại GraphQL theo tiền của SHOP (payload có giao dịch theo tiền khách trả) → ghi vào `after`.
 * delta theo quy tắc chung = tổng sau − tổng trước: hoàn hàng làm tổng giảm → delta âm;
 * hoàn cho đơn ĐÃ HUỶ → tổng vẫn 0 → delta 0 (đã trừ lúc huỷ, không trừ lần hai).
 */
class RefundCreatedJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        return [
            'order_id' => $this->intOrNull($this->data->order_id ?? null),
            'refund_id' => $this->intOrNull($this->data->id ?? null),
            'staff_id' => $this->intOrNull($this->data->user_id ?? null), // nhân viên bấm hoàn tiền (nếu có)
        ];
    }

    protected function process(User $shop): void
    {
        $signal = $this->signal();
        if ($signal['order_id'] === null) {
            return;
        }

        $this->releaseIfThrottled(function () use ($shop, $signal) {
            $refund = $signal['refund_id'] ? app(OrderFetcher::class)->refund($shop, $signal['refund_id']) : null;

            return app(OrderRecorder::class)->record(
                $shop, $signal['order_id'],
                type: OrderEventType::RefundCreated,
                actorType: $signal['staff_id'] ? ActorType::Staff : ActorType::Unknown,
                actorId: $signal['staff_id'] ? "gid://shopify/StaffMember/{$signal['staff_id']}" : null,
                details: ['refund_id' => $signal['refund_id'], 'amount' => $refund['amount'] ?? null, 'currency' => $refund['currency'] ?? null],
                headline: $refund ? 'Hoàn tiền '.OrderDiff::displayMoney($refund['amount']).' '.$refund['currency'] : 'Hoàn tiền',
            );
        });
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-6: sinh refund_created';
    }
}
