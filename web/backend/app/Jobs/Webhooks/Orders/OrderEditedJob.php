<?php

namespace App\Jobs\Webhooks\Orders;

/**
 * Webhook orders/edited — đơn được sửa qua Order Editing (thêm/bớt sản phẩm, đổi số lượng).
 *
 * Payload nằm trong `order_edit`: có order_id và AI sửa (user_id = nhân viên, app_id = app),
 * nhưng KHÔNG có tổng tiền mới → BE-4 hỏi lại currentTotalPriceSet.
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

    protected function plannedStep(): string
    {
        return 'US5 BE-4: sinh đợt order_edited kèm tổng tiền + chênh lệch + người sửa';
    }
}
