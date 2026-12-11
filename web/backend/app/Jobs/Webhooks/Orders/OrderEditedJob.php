<?php

namespace App\Jobs\Webhooks\Orders;

use App\Models\User;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderRecorder;

/**
 * Webhook orders/edited — đơn được sửa qua Order Editing (thêm/bớt sản phẩm, đổi số lượng).
 *
 * Payload nằm trong `order_edit`: có order_id và AI sửa (user_id = nhân viên, app_id = app),
 * nhưng KHÔNG có tổng tiền mới → OrderRecorder hỏi lại currentTotalPriceSet (BE-3).
 *
 * Chạy NGAY (không trễ như orders/updated) → thường là job ghi đợt của lần sửa, với loại order_edited.
 * Nếu orders/updated lỡ ghi trước thì OrderRecorder đổi đợt đó thành order_edited (BE-4).
 */
class OrderEditedJob extends OrderWebhookJob
{
    protected function signal(): array
    {
        $edit = $this->data->order_edit ?? null;

        return [
            'order_id' => $this->intOrNull($edit->order_id ?? null),
            'order_edit_id' => $this->intOrNull($edit->id ?? null),
            'staff_id' => $this->intOrNull($edit->user_id ?? null),
            'app_id' => $this->intOrNull($edit->app_id ?? null),
        ];
    }

    protected function process(User $shop): void
    {
        $signal = $this->signal();
        if ($signal['order_id'] === null) {
            return;
        }

        [$actorType, $actorId] = $this->actor($signal['staff_id'], $signal['app_id']);

        // Không truyền updated_at: payload orders/edited không có → luôn hỏi lại Shopify
        $this->releaseIfThrottled(fn () => app(OrderRecorder::class)->record(
            $shop, $signal['order_id'], null, OrderEventType::OrderEdited, $actorType, $actorId,
        ));
    }

    /**
     * Nhân viên sửa trong Admin → user_id; app sửa qua API → app_id. Có user_id thì ưu tiên nhân viên.
     * Lưu dạng GID để FE/khác hệ thống tra được; không lấy tên (cần read_users, chỉ có trên Plus).
     *
     * @return array{0: ActorType, 1: string|null}
     */
    private function actor(?int $staffId, ?int $appId): array
    {
        return match (true) {
            $staffId !== null => [ActorType::Staff, "gid://shopify/StaffMember/{$staffId}"],
            $appId !== null => [ActorType::App, "gid://shopify/App/{$appId}"],
            default => [ActorType::Unknown, null],
        };
    }

    protected function plannedStep(): string
    {
        return 'US5 BE-4: sinh đợt order_edited kèm tổng tiền + chênh lệch + người sửa';
    }
}
