<?php

namespace App\Http\Middleware;

use App\Billing\Entitlements;
use App\Billing\PlanLimit;
use App\Http\Middleware\Concerns\ResolvesCurrentShop;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * `plan.quota:order_edits_per_month` — mỗi request thành công tiêu 1 lượt của hạn mức đếm theo kỳ.
 *
 *   Route::post('/orders/{id}/edit', ...)->middleware('plan.quota:order_edits_per_month');
 *
 * Trình tự: trừ lượt TRƯỚC (hết lượt → 402, controller không chạy) → chạy controller →
 * nếu controller lỗi (exception hoặc HTTP >= 400) thì HOÀN lượt. Chủ shop chỉ mất lượt khi sửa đơn thành công.
 * Trừ trước rồi hoàn (thay vì làm xong rồi mới trừ) để 2 request song song không cùng lọt qua lượt cuối.
 */
class EnforcePlanQuota
{
    use ResolvesCurrentShop;

    public function __construct(private readonly Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $limit): Response
    {
        $planLimit = PlanLimit::tryFrom($limit)
            ?? throw new LogicException("plan.quota: hạn mức không tồn tại '{$limit}'.");

        $reservation = $this->entitlements->consume($this->currentShop($request), $planLimit);

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->entitlements->refund($reservation);
            throw $e;
        }

        // Laravel chuyển exception của controller thành response lỗi trước khi về tới đây → kiểm cả status.
        if ($response->getStatusCode() >= 400) {
            $this->entitlements->refund($reservation);
        }

        return $response;
    }
}
