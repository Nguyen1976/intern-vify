<?php

namespace App\Billing;

use App\Models\User;

/**
 * "Biên nhận" của một lần trừ lượt thành công — giữ lại để hoàn lượt (refund) đúng chỗ.
 *
 * Ghi nhớ cả KỲ đã trừ: request trừ lượt lúc 23:59:59 ngày 31/12 mà thất bại lúc 00:00:01 ngày 1/1
 * phải hoàn lại vào tháng 12, không phải cộng nhầm cho tháng 1.
 */
final readonly class UsageReservation
{
    public function __construct(
        public User $shop,
        public PlanLimit $limit,
        public int $amount,
        public string $periodStart,
    ) {}
}
