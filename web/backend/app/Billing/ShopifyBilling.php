<?php

namespace App\Billing;

use App\Exceptions\ShopifyThrottledException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * ĐỔI GÓI qua Shopify Billing API (US2 · BE-6).
 *
 *   gói trả phí → appSubscriptionCreate → trả confirmationUrl; FE chuyển chủ shop tới đó để DUYỆT.
 *                 Chưa đổi gì trong DB: gói chỉ đổi khi Shopify báo đã duyệt (webhook → ShopifyPlanSync).
 *   gói Free    → appSubscriptionCancel subscription đang có → ShopifyPlanSync về Free ngay.
 *
 * Giá/tên/kỳ lấy từ config/plans.php (bảng gói duy nhất). Đang có gói trả phí mà tạo charge gói khác thì
 * khi duyệt, Shopify tự THAY gói cũ (replacementBehavior mặc định STANDARD) — không cần huỷ trước.
 *
 * ⚠ Lệch đặc tả US2 (Managed Pricing): chuyển sang Managed Pricing thì bỏ lớp này,
 *   thay bằng redirect tới trang chọn gói admin.shopify.com/store/{store}/charges/{app}/pricing_plans.
 *   Chi tiết + các bước chuyển: docs/decisions/0001-us2-billing-api-thay-managed-pricing.md
 */
class ShopifyBilling
{
    private const CREATE = <<<'GQL'
    mutation create($name: String!, $returnUrl: URL!, $test: Boolean, $lineItems: [AppSubscriptionLineItemInput!]!) {
      appSubscriptionCreate(name: $name, returnUrl: $returnUrl, test: $test, lineItems: $lineItems) {
        userErrors { field message }
        confirmationUrl
        appSubscription { id status }
      }
    }
    GQL;

    private const CANCEL = <<<'GQL'
    mutation cancel($id: ID!) {
      appSubscriptionCancel(id: $id) {
        userErrors { field message }
        appSubscription { id status }
      }
    }
    GQL;

    private const APP_HANDLE = '{ currentAppInstallation { app { handle } } }';

    public function __construct(
        private readonly ShopPlans $plans,
        private readonly ShopifyPlanSync $sync,
    ) {}

    /**
     * Tạo charge cho gói trả phí; trả URL trang duyệt của Shopify.
     *
     * @return array{confirmation_url: string, subscription_id: string}
     */
    public function subscribe(User $shop, Plan $plan): array
    {
        if ($plan->isFree()) {
            throw new \InvalidArgumentException('Gói Free không tạo charge — dùng cancel().');
        }

        $data = $this->mutate($shop, self::CREATE, [
            'name' => $plan->shopifyName(),
            'returnUrl' => $this->returnUrl($shop),
            'test' => (bool) config('plans.test_charges'),
            'lineItems' => [[
                'plan' => ['appRecurringPricingDetails' => [
                    'price' => ['amount' => $plan->price(), 'currencyCode' => config('plans.billing.currency', 'USD')],
                    'interval' => config('plans.billing.interval', 'EVERY_30_DAYS'),
                ]],
            ]],
        ], 'appSubscriptionCreate');

        Log::info('billing.charge_created', [
            'shop' => $shop->name,
            'plan' => $plan->value,
            'subscription' => $data['appSubscription']['id'] ?? null,
            'test' => (bool) config('plans.test_charges'),
        ]);

        return [
            'confirmation_url' => (string) $data['confirmationUrl'],
            'subscription_id' => (string) ($data['appSubscription']['id'] ?? ''),
        ];
    }

    /** Về gói Free: huỷ subscription trả phí đang có (nếu có) rồi đồng bộ lại ngay. */
    public function cancel(User $shop): void
    {
        $subscriptionId = $this->plans->record($shop)->shopify_subscription_id;

        if ($subscriptionId !== null) {
            $this->mutate($shop, self::CANCEL, ['id' => $subscriptionId], 'appSubscriptionCancel');
            Log::info('billing.subscription_cancelled', ['shop' => $shop->name, 'subscription' => $subscriptionId]);
        }

        $this->sync->sync($shop, force: true);
    }

    /** Sau khi duyệt charge, Shopify đưa chủ shop về đây (trang app trong Shopify Admin). */
    public function returnUrl(User $shop): string
    {
        $store = str_replace('.myshopify.com', '', $shop->name);
        // '' = trang chủ app; thiếu dấu '/' đầu (vd 'billing') thì tự thêm để URL không dính vào handle.
        $path = trim((string) config('plans.billing.return_path', ''));
        $path = $path === '' ? '' : '/'.ltrim($path, '/');

        return "https://admin.shopify.com/store/{$store}/apps/{$this->appHandle($shop)}{$path}";
    }

    private function appHandle(User $shop): string
    {
        $configured = config('plans.billing.app_handle');
        if (filled($configured)) {
            return (string) $configured;
        }

        // Handle là của app, giống nhau với mọi shop → hỏi một lần, cache lâu dài.
        return Cache::rememberForever('shopify.app_handle', function () use ($shop) {
            $handle = $this->request($shop, self::APP_HANDLE)['data']['currentAppInstallation']['app']['handle'] ?? null;

            return $handle ?: throw new RuntimeException('Không lấy được app handle từ Shopify');
        });
    }

    /** Chạy mutation, ném lỗi nếu Shopify trả userErrors; trả về node kết quả. */
    private function mutate(User $shop, string $query, array $variables, string $field): array
    {
        $data = $this->request($shop, $query, $variables)['data'][$field] ?? null;

        if (! is_array($data)) {
            throw new RuntimeException("Shopify không trả kết quả {$field}");
        }

        if (! empty($data['userErrors'])) {
            Log::warning('billing.shopify_user_errors', ['shop' => $shop->name, 'field' => $field, 'errors' => $data['userErrors']]);
            throw new RuntimeException(implode('; ', array_column($data['userErrors'], 'message')));
        }

        return $data;
    }

    /**
     * Gọi Admin GraphQL, trả body dạng mảng thuần. Tách riêng (protected) để test thay bằng dữ liệu giả.
     */
    protected function request(User $shop, string $query, array $variables = []): array
    {
        $response = $shop->api()->graph($query, $variables);
        $body = json_decode(json_encode($response['body'] ?? null), true);
        $body = is_array($body) ? $body : [];

        if ($throttled = ShopifyThrottledException::fromGraphBody($body)) {
            throw $throttled;
        }

        if (! empty($response['errors'])) {
            Log::error('billing.shopify_request_failed', ['shop' => $shop->name, 'status' => $response['status'] ?? null]);
            throw new RuntimeException('Gọi Shopify Billing API thất bại');
        }

        return $body;
    }
}
