<?php

namespace Tests\Concerns;

use App\Billing\ShopifyPlanSync;
use App\Billing\ShopPlans;
use App\Models\User;

trait InteractsWithShopify
{
    protected string $apiKey = 'test-api-key';

    // php-jwt v7 bắt buộc khoá HS256 ≥ 32 byte. KHÔNG dùng tiền tố "shpss_" (định dạng secret thật của Shopify):
    // GitHub push protection sẽ coi là lộ secret và chặn push.
    protected string $apiSecret = 'test-api-secret-for-hs256-at-least-32-bytes';

    protected function setUpShopifyConfig(): void
    {
        config([
            'shopify-app.api_key' => $this->apiKey,
            'shopify-app.api_secret' => $this->apiSecret,
            'shopify-app.expiring_offline_tokens' => false,
        ]);
    }

    protected function makeShop(string $domain = 'shop-a.myshopify.com'): User
    {
        return User::create([
            'name' => $domain,
            'email' => "shop@{$domain}",
            'password' => 'shpat_test_access_token',
        ]);
    }

    /** Session token JWT như App Bridge cấp; $overrides để tạo token sai/hết hạn/sai aud. */
    protected function sessionToken(string $shop = 'shop-a.myshopify.com', array $overrides = [], ?string $secret = null): string
    {
        $now = time();
        $payload = array_merge([
            'iss' => "https://{$shop}/admin",
            'dest' => "https://{$shop}",
            'aud' => $this->apiKey,
            'sub' => '42',
            'exp' => $now + 60,
            'nbf' => $now - 5,
            'iat' => $now - 5,
            'jti' => bin2hex(random_bytes(8)),
            'sid' => bin2hex(random_bytes(8)),
        ], $overrides);

        $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64(json_encode($payload));
        $sig = $b64(hash_hmac('sha256', "{$head}.{$body}", $secret ?? $this->apiSecret, true));

        return "{$head}.{$body}.{$sig}";
    }

    /** Query có chữ ký HMAC giống Shopify gửi (OAuth callback, mở app trong Admin). */
    protected function signedQuery(array $params, ?string $secret = null): array
    {
        $params += ['timestamp' => (string) time()];
        ksort($params);
        $message = implode('&', array_map(fn ($k) => "{$k}={$params[$k]}", array_keys($params)));
        $params['hmac'] = hash_hmac('sha256', $message, $secret ?? $this->apiSecret);

        return $params;
    }

    protected function shopPayloadFixture(): array
    {
        return [
            'id' => 'gid://shopify/Shop/123456',
            'name' => 'Cửa hàng A',
            'email' => 'owner@shop-a.test',
            'contactEmail' => 'support@shop-a.test',
            'myshopifyDomain' => 'shop-a.myshopify.com',
            'url' => 'https://shop-a.myshopify.com',
            'primaryDomain' => ['host' => 'shop-a.vn', 'url' => 'https://shop-a.vn'],
            'currencyCode' => 'VND',
            'currencyFormats' => [
                'moneyFormat' => '{{amount_no_decimals_with_comma_separator}}₫',
                'moneyWithCurrencyFormat' => '{{amount_no_decimals_with_comma_separator}} VND',
            ],
            'ianaTimezone' => 'Asia/Ho_Chi_Minh',
            'plan' => ['publicDisplayName' => 'Basic', 'partnerDevelopment' => false, 'shopifyPlus' => false],
            'billingAddress' => [
                'firstName' => 'Nguyen', 'lastName' => 'Van A', 'company' => 'Cong ty A',
                'address1' => '1 Le Loi', 'address2' => 'Tang 2', 'city' => 'Ho Chi Minh',
                'province' => 'Ho Chi Minh', 'provinceCode' => 'SG', 'country' => 'Vietnam',
                'countryCodeV2' => 'VN', 'zip' => '700000', 'phone' => '+84900000000',
            ],
        ];
    }

    /**
     * Giả lập Shopify trả về các subscription này cho mọi lần ShopifyPlanSync hỏi (không gọi mạng).
     * Trả về biến đếm số lần đã hỏi Shopify.
     *
     * @param  list<array{id: string, name: string, status: string, test?: bool}>  $subscriptions
     */
    protected function fakeShopifySubscriptions(array $subscriptions = []): \ArrayObject
    {
        $calls = new \ArrayObject;
        $sync = \Mockery::mock(ShopifyPlanSync::class, [app(ShopPlans::class)])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $sync->shouldReceive('fetchActiveSubscriptions')->andReturnUsing(function () use ($subscriptions, $calls) {
            $calls->append(1);

            return array_map(fn (array $s) => $s + ['test' => false, 'currentPeriodEnd' => null], $subscriptions);
        });
        $this->app->instance(ShopifyPlanSync::class, $sync);

        return $calls;
    }
}
