<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * US5 · BE-8: cài đặt lịch sử đơn của một shop. Đọc/ghi qua App\OrderHistory\OrderHistorySettings.
 *
 * @property bool $sync_to_shopify
 */
class OrderHistorySetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sync_to_shopify' => 'boolean', 'metafield_definition_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
