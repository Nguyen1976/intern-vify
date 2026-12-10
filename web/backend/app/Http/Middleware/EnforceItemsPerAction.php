<?php

namespace App\Http\Middleware;

use App\Billing\Entitlements;
use App\Billing\PlanLimit;
use App\Http\Middleware\Concerns\ResolvesCurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `plan.items:{field}` — chặn request gửi quá số items cho phép trong một lần (Free: 10).
 *
 *   Route::post('/orders/bulk-edit', ...)->middleware('plan.items:line_items');
 *   → body {"line_items": [ ...12 phần tử... ]} ở gói Free → 402 plan_limit_exceeded
 *
 * {field} là tên trường mảng trong request (hỗ trợ dấu chấm, vd "order.line_items").
 * Không có trường / không phải mảng → cho qua, để validation của controller báo lỗi đúng nghĩa.
 */
class EnforceItemsPerAction
{
    use ResolvesCurrentShop;

    public function __construct(private readonly Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $field = 'items'): Response
    {
        $items = $request->input($field);

        if (is_array($items)) {
            $this->entitlements->ensureWithin($this->currentShop($request), PlanLimit::MaxItemsPerAction, count($items));
        }

        return $next($request);
    }
}
