<?php

namespace App\Services;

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
    }
    GQL;

    public function sync(User $shop): ShopProfile
    {
        // Mỗi lần cần thì tạo client mới, KHÔNG cache object client
        $response = $shop->api()->graph(self::QUERY);

        if (! empty($response['errors'])) {
            Log::error('Shopify shop query failed', [
                'shop'   => $shop->name,
                'status' => $response['status'] ?? null,
                'body'   => $this->toArray($response['body'] ?? null),
            ]);
            throw new RuntimeException('Không lấy được thông tin shop từ Shopify');
        }

        $body = $this->toArray($response['body']);
        $data = $body['data']['shop'] ?? null;

        if (! $data) {
            throw new RuntimeException('Phản hồi Shopify không có dữ liệu shop');
        }

        return ShopProfile::updateOrCreate(
            ['user_id' => $shop->id],
            [
                'shopify_shop_id'            => $data['id'],
                'name'                       => $data['name'],
                'email'                      => $data['email'] ?? null,
                'contact_email'              => $data['contactEmail'] ?? null,
                'myshopify_domain'           => $data['myshopifyDomain'],
                'primary_domain'             => $data['primaryDomain']['host'] ?? null,
                'currency_code'              => $data['currencyCode'],
                'money_format'               => $data['currencyFormats']['moneyFormat'] ?? null,
                'money_with_currency_format' => $data['currencyFormats']['moneyWithCurrencyFormat'] ?? null,
                'iana_timezone'              => $data['ianaTimezone'],
                'url'                        => $data['url'] ?? null,
                'billing_address'            => $data['billingAddress'] ?? null,
                'plan_name'                  => $data['plan']['publicDisplayName'] ?? null,
                'plan_partner_development'   => (bool) ($data['plan']['partnerDevelopment'] ?? false),
                'plan_shopify_plus'          => (bool) ($data['plan']['shopifyPlus'] ?? false),
                'synced_at'                  => now(),
            ]
        );
    }

    /** Package trả body dạng object ResponseAccess, chuyển về mảng thuần */
    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }
        return json_decode(json_encode($value), true) ?? [];
    }
}