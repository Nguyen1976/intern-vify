<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppSubscription extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'capped_amount' => 'decimal:2',
            'shopify_created_at' => 'datetime',
            'shopify_updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
