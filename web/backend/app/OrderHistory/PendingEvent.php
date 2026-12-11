<?php

namespace App\OrderHistory;

/**
 * US5: thông tin của sự kiện TỔNG sắp ghi, gom lại để OrderRecorder truyền qua các bước (ghi mới / relabel).
 */
final class PendingEvent
{
    /**
     * @param  array<string, mixed>|null  $details  ghi vào `after` của sự kiện tổng
     */
    public function __construct(
        public readonly OrderEventType $type,
        public readonly ActorType $actorType = ActorType::Unknown,
        public readonly ?string $actorId = null,
        public readonly ?array $details = null,
        public readonly ?string $headline = null,
    ) {}
}
