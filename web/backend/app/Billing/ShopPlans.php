<?php

namespace App\Billing;

use App\Models\ShopPlan;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Đọc / đặt gói hiện tại của shop — chỗ DUY NHẤT chạm vào bảng shop_plans.
 *
 * Hai nguồn gói ghi vào đây: đặt tay bằng plan:set (chỉ local) và đồng bộ từ Shopify
 * (ShopifyPlanSync → set(..., PlanSource::Shopify)). Code nơi khác chỉ đọc qua Entitlements.
 */
class ShopPlans
{
    /**
     * Gói hiện tại; shop chưa có dòng nào → tạo dòng gói mặc định (Free).
     *
     * Tạo "lười" lúc đọc thay vì lúc cài app: đúng cho cả shop đã cài TỪ TRƯỚC khi có tính năng này,
     * và không phụ thuộc job sau cài đặt có chạy thành công hay không.
     */
    public function current(User $shop): Plan
    {
        return $this->record($shop)->plan;
    }

    /** Dòng shop_plans của shop (tạo dòng mặc định nếu chưa có). */
    public function record(User $shop): ShopPlan
    {
        // createOrFirst: INSERT trước, trùng unique(user_id) thì đọc lại → an toàn khi 2 request
        // cùng lúc tạo dòng đầu tiên (firstOrCreate có thể ném lỗi trùng khoá trong tình huống đó).
        return ShopPlan::createOrFirst(
            ['user_id' => $shop->id],
            ['plan' => Plan::default(), 'source' => PlanSource::Default],
        );
    }

    /**
     * Đặt gói cho shop; trả về dòng sau khi cập nhật.
     * $attributes: cột phụ ghi cùng lúc (vd shopify_subscription_id, synced_at — BE-5).
     */
    public function set(User $shop, Plan $plan, PlanSource $source, array $attributes = []): ShopPlan
    {
        $record = $this->record($shop);
        $previous = $record->plan;
        $previousSource = $record->source;

        $record->update(['plan' => $plan, 'source' => $source] + $attributes);

        // Chỉ log khi gói/nguồn thật sự đổi — sync định kỳ ra cùng kết quả thì không làm rác log
        if ($previous !== $plan || $previousSource !== $source) {
            Log::info('billing.plan_changed', [
                'shop' => $shop->name,
                'from' => $previous->value,
                'to' => $plan->value,
                'source' => $source->value,
            ]);
        }

        return $record;
    }

    /** Ghi nhận vừa đồng bộ xong mà không đổi gói (vd gói Shopify không nhận ra được). */
    public function touchSynced(User $shop): void
    {
        $this->record($shop)->update(['synced_at' => now()]);
    }
}
