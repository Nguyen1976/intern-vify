<?php

namespace App\Models;

use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * US5: một sự kiện lịch sử đơn hàng (tổng hoặc chi tiết — xem migration create_order_events_table).
 *
 * Tiền cast 'decimal:3' → đọc ra là CHUỖI (vd "40.000"), không phải float: cộng trừ tiền phải
 * dùng bcmath/chuỗi, tránh 0.1 + 0.2 ≠ 0.3.
 *
 * @property OrderEventType $type
 * @property ActorType $actor_type
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $order_total
 * @property string|null $delta
 */
class OrderEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => OrderEventType::class,
            'actor_type' => ActorType::class,
            'before' => 'array',
            'after' => 'array',
            'order_total' => 'decimal:3',
            'delta' => 'decimal:3',
            'presentment_total' => 'decimal:3',
            'order_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Sự kiện tổng của đợt (null nếu chính nó là sự kiện tổng). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Các sự kiện chi tiết của đợt. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
