<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * US5: hồ sơ khách hàng của một shop (BE-5 tạo/cập nhật theo cặp user_id + shopify_customer_id).
 */
class Customer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['shopify_customer_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orderEvents(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }
}
