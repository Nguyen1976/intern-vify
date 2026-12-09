<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GdprRequest extends Model
{
    public const DEADLINE_DAYS = 30;

    public const STATUS_RECEIVED = 'received';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'result' => 'array',
        ];
    }

    /** Yêu cầu chưa xong mà đã quá hạn 30 ngày — phải có người xử lý ngay. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_COMPLETED)->where('due_at', '<', now());
    }

    public function markProcessing(): void
    {
        $this->update(['status' => self::STATUS_PROCESSING, 'error' => null]);
    }

    public function markCompleted(array $result): void
    {
        $this->update(['status' => self::STATUS_COMPLETED, 'completed_at' => now(), 'result' => $result, 'error' => null]);
    }

    public function markFailed(string $error): void
    {
        $this->update(['status' => self::STATUS_FAILED, 'error' => $error]);
    }
}
