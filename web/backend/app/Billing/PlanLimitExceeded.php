<?php

namespace App\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lỗi THỐNG NHẤT khi một thao tác vượt hạn mức gói — dùng chung cho Admin API và Storefront API.
 *
 * Ném ở bất kỳ đâu (controller, service, middleware), Laravel tự gọi render() và trả:
 *   HTTP 402 Payment Required
 *   {
 *     "message": "Gói Free chỉ cho phép tối đa 50 lượt chỉnh sửa đơn hàng mỗi tháng. ...",
 *     "code": "plan_limit_exceeded",
 *     "limit": "order_edits_per_month",
 *     "plan": {"key": "free", "name": "Free"},
 *     "max": 50, "requested": 1,
 *     "used": 50, "resets_at": "<ISO-8601 đầu kỳ sau>",   ← chỉ có với hạn mức đếm theo kỳ
 *     "upgrade_url": null                                     ← US2 điền link trang chọn gói Shopify
 *   }
 * FE chỉ cần nhìn `code` để hiện thẻ nâng cấp, không phải đoán từ câu chữ.
 *
 * 402 thay vì 403: 403 trong app này nghĩa là "không có quyền", còn 402 nói rõ "cần nâng gói";
 * và khác 401 nên App Bridge không hiểu nhầm là phải lấy lại session token.
 */
class PlanLimitExceeded extends RuntimeException
{
    private function __construct(
        public readonly Plan $plan,
        public readonly PlanLimit $limit,
        public readonly int $requested,
        public readonly ?int $used = null,
        public readonly ?CarbonImmutable $resetsAt = null,
    ) {
        parent::__construct($this->buildMessage());
    }

    /** Hết lượt của hạn mức đếm theo kỳ (vd đã dùng 50/50 lượt sửa đơn tháng này). */
    public static function quota(Plan $plan, PlanLimit $limit, int $requested, int $used, CarbonImmutable $resetsAt): self
    {
        return new self($plan, $limit, $requested, $used, $resetsAt);
    }

    /** Vượt trần của MỘT lần thao tác (vd chọn 12 items với gói Free tối đa 10). */
    public static function perAction(Plan $plan, PlanLimit $limit, int $requested): self
    {
        return new self($plan, $limit, $requested);
    }

    public function max(): ?int
    {
        return $this->plan->limit($this->limit);
    }

    public function render(): JsonResponse
    {
        Log::info('billing.limit_exceeded', [
            'plan' => $this->plan->value,
            'limit' => $this->limit->value,
            'requested' => $this->requested,
            'used' => $this->used,
        ]);

        $body = [
            'message' => $this->getMessage(),
            'code' => 'plan_limit_exceeded',
            'limit' => $this->limit->value,
            'plan' => ['key' => $this->plan->value, 'name' => $this->plan->label()],
            'max' => $this->max(),
            'requested' => $this->requested,
        ];

        if ($this->used !== null) {
            $body['used'] = $this->used;
            $body['resets_at'] = $this->resetsAt?->toIso8601String();
        }

        $body['upgrade_url'] = config('plans.upgrade_url');

        return response()->json($body, Response::HTTP_PAYMENT_REQUIRED);
    }

    private function buildMessage(): string
    {
        $base = "Gói {$this->plan->label()} chỉ cho phép tối đa {$this->max()} {$this->limit->label()}";

        return $this->used !== null
            ? "{$base}. Bạn đã dùng {$this->used}/{$this->max()}. Nâng cấp gói để tiếp tục hoặc chờ sang kỳ mới."
            : "{$base}, bạn đang yêu cầu {$this->requested}. Hãy giảm số lượng hoặc nâng cấp gói.";
    }
}
