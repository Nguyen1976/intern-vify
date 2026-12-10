<?php

namespace App\Http\Controllers\Api;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\ShopPlans;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/billing — gói hiện tại + lượt đã dùng của shop, cho trang quản trị (US2):
 * thanh theo dõi "đã dùng / hạn mức", cảnh báo khi gần ngưỡng, thẻ nâng cấp.
 *
 * Chỉ ĐỌC, không trừ lượt. Mọi con số lấy qua Entitlements / Plan (cùng nguồn với chỗ chặn thao tác),
 * nên số FE hiển thị luôn khớp với số mà middleware dùng để chặn.
 *
 *   {
 *     "data": {
 *       "plan":   {"key": "free", "name": "Free", "source": "default", "limits": {...}},
 *       "usage":  {"order_edits_per_month": {"used": 12, "limit": 50, "remaining": 38, "percent": 24,
 *                                            "warning": false, "exceeded": false,
 *                                            "period_start": "...", "period_end": "..."}},
 *       "warn_at_percent": 80,
 *       "upgrade_url": null,
 *       "plans":  [{"key": "free", ..., "current": true}, {"key": "starter", ..., "current": false}, ...]
 *     }
 *   }
 */
class BillingController extends Controller
{
    public function show(Request $request, ShopPlans $plans, Entitlements $entitlements): JsonResponse
    {
        $shop = $request->user();
        $record = $plans->record($shop);

        // Chỉ các hạn mức đếm theo kỳ mới có "đã dùng"; trần theo lần thao tác đã nằm trong plan.limits.
        $usage = [];
        foreach (PlanLimit::cases() as $limit) {
            if ($limit->isMetered()) {
                $usage[$limit->value] = $entitlements->usage($shop, $limit);
            }
        }

        return response()->json(['data' => [
            'plan' => $record->plan->toArray() + ['source' => $record->source->value],
            'usage' => $usage,
            'warn_at_percent' => (int) config('plans.warn_at_percent'),
            'upgrade_url' => config('plans.upgrade_url'),
            'plans' => array_map(
                fn (Plan $plan) => $plan->toArray() + ['current' => $plan === $record->plan],
                Plan::cases(),
            ),
        ]]);
    }
}
