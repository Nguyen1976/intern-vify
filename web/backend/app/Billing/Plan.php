<?php

namespace App\Billing;

use RuntimeException;

/**
 * Bốn gói cước của app (US2). Enum là "danh tính" của gói (lưu DB bằng ->value),
 * còn tên hiển thị và hạn mức đọc từ config/plans.php — một chỗ duy nhất để sửa.
 *
 *   Plan::default()                                        → Free
 *   $plan->limit(PlanLimit::OrderEditsPerMonth)            → 50 | 250 | 1000 | null (không giới hạn)
 *   $plan->allows(PlanLimit::MaxItemsPerAction, 12)        → false với Free (tối đa 10)
 *
 * Code các US khác KHÔNG nên hỏi trực tiếp "gói của shop là gì" rồi tự so sánh;
 * hãy đi qua lớp Entitlements (BE-3) — lớp đó dùng enum này bên dưới.
 */
enum Plan: string
{
    case Free = 'free';
    case Starter = 'starter';
    case Pro = 'pro';
    case Enterprise = 'enterprise';

    /** Gói mặc định cho shop mới cài / không xác định được gói. */
    public static function default(): self
    {
        return self::from((string) config('plans.default'));
    }

    /** Tên hiển thị, vd "Starter". */
    public function label(): string
    {
        return (string) $this->config()['name'];
    }

    /** Giá USD mỗi kỳ (Billing API); null = gói miễn phí, không tạo charge. */
    public function price(): ?float
    {
        $price = $this->config()['price'] ?? null;

        return $price === null ? null : (float) $price;
    }

    public function isFree(): bool
    {
        return $this->price() === null;
    }

    /** Tên subscription khi tạo charge trên Shopify — phần tử đầu của shopify_plan_names. */
    public function shopifyName(): string
    {
        return (string) ($this->config()['shopify_plan_names'][0] ?? $this->label());
    }

    /** Hạn mức của gói; null = không giới hạn. */
    public function limit(PlanLimit $limit): ?int
    {
        $limits = $this->config()['limits'] ?? [];

        if (! array_key_exists($limit->value, $limits)) {
            // Thiếu khoá trong config là lỗi cấu hình — KHÔNG được ngầm hiểu là "không giới hạn".
            throw new RuntimeException("config/plans.php: gói '{$this->value}' thiếu hạn mức '{$limit->value}'.");
        }

        return $limits[$limit->value] === null ? null : (int) $limits[$limit->value];
    }

    public function isUnlimited(PlanLimit $limit): bool
    {
        return $this->limit($limit) === null;
    }

    /** $amount có nằm trong hạn mức không (vd chọn 12 items với gói Free → false). */
    public function allows(PlanLimit $limit, int $amount): bool
    {
        $max = $this->limit($limit);

        return $max === null || $amount <= $max;
    }

    /**
     * Ánh xạ tên gói Shopify (Managed Pricing) → gói của app; không khớp → null.
     * Chuẩn bị cho US2 (nguồn gói Shopify), so sánh không phân biệt hoa thường.
     */
    public static function fromShopifyPlanName(string $name): ?self
    {
        $needle = mb_strtolower(trim($name));

        foreach (self::cases() as $plan) {
            foreach ($plan->config()['shopify_plan_names'] ?? [] as $candidate) {
                if (mb_strtolower(trim((string) $candidate)) === $needle) {
                    return $plan;
                }
            }
        }

        return null;
    }

    /** Dạng mảng để trả cho API / FE (giữ thứ tự hạn mức theo PlanLimit). */
    public function toArray(): array
    {
        $limits = [];
        foreach (PlanLimit::cases() as $limit) {
            $limits[$limit->value] = $this->limit($limit);
        }

        return ['key' => $this->value, 'name' => $this->label(), 'price' => $this->price(), 'limits' => $limits];
    }

    private function config(): array
    {
        $config = config("plans.plans.{$this->value}");

        if (! is_array($config)) {
            throw new RuntimeException("config/plans.php thiếu gói '{$this->value}'.");
        }

        return $config;
    }
}
