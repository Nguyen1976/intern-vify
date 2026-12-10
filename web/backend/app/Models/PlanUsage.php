<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một bộ đếm lượt dùng (shop, hạn mức, kỳ). Đừng đọc/ghi trực tiếp — dùng App\Billing\Entitlements.
 *
 * period_start cố ý KHÔNG cast sang ngày: luôn đọc/ghi dạng chuỗi 'Y-m-d' để câu WHERE khớp
 * giống nhau trên cả Postgres (dev/prod) lẫn SQLite (test).
 *
 * @property string $metric
 * @property string $period_start
 * @property int $used
 */
class PlanUsage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['used' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
