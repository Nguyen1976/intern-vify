<?php

namespace App\Models;

use App\Billing\Plan;
use App\Billing\PlanSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gói hiện tại của một shop. Đừng đọc/ghi trực tiếp ở code nghiệp vụ — dùng App\Billing\ShopPlans.
 *
 * @property Plan $plan
 * @property PlanSource $source
 */
class ShopPlan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'source' => PlanSource::class,
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
