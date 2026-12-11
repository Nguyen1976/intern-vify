<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * Tiêu chí: nhập đúng tên miền ở màn đăng nhập -> hoàn tất OAuth -> mở app nhúng trong Shopify Admin.
 */
class OAuthFlowTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
    }

    /** Bước 1 và trả về state đã lưu trong session. */
    private function beginOAuth(string $shop = 'shop-a.myshopify.com'): string
    {
        $response = $this->get('/authenticate?shop='.$shop);
        $response->assertRedirect();

        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['state'];
    }

    public function test_invalid_domain_is_sent_back_to_login(): void
    {
        foreach (['', 'evil.com', 'shop-a.myshopify.com.evil.com', 'https://evil.com/?x=.myshopify.com', '-bad.myshopify.com'] as $shop) {
            $this->get('/authenticate?shop='.urlencode($shop))->assertRedirect('/login?error=invalid_shop');
        }
    }

    public function test_valid_domain_redirects_to_shopify_authorize_with_state_and_minimal_scopes(): void
    {
        $response = $this->get('/authenticate?shop=SHOP-A.myshopify.com');

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://shop-a.myshopify.com/admin/oauth/authorize?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame($this->apiKey, $query['client_id']);
        $this->assertSame('read_orders,write_orders,write_order_edits,read_products,read_customers,read_inventory,read_merchant_managed_fulfillment_orders', $query['scope']);
        $this->assertStringEndsWith('/authenticate', $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));
        $this->assertSame($query['state'], session('shopify_oauth.state'));
    }

    public function test_handle_only_input_is_normalized(): void
    {
        $this->get('/authenticate?shop=shop-a')->assertRedirectContains('https://shop-a.myshopify.com/admin/oauth/authorize');
    }

    public function test_callback_with_invalid_hmac_is_rejected(): void
    {
        $state = $this->beginOAuth();
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state], 'wrong-secret');

        $this->get('/authenticate?'.http_build_query($query))->assertUnauthorized();
    }

    public function test_callback_with_wrong_state_is_rejected(): void
    {
        $this->beginOAuth();
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => 'forged-state']);

        $this->get('/authenticate?'.http_build_query($query))->assertUnauthorized();
    }

    public function test_callback_for_a_different_shop_than_requested_is_rejected(): void
    {
        $state = $this->beginOAuth('shop-a.myshopify.com');
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-b.myshopify.com', 'state' => $state]);

        $this->get('/authenticate?'.http_build_query($query))->assertUnauthorized();
    }

    public function test_callback_without_starting_oauth_is_rejected(): void
    {
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => 'x']);

        $this->get('/authenticate?'.http_build_query($query))->assertUnauthorized();
    }

    public function test_state_cannot_be_replayed(): void
    {
        $this->mock(AuthenticateShop::class)->shouldReceive('__invoke')->once()->andReturn([['completed' => true], true]);

        $state = $this->beginOAuth();
        $url = '/authenticate?'.http_build_query($this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state]));

        $this->get($url)->assertRedirect();
        $this->get($url)->assertUnauthorized();
    }

    public function test_successful_callback_installs_shop_and_opens_embedded_app_in_admin(): void
    {
        $this->mock(AuthenticateShop::class)
            ->shouldReceive('__invoke')->once()
            ->andReturn([['completed' => true, 'shop_id' => 1], true]);

        $state = $this->beginOAuth();
        $host = rtrim(base64_encode('admin.shopify.com/store/shop-a'), '=');
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state, 'host' => $host]);

        $this->get('/authenticate?'.http_build_query($query))
            ->assertRedirect("https://admin.shopify.com/store/shop-a/apps/{$this->apiKey}");
    }

    public function test_successful_callback_without_host_falls_back_to_shop_admin(): void
    {
        $this->mock(AuthenticateShop::class)->shouldReceive('__invoke')->andReturn([['completed' => true], true]);

        $state = $this->beginOAuth();
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state]);

        $this->get('/authenticate?'.http_build_query($query))
            ->assertRedirect("https://shop-a.myshopify.com/admin/apps/{$this->apiKey}");
    }

    public function test_malicious_host_cannot_cause_open_redirect(): void
    {
        $this->mock(AuthenticateShop::class)->shouldReceive('__invoke')->andReturn([['completed' => true], true]);

        $state = $this->beginOAuth();
        $host = base64_encode('evil.com/phish');
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state, 'host' => $host]);

        $this->get('/authenticate?'.http_build_query($query))
            ->assertRedirect("https://shop-a.myshopify.com/admin/apps/{$this->apiKey}");
    }

    public function test_failed_token_exchange_returns_to_login(): void
    {
        $this->mock(AuthenticateShop::class)->shouldReceive('__invoke')->andReturn([['completed' => false, 'url' => null], false]);

        $state = $this->beginOAuth();
        $query = $this->signedQuery(['code' => 'abc', 'shop' => 'shop-a.myshopify.com', 'state' => $state]);

        $this->get('/authenticate?'.http_build_query($query))->assertRedirect('/login?error=oauth_failed');
    }

    public function test_iframe_csp_only_trusts_signed_shop_param(): void
    {
        $this->get('/login?shop=attacker.myshopify.com')
            ->assertHeader('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com;');

        $signed = $this->signedQuery(['shop' => 'shop-a.myshopify.com']);
        $this->get('/?'.http_build_query($signed))
            ->assertHeader('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com https://shop-a.myshopify.com;');
    }
}
