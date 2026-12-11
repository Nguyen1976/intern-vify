<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\OrderRecorder;
use stdClass;

/**
 * Webhook orders/updated — đơn đổi bất kỳ thứ gì (địa chỉ, email, ghi chú, và cả khi sửa đơn / huỷ / thanh toán).
 *
 * Chạy TRỄ config('order-history.updated_delay_seconds') giây (mặc định 30): khi sửa đơn, Shopify bắn
 * kèm orders/edited — để orders/edited chạy trước thì đợt sự kiện được ghi là order_edited, có người sửa (BE-4).
 * Payload có updated_at → BE-3 dùng để bỏ qua webhook cũ hơn snapshot (tới sai thứ tự).
 */
class OrderUpdatedJob extends OrderWebhookJob
{
    public function __construct(string $domain, stdClass $data, ?string $webhookId = null)
    {
        parent::__construct($domain, $data, $webhookId);

        // Thuộc tính `delay` của Queueable: dispatch() tự đọc → job nằm trong `jobs` với available_at = now + 30s
        $this->delay(config('order-history.updated_delay_seconds'));
    }

    protected function signal(): array
    {
        return ['order_id' => $this->intOrNull($this->data->id ?? null), 'updated_at' => $this->data->updated_at ?? null];
    }

    /** BE-3: hỏi lại Shopify, so snapshot, ghi đợt order_updated (nếu có thay đổi được theo dõi). */
    protected function process(User $shop): void
    {
        $orderId = $this->signal()['order_id'];
        if ($orderId !== null) {
            $this->releaseIfThrottled(fn () => app(OrderRecorder::class)->record($shop, $orderId, $this->data->updated_at ?? null));
        }
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-3: hỏi lại GraphQL, so snapshot, sinh đợt order_updated';
    }
}
