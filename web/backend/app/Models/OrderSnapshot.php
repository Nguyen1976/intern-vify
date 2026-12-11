<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * US5: trạng thái gần nhất của một đơn mà app đã thấy — mốc để so ra sự kiện (BE-3).
 *
 * @property array<string, mixed> $state
 * @property string|null $order_total
 */
class OrderSnapshot extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'state' => 'array',
            'order_total' => 'decimal:3',
            'order_id' => 'integer',
            'source_updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
