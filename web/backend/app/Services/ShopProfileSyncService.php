<?php

namespace App\Services;

use App\Exceptions\ShopifyThrottledException;
use App\Models\ShopProfile;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ShopProfileSyncService
{
    private const QUERY = <<<'GQL'
    {
      shop {
        id
        name
        email
        contactEmail
        myshopifyDomain
        url
        primaryDomain { host url }
        currencyCode
        currencyFormats { moneyFormat moneyWithCurrencyFormat }
        ianaTimezone
        plan { publicDisplayName partnerDevelopment shopifyPlus }
        billingAddress {
          firstName
          lastName
          company
          address1
          address2
          city
          province
          provinceCode
          country
          countryCodeV2
          zip
          phone
        }
      }
      # Quyền merchant đang cấp cho app — lấy cùng lần gọi, khỏi tốn thêm request
      currentAppInstallation {
        accessScopes { handle }
      }
    }
    GQL;

    public function sync(User $shop): ShopProfile
    {
        $data = $this->fetchShop($shop);

        if (! $data) {
            throw new RuntimeException('Phản hồi Shopify không có dữ liệu shop');
        }

        return ShopProfile::updateOrCreate(
            ['user_id' => $shop->id],
            [
                'shopify_shop_id' => $data['id'],
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'contact_email' => $data['contactEmail'] ?? null,
                'myshopify_domain' => $data['myshopifyDomain'],
                'primary_domain' => $data['primaryDomain']['host'] ?? null,
                'currency_code' => $data['currencyCode'],
                'money_format' => $data['currencyFormats']['moneyFormat'] ?? null,
                'money_with_currency_format' => $data['currencyFormats']['moneyWithCurrencyFormat'] ?? null,
                'iana_timezone' => $data['ianaTimezone'],
                'url' => $data['url'] ?? null,
                'billing_address' => $data['billingAddress'] ?? null,
                'plan_name' => $data['plan']['publicDisplayName'] ?? null,
                'plan_partner_development' => (bool) ($data['plan']['partnerDevelopment'] ?? false),
                'plan_shopify_plus' => (bool) ($data['plan']['shopifyPlus'] ?? false),
                'access_scopes' => $data['accessScopes'] ?? null,
                'synced_at' => now(),
                // Sync chạy sau mỗi lần cài (after_authenticate_job) → cài lại thì bỏ dấu "đã gỡ"
                'uninstalled_at' => null,
            ]
        );
    }

    /**
     * Gọi GraphQL Admin API, trả về node `shop` dạng mảng thuần.
     * Client API được tạo mới mỗi lần qua $shop->api(), KHÔNG cache/serialize đối tượng kết nối.
     */
    protected function fetchShop(User $shop): ?array
    {
        $response = $shop->api()->graph(self::QUERY);

        // Hết điểm rate limit: ném exception riêng kèm số giây phải chờ (job sẽ release đúng chừng đó)
        if ($throttled = ShopifyThrottledException::fromGraphBody($this->toArray($response['body'] ?? null))) {
            throw $throttled;
        }

        if (! empty($response['errors'])) {
            Log::error('Shopify shop query failed', [
                'shop' => $shop->name,
                'status' => $response['status'] ?? null,
                'errors' => $this->toArray($response['errors']),
                'body' => $this->toArray($response['body'] ?? null),
            ]);
            throw new RuntimeException('Không lấy được thông tin shop từ Shopify');
        }

        $data = $this->toArray($response['body'])['data'] ?? [];

        if (empty($data['shop'])) {
            return null;
        }

        // Gộp danh sách quyền vào cùng mảng shop: ["read_orders", "read_products", ...] (đã sắp xếp)
        $scopes = array_column($data['currentAppInstallation']['accessScopes'] ?? [], 'handle');
        sort($scopes);

        return $data['shop'] + ['accessScopes' => $scopes];
    }

    /**
     * Package trả body dạng object ResponseAccess, chuyển về mảng thuần.
     * Khi request lỗi (401, 403...), body có thể chỉ là chuỗi thông báo: giữ lại trong `message`.
     */
    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : ['message' => $value];
        }

        $decoded = json_decode(json_encode($value), true);

        return is_array($decoded) ? $decoded : [];
    }
}
