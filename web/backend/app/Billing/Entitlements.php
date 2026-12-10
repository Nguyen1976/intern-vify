<?php

namespace App\Billing;

use App\Models\User;
use InvalidArgumentException;
use LogicException;

/**
 * BẢNG PHÂN QUYỀN GÓI — cửa duy nhất để các US khác hỏi "shop này được làm gì".
 * Dùng chung cho Admin API, Storefront API, job, lệnh artisan... (US2: "một bảng phân quyền duy nhất").
 *
 *   $e = app(Entitlements::class);
 *
 *   // Hạn mức đếm theo kỳ: trừ lượt TRƯỚC khi làm, làm hỏng thì hoàn lại
 *   $receipt = $e->consume($shop, PlanLimit::OrderEditsPerMonth);    // hết lượt → PlanLimitExceeded (402)
 *   try { ...sửa đơn... } catch (\Throwable $x) { $e->refund($receipt); throw $x; }
 *
 *   // Trần của một lần thao tác
 *   $e->ensureWithin($shop, PlanLimit::MaxItemsPerAction, count($items));   // 12 items ở Free → 402
 *
 *   // Trần dùng để lọc dữ liệu (không chặn, chỉ giới hạn)
 *   $max = $e->limit($shop, PlanLimit::MaxVisibleOrders);   // 50 | null → ->limit($max) khi query đơn
 *
 * Với route HTTP, thường không cần gọi tay: dùng middleware `plan.quota:...` và `plan.items:...`.
 */
class Entitlements
{
    public function __construct(
        private readonly ShopPlans $plans,
        private readonly UsageMeter $meter,
    ) {}

    public function plan(User $shop): Plan
    {
        return $this->plans->current($shop);
    }

    /** Trần của hạn mức theo gói hiện tại; null = không giới hạn. */
    public function limit(User $shop, PlanLimit $limit): ?int
    {
        return $this->plan($shop)->limit($limit);
    }

    /** Kiểm tra trần của MỘT lần thao tác; vượt → PlanLimitExceeded. */
    public function ensureWithin(User $shop, PlanLimit $limit, int $amount): void
    {
        if ($limit->isMetered()) {
            throw new LogicException("{$limit->value} là hạn mức đếm theo kỳ — dùng consume().");
        }

        $plan = $this->plan($shop);
        if (! $plan->allows($limit, $amount)) {
            throw PlanLimitExceeded::perAction($plan, $limit, $amount);
        }
    }

    /** Trừ $amount lượt của hạn mức đếm theo kỳ; không đủ lượt → PlanLimitExceeded, không trừ gì. */
    public function consume(User $shop, PlanLimit $limit, int $amount = 1): UsageReservation
    {
        $this->assertMetered($limit, $amount);

        $plan = $this->plan($shop);
        $reservation = $this->meter->tryConsume($shop, $limit, $amount, $plan->limit($limit));

        if ($reservation === null) {
            throw PlanLimitExceeded::quota(
                $plan, $limit, $amount, $this->meter->used($shop, $limit), $this->meter->period($shop)['end'],
            );
        }

        return $reservation;
    }

    /** Hoàn lượt đã trừ bằng consume() (thao tác thất bại). */
    public function refund(UsageReservation $reservation): void
    {
        $this->meter->release($reservation);
    }

    /** Còn đủ $amount lượt không — CHỈ để hiển thị (vd làm mờ nút). Chặn thật phải dùng consume(). */
    public function canConsume(User $shop, PlanLimit $limit, int $amount = 1): bool
    {
        $this->assertMetered($limit, $amount);
        $max = $this->limit($shop, $limit);

        return $max === null || $this->meter->used($shop, $limit) + $amount <= $max;
    }

    /**
     * Tình hình dùng một hạn mức đếm theo kỳ trong kỳ hiện tại (cho /api/billing — BE-4).
     *
     * @return array{used: int, limit: ?int, remaining: ?int, percent: ?int, warning: bool, exceeded: bool, period_start: string, period_end: string}
     */
    public function usage(User $shop, PlanLimit $limit): array
    {
        $this->assertMetered($limit, 1);

        $max = $this->limit($shop, $limit);
        $used = $this->meter->used($shop, $limit);
        $period = $this->meter->period($shop);
        $percent = $max === null ? null : ($max === 0 ? 100 : (int) floor($used * 100 / $max));

        return [
            'used' => $used,
            'limit' => $max,
            'remaining' => $max === null ? null : max(0, $max - $used),
            'percent' => $percent,
            'warning' => $percent !== null && $percent >= (int) config('plans.warn_at_percent', 80),
            'exceeded' => $max !== null && $used >= $max,
            'period_start' => $period['start']->toIso8601String(),
            'period_end' => $period['end']->toIso8601String(),
        ];
    }

    private function assertMetered(PlanLimit $limit, int $amount): void
    {
        if (! $limit->isMetered()) {
            throw new LogicException("{$limit->value} không phải hạn mức đếm theo kỳ — dùng ensureWithin()/limit().");
        }
        if ($amount < 1) {
            throw new InvalidArgumentException('Số lượt phải >= 1.');
        }
    }
}
