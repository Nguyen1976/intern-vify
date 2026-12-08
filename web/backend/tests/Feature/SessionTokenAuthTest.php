<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * Tiêu chí: mọi yêu cầu thiếu token hợp lệ hoặc giả mạo tham số tên shop đều bị từ chối với mã lỗi xác thực.
 */
class SessionTokenAuthTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->makeShop('shop-a.myshopify.com');
        $this->makeShop('shop-b.myshopify.com');
    }

    private function getApi(string $uri, ?string $token, array $headers = [])
    {
        $headers = ['Accept' => 'application/json'] + $headers;
        if ($token !== null) {
            $headers['Authorization'] = "Bearer {$token}";
        }

        return $this->withHeaders($headers)->get($uri);
    }

    public function test_valid_session_token_is_accepted_and_shop_comes_from_token(): void
    {
        $this->getApi('/api/session', $this->sessionToken('shop-a.myshopify.com'))
            ->assertOk()
            ->assertJsonPath('data.shop', 'shop-a.myshopify.com');
    }

    public function test_missing_token_is_rejected(): void
    {
        $this->getApi('/api/session', null)->assertUnauthorized();
    }

    public function test_missing_token_with_only_shop_query_param_is_rejected(): void
    {
        // Cơ chế cũ "tin ?shop=" không còn: chỉ có tham số shop thì không vào được
        $this->getApi('/api/session?shop=shop-a.myshopify.com', null)->assertUnauthorized();
        $this->getApi('/api/shop?shop=shop-a.myshopify.com', null)->assertUnauthorized();
    }

    public function test_malformed_token_is_rejected_with_retry_header(): void
    {
        $this->getApi('/api/session', 'not-a-jwt')
            ->assertUnauthorized()
            ->assertHeader('X-Shopify-Retry-Invalid-Session-Request', '1');
    }

    public function test_token_signed_with_wrong_secret_is_rejected(): void
    {
        $this->getApi('/api/session', $this->sessionToken('shop-a.myshopify.com', [], 'attacker-secret'))
            ->assertUnauthorized();
    }

    public function test_expired_token_is_rejected_with_retry_header(): void
    {
        $token = $this->sessionToken('shop-a.myshopify.com', ['exp' => time() - 120, 'nbf' => time() - 300, 'iat' => time() - 300]);

        $this->getApi('/api/session', $token)
            ->assertUnauthorized()
            ->assertHeader('X-Shopify-Retry-Invalid-Session-Request', '1');
    }

    public function test_token_for_another_app_is_rejected(): void
    {
        $this->getApi('/api/session', $this->sessionToken('shop-a.myshopify.com', ['aud' => 'other-app']))
            ->assertUnauthorized();
    }

    public function test_token_with_mismatched_issuer_and_destination_is_rejected(): void
    {
        $token = $this->sessionToken('shop-a.myshopify.com', ['iss' => 'https://shop-b.myshopify.com/admin']);

        $this->getApi('/api/session', $token)->assertUnauthorized();
    }

    public function test_forged_shop_query_param_is_rejected(): void
    {
        $this->getApi('/api/shop?shop=shop-b.myshopify.com', $this->sessionToken('shop-a.myshopify.com'))
            ->assertUnauthorized()
            ->assertHeaderMissing('X-Shopify-Retry-Invalid-Session-Request');
    }

    public function test_forged_shop_header_is_rejected(): void
    {
        $this->getApi('/api/session', $this->sessionToken('shop-a.myshopify.com'), ['X-Shop-Domain' => 'shop-b.myshopify.com'])
            ->assertUnauthorized();
    }

    public function test_forged_shop_in_json_body_is_rejected(): void
    {
        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken('shop-a.myshopify.com'),
        ])->postJson('/api/shop/sync', ['shop' => 'shop-b.myshopify.com'])
            ->assertUnauthorized();
    }

    public function test_every_api_route_requires_a_session_token(): void
    {
        $apiRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api'));

        $this->assertNotEmpty($apiRoutes);

        foreach ($apiRoutes as $route) {
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $uri = '/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri());

            $this->json($method, $uri)->assertUnauthorized();
        }
    }
}
