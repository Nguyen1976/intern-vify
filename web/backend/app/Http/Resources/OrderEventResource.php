<?php

namespace App\Http\Resources;

use App\Models\OrderEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * US5 · BE-7: một ĐỢT sự kiện (sự kiện tổng + children) đúng hợp đồng JSON của diagram/us5/04-dashboard-api.
 *
 * Tiền là CHUỖI decimal (vd "385000.000") + mã tiền tệ: FE định dạng bằng Intl.NumberFormat, không dùng float.
 * order_id trả dạng GID; FE lấy phần số cuối để mở shopify://admin/orders/{id}.
 *
 * @mixin OrderEvent
 */
class OrderEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'batch_id' => $this->batch_id,
            'order_id' => "gid://shopify/Order/{$this->order_id}",
            'order_name' => $this->order_name,
            'type' => $this->type->value,
            'summary' => $this->summary,
            'before' => $this->before,
            'after' => $this->after,
            'order_total' => $this->order_total,
            'delta' => $this->delta,
            'currency' => $this->currency,
            'presentment_total' => $this->presentment_total,
            'presentment_currency' => $this->presentment_currency,
            'actor' => ['type' => $this->actor_type->value, 'id' => $this->actor_id],
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
            ] : null,
            'occurred_at' => $this->occurred_at->utc()->toIso8601String(),
            'children' => $this->children->map(fn (OrderEvent $child) => [
                'id' => $child->id,
                'type' => $child->type->value,
                'summary' => $child->summary,
                'before' => $child->before,
                'after' => $child->after,
            ])->values()->all(),
        ];
    }
}
