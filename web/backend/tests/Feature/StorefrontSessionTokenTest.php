<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US1: "Toàn bộ yêu cầu từ Shopify Admin và Storefront bắt buộc xác thực chữ ký Session Token JWT,
 *       loại bỏ hoàn toàn cơ chế tin cậy tham số query truyền thẳng tên miền shop."
 * File này kiểm phần Storefront (UI extension → /api/storefront/*).
 */
class StorefrontSessionTokenTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const URI = '/api/storefront/session';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->makeShop('shop-a.myshopify.com');
        $this->makeShop('shop-b.myshopify.com');
    }

    /** Token giống extension cấp: không có iss, dest là tên miền trần, sub là khách hàng. */
    private function storefrontToken(string $shop = 'shop-a.myshopify.com', array $overrides = [], ?string $secret = null): string
    {
        $payload = array_merge([
            'dest' => $shop,
            'aud' => $this->apiKey,
            'sub' => 'gid://shopify/Customer/777',
            'exp' => time() + 300,
            'nbf' => time() - 5,
            'iat' => time() - 5,
            'jti' => bin2hex(random_bytes(8)),
        ], $overrides);

        // sessionToken() của trait gộp sẵn iss/sid kiểu Admin → bỏ đi để giống token extension
        $token = $this->sessionToken($shop, $payload, $secret);
        [$head, $body] = explode('.', $token);
        $claims = array_diff_key(json_decode(base64_decode(strtr($body, '-_', '+/')), true), array_flip(array_diff(['iss', 'sid'], array_keys($overrides))));

        $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $body = $b64(json_encode($claims));
        $sig = $b64(hash_hmac('sha256', "{$head}.{$body}", $secret ?? $this->apiSecret, true));

        return "{$head}.{$body}.{$sig}";
    }

    private function callStorefront(?string $token, string $uri = self::URI, array $headers = [])
    {
        $headers = ['Accept' => 'application/json'] + $headers;
        if ($token !== null) {
            $headers['Authorization'] = "Bearer {$token}";
        }

        return $this->withHeaders($headers)->get($uri);
    }

    // ---- hợp lệ -------------------------------------------------------------------------

    public function test_valid_extension_token_is_accepted_and_shop_comes_from_dest(): void
    {
        $this->callStorefront($this->storefrontToken())
            ->assertOk()
            ->assertJsonPath('data.shop', 'shop-a.myshopify.com')
            ->assertJsonPath('data.customer_signed_in', true);
    }

    public function test_dest_with_https_scheme_is_accepted(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['dest' => 'https://shop-a.myshopify.com']))
            ->assertOk()
            ->assertJsonPath('data.shop', 'shop-a.myshopify.com');
    }

    public function test_guest_customer_without_sub_is_accepted(): void
    {
        $token = $this->storefrontToken();
        // token không có sub (khách chưa đăng nhập)
        [$h, $b] = explode('.', $token);
        $claims = json_decode(base64_decode(strtr($b, '-_', '+/')), true);
        unset($claims['sub']);
        $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $b = $b64(json_encode($claims));
        $token = "{$h}.{$b}.".$b64(hash_hmac('sha256', "{$h}.{$b}", $this->apiSecret, true));

        $this->callStorefront($token)->assertOk()->assertJsonPath('data.customer_signed_in', false);
    }

    // ---- thiếu / hỏng / giả token -----------------------------------------------------------

    public function test_missing_token_is_rejected(): void
    {
        $this->callStorefront(null)->assertUnauthorized()->assertJsonPath('code', 'token_missing');
    }

    public function test_shop_query_param_alone_is_not_trusted(): void
    {
        $this->callStorefront(null, self::URI.'?shop=shop-a.myshopify.com')->assertUnauthorized();
    }

    public function test_malformed_token_is_rejected(): void
    {
        $this->callStorefront('not-a-jwt')->assertUnauthorized()->assertJsonPath('code', 'token_invalid');
    }

    public function test_token_signed_with_wrong_secret_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', [], 'attacker-secret'))
            ->assertUnauthorized()->assertJsonPath('code', 'token_invalid');
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['exp' => time() - 60]))
            ->assertUnauthorized()->assertJsonPath('code', 'token_invalid');
    }

    public function test_token_not_yet_valid_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['nbf' => time() + 120, 'iat' => time() + 120]))
            ->assertUnauthorized()->assertJsonPath('code', 'token_invalid');
    }

    public function test_token_for_another_app_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['aud' => 'other-app']))
            ->assertUnauthorized()->assertJsonPath('code', 'token_wrong_audience');
    }

    public function test_token_with_invalid_dest_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['dest' => 'evil.example.com']))
            ->assertUnauthorized()->assertJsonPath('code', 'token_invalid_shop');
    }

    public function test_token_whose_iss_points_to_another_shop_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-a.myshopify.com', ['iss' => 'https://shop-b.myshopify.com/admin']))
            ->assertUnauthorized()->assertJsonPath('code', 'token_invalid_shop');
    }

    // ---- giả mạo tên shop ------------------------------------------------------------------

    public function test_forged_shop_query_param_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken(), self::URI.'?shop=shop-b.myshopify.com')
            ->assertUnauthorized()->assertJsonPath('code', 'shop_mismatch');
    }

    public function test_forged_shop_header_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken(), self::URI, ['X-Shop-Domain' => 'shop-b.myshopify.com'])
            ->assertUnauthorized()->assertJsonPath('code', 'shop_mismatch');
    }

    public function test_matching_shop_param_is_allowed(): void
    {
        $this->callStorefront($this->storefrontToken(), self::URI.'?shop=shop-a.myshopify.com')->assertOk();
    }

    // ---- shop chưa cài / đã gỡ ---------------------------------------------------------------

    public function test_unknown_shop_is_rejected(): void
    {
        $this->callStorefront($this->storefrontToken('shop-z.myshopify.com'))
            ->assertUnauthorized()->assertJsonPath('code', 'shop_not_installed');
    }

    public function test_uninstalled_shop_is_rejected(): void
    {
        User::where('name', 'shop-a.myshopify.com')->first()->delete(); // soft delete như khi gỡ app

        $this->callStorefront($this->storefrontToken())
            ->assertUnauthorized()->assertJsonPath('code', 'shop_not_installed');
    }

    // ---- tách biệt Admin / Storefront, CORS ----------------------------------------------------

    /**
     * Lỗ hổng của package: verify.shopify chấp nhận token extension (không có sid) cho route Admin.
     * Khách ngoài storefront tự lấy được token này → không được đọc dữ liệu Admin (email, địa chỉ của shop...).
     */
    public function test_storefront_token_cannot_be_used_on_admin_api(): void
    {
        foreach (['/api/session', '/api/shop', '/api/products'] as $uri) {
            $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->storefrontToken()])
                ->get($uri)
                ->assertUnauthorized()
                ->assertJsonPath('code', 'not_admin_token');
        }
    }

    public function test_admin_token_without_sid_is_rejected_on_admin_api(): void
    {
        // Có iss đúng nhưng thiếu sid → không phải phiên nhân viên trong Admin
        $token = $this->storefrontToken('shop-a.myshopify.com', ['iss' => 'https://shop-a.myshopify.com/admin']);

        $this->withHeaders(['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"])
            ->get('/api/shop')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'not_admin_token');
    }

    public function test_cors_preflight_is_allowed_for_storefront_routes_only(): void
    {
        $preflight = [
            'Origin' => 'https://extensions.shopifycdn.com',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization',
        ];

        $this->withHeaders($preflight)->options(self::URI)
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->withHeaders($preflight)->options('/api/session')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
