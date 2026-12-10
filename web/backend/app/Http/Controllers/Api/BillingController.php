<?php

namespace App\Http\Controllers\Api;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\ShopifyBilling;
use App\Billing\ShopifyPlanSync;
use App\Billing\ShopPlans;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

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
    public function show(Request $request, ShopPlans $plans, Entitlements $entitlements, ShopifyPlanSync $planSync): JsonResponse
    {
        $shop = $request->user();

        // Chủ shop mở trang billing → đồng bộ gói nếu lần trước đã cũ (plans.sync_max_age), phòng webhook bị lỡ.
        // ?refresh=1: vừa duyệt charge xong quay về app → hỏi Shopify ngay, không chờ hết max age.
        // Shopify lỗi/THROTTLED thì vẫn trả gói đang lưu: trang billing không được chết vì Shopify chậm.
        try {
            $request->boolean('refresh') ? $planSync->sync($shop) : $planSync->syncIfStale($shop);
        } catch (Throwable $e) {
            Log::warning('billing.sync_on_open_failed', ['shop' => $shop->name, 'error' => $e->getMessage()]);
        }

        $record = $plans->record($shop);

        // Chỉ các hạn mức đếm theo kỳ mới có "đã dùng"; trần theo lần thao tác đã nằm trong plan.limits.
        $usage = [];
        foreach (PlanLimit::cases() as $limit) {
            if ($limit->isMetered()) {
                $usage[$limit->value] = $entitlements->usage($shop, $limit);
            }
        }

        return response()->json(['data' => [
            'plan' => $record->plan->toArray() + [
                'source' => $record->source->value,
                'synced_at' => $record->synced_at?->toIso8601String(),
            ],
            'usage' => $usage,
            'warn_at_percent' => (int) config('plans.warn_at_percent'),
            'upgrade_url' => config('plans.upgrade_url'),
            'plans' => array_map(
                fn (Plan $plan) => $plan->toArray() + ['current' => $plan === $record->plan],
                Plan::cases(),
            ),
        ]]);
    }

    /**
     * POST /api/billing/subscribe {"plan": "starter"} — chủ shop chọn gói.
     *
     *   gói trả phí → 200 {"data": {"confirmation_url": "..."}}: FE mở URL đó ở cửa sổ CHA (target _top)
     *                 để chủ shop duyệt; duyệt xong Shopify đưa về app → FE gọi GET /api/billing?refresh=1.
     *   gói Free    → huỷ gói trả phí, 200 {"data": {"plan": "free"}}
     *   đang ở đúng gói đó → 422 already_on_plan · Shopify lỗi → 502 shopify_billing_failed
     */
    public function subscribe(Request $request, ShopPlans $plans, ShopifyBilling $billing): JsonResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'string', Rule::enum(Plan::class)],
        ]);

        $shop = $request->user();
        $plan = Plan::from($validated['plan']);

        if ($plans->current($shop) === $plan) {
            return response()->json([
                'message' => "Cửa hàng đang ở gói {$plan->label()}.",
                'code' => 'already_on_plan',
            ], 422);
        }

        try {
            if ($plan->isFree()) {
                $billing->cancel($shop);

                return response()->json(['data' => ['plan' => $plans->current($shop)->value]]);
            }

            return response()->json(['data' => [
                'confirmation_url' => $billing->subscribe($shop, $plan)['confirmation_url'],
            ]]);
        } catch (Throwable $e) {
            Log::error('billing.subscribe_failed', ['shop' => $shop->name, 'plan' => $plan->value, 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Không đổi được gói lúc này, vui lòng thử lại.',
                'code' => 'shopify_billing_failed',
            ], 502);
        }
    }
}
