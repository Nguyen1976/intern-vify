<?php

namespace App\Billing;

use App\Exceptions\ShopifyThrottledException;
use App\Models\ShopPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * NGUỒN GÓI SHOPIFY (US2 · BE-5): hỏi Shopify shop đang trả tiền gói nào, ghi vào shop_plans.
 *
 * Sự thật luôn lấy từ GraphQL `currentAppInstallation.activeSubscriptions`, KHÔNG từ payload webhook:
 * webhook app_subscriptions/update chỉ là tín hiệu "có gì đó đổi" (có thể tới trễ, sai thứ tự, 2 cái liền).
 *
 *   subscription ACTIVE tên "Starter"  → Plan::Starter  (khớp config/plans.php → shopify_plan_names)
 *   không có subscription ACTIVE       → Plan::Free     (Free không tạo charge)
 *   tên không khớp gói nào             → GIỮ NGUYÊN gói + log error (lỗi cấu hình, không phạt shop)
 *
 * ⚠ Lệch đặc tả US2: tạm dùng Billing API thay Managed Pricing (vướng phí đăng ký App Store $19).
 *   Chuyển sang Managed Pricing thì viết lại lớp này (nhận diện gói theo handle thay vì theo tên).
 *   Chi tiết + các bước chuyển: docs/decisions/0001-us2-billing-api-thay-managed-pricing.md
 */
class ShopifyPlanSync
{
    private const QUERY = <<<'GQL'
    {
      currentAppInstallation {
        activeSubscriptions { id name status test currentPeriodEnd }
      }
    }
    GQL;

    public function __construct(private readonly ShopPlans $plans) {}

    /**
     * Đồng bộ gói của shop từ Shopify.
     *
     * @param  bool  $force  true = bỏ cả gói đặt tay (plan:set) — dùng cho `php artisan plan:sync`
     */
    public function sync(User $shop, bool $force = false): ShopPlan
    {
        $record = $this->plans->record($shop);

        // Ở local, gói đặt tay thắng để dev thử hạn mức; muốn quay về gói Shopify thì chạy plan:sync.
        if (! $force && $record->source === PlanSource::Manual && config('plans.allow_manual_override')) {
            Log::info('billing.sync_skipped_manual', ['shop' => $shop->name, 'plan' => $record->plan->value]);

            return $record;
        }

        $subscription = $this->pickActive($shop, $this->fetchActiveSubscriptions($shop));

        if ($subscription === null) {
            return $this->plans->set($shop, Plan::Free, PlanSource::Shopify, [
                'shopify_subscription_id' => null,
                'period_start' => null,   // Free → đếm lượt theo tháng dương lịch
                'period_end' => null,
                'synced_at' => now(),
            ]);
        }

        $plan = Plan::fromShopifyPlanName((string) $subscription['name']);

        if ($plan === null) {
            Log::error('billing.unknown_shopify_plan', [
                'shop' => $shop->name,
                'name' => $subscription['name'],
                'subscription' => $subscription['id'],
                'hint' => 'Thêm tên này vào config/plans.php → shopify_plan_names',
            ]);
            $this->plans->touchSynced($shop);

            return $record->refresh();
        }

        return $this->plans->set($shop, $plan, PlanSource::Shopify, [
            'shopify_subscription_id' => $subscription['id'],
            ...$this->billingPeriod($subscription),
            'synced_at' => now(),
        ]);
    }

    /**
     * Chu kỳ thanh toán hiện tại (BE-7). Shopify chỉ cho currentPeriodEnd (ngày gia hạn kế tiếp),
     * không có ngày bắt đầu → suy ra start = end − usage_cycle_days. Không có ngày gia hạn → để trống
     * (UsageMeter quay về tháng dương lịch).
     *
     * @return array{period_start: ?CarbonImmutable, period_end: ?CarbonImmutable}
     */
    private function billingPeriod(array $subscription): array
    {
        if (empty($subscription['currentPeriodEnd'])) {
            return ['period_start' => null, 'period_end' => null];
        }

        // Cột timestamp không lưu múi giờ → đổi về múi giờ app trước khi lưu (như AppSubscriptionsUpdateJob::toAppTime)
        $end = CarbonImmutable::parse($subscription['currentPeriodEnd'])->setTimezone(config('app.timezone'));

        return ['period_start' => $end->subDays((int) config('plans.billing.usage_cycle_days', 30)), 'period_end' => $end];
    }

    /** Chỉ sync khi lần trước đã cũ hơn plans.sync_max_age giây (dùng khi chủ shop mở app). */
    public function syncIfStale(User $shop): ShopPlan
    {
        $record = $this->plans->record($shop);
        $maxAge = (int) config('plans.sync_max_age', 600);

        if ($record->synced_at !== null && $record->synced_at->gt(now()->subSeconds($maxAge))) {
            return $record;
        }

        return $this->sync($shop);
    }

    /**
     * Subscription ACTIVE dùng được. Billing API chỉ cho 1 subscription ACTIVE mỗi app/shop,
     * nhưng vẫn phòng thủ: lỡ có nhiều thì lấy cái đầu và log cảnh báo.
     */
    private function pickActive(User $shop, array $subscriptions): ?array
    {
        $active = array_values(array_filter($subscriptions, function (array $sub) {
            return ($sub['status'] ?? null) === 'ACTIVE'
                && (! ($sub['test'] ?? false) || config('plans.test_charges'));
        }));

        if (count($active) > 1) {
            Log::warning('billing.multiple_active_subscriptions', [
                'shop' => $shop->name,
                'subscriptions' => array_column($active, 'id'),
            ]);
        }

        return $active[0] ?? null;
    }

    /**
     * Gọi Admin GraphQL; trả về mảng subscription dạng mảng thuần.
     * Tách riêng (protected) để test thay bằng dữ liệu giả, giống ShopProfileSyncService::fetchShop().
     *
     * @return list<array{id: string, name: string, status: string, test: bool, currentPeriodEnd: ?string}>
     */
    protected function fetchActiveSubscriptions(User $shop): array
    {
        $response = $shop->api()->graph(self::QUERY);
        $body = json_decode(json_encode($response['body'] ?? null), true);
        $body = is_array($body) ? $body : []; // lỗi mạng/HTML → body là chuỗi, không phải JSON

        if ($throttled = ShopifyThrottledException::fromGraphBody($body)) {
            throw $throttled;
        }

        if (! empty($response['errors']) || ! isset($body['data']['currentAppInstallation'])) {
            Log::error('billing.sync_query_failed', ['shop' => $shop->name, 'status' => $response['status'] ?? null]);
            throw new RuntimeException('Không lấy được gói đăng ký từ Shopify');
        }

        return $body['data']['currentAppInstallation']['activeSubscriptions'] ?? [];
    }
}
