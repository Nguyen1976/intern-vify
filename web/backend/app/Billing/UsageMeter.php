<?php

namespace App\Billing;

use App\Models\PlanUsage;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Bộ đếm lượt dùng theo kỳ (bảng plan_usages). Tầng thấp — code nghiệp vụ dùng Entitlements.
 *
 * Điểm mấu chốt là tryConsume(): kiểm tra hạn mức VÀ cộng lượt trong CÙNG một câu UPDATE
 *   UPDATE plan_usages SET used = used + :n WHERE id = :id AND used <= :max - :n
 * Database tự khoá dòng khi UPDATE, nên 2 request đến cùng lúc khi chỉ còn 1 lượt thì chỉ 1 request
 * cập nhật được (affected = 1), request kia nhận affected = 0 → bị chặn. Không bao giờ vượt hạn mức.
 * (Cách "SELECT used rồi if (used < max) UPDATE" thì cả 2 cùng đọc thấy còn lượt → vượt hạn mức.)
 */
class UsageMeter
{
    /**
     * Kỳ chứa thời điểm $at: tháng dương lịch theo UTC, [start, end).
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function period(?CarbonImmutable $at = null): array
    {
        $start = ($at ?? CarbonImmutable::now())->utc()->startOfMonth();

        return ['start' => $start, 'end' => $start->addMonth()];
    }

    /** Số lượt đã dùng trong kỳ hiện tại (chưa có dòng nào → 0). */
    public function used(User $shop, PlanLimit $metric): int
    {
        return (int) $this->query($shop, $metric, $this->periodKey())->value('used');
    }

    /**
     * Trừ $amount lượt nếu còn đủ hạn mức ($max = null: không giới hạn, chỉ đếm).
     * Thành công → biên nhận để hoàn lượt nếu cần; hết lượt → null.
     */
    public function tryConsume(User $shop, PlanLimit $metric, int $amount, ?int $max): ?UsageReservation
    {
        if ($max !== null && $amount > $max) {
            return null;
        }

        $periodKey = $this->periodKey();

        // Bảo đảm có dòng của kỳ này (an toàn khi 2 request cùng tạo dòng đầu tiên — xem ShopPlans::record()).
        $row = PlanUsage::createOrFirst(
            ['user_id' => $shop->id, 'metric' => $metric->value, 'period_start' => $periodKey],
            ['used' => 0],
        );

        $update = PlanUsage::whereKey($row->getKey());
        if ($max !== null) {
            $update->where('used', '<=', $max - $amount);
        }

        if ($update->increment('used', $amount) !== 1) {
            return null; // không còn đủ lượt (hoặc request khác vừa lấy mất lượt cuối)
        }

        return new UsageReservation($shop, $metric, $amount, $periodKey);
    }

    /** Hoàn lượt đã trừ (thao tác thất bại sau khi đã trừ). Không bao giờ làm bộ đếm âm. */
    public function release(UsageReservation $reservation): void
    {
        $this->query($reservation->shop, $reservation->limit, $reservation->periodStart)
            ->where('used', '>=', $reservation->amount)
            ->decrement('used', $reservation->amount);
    }

    private function periodKey(): string
    {
        return $this->period()['start']->toDateString();
    }

    private function query(User $shop, PlanLimit $metric, string $periodKey)
    {
        return PlanUsage::query()
            ->where('user_id', $shop->id)
            ->where('metric', $metric->value)
            ->where('period_start', $periodKey);
    }
}
