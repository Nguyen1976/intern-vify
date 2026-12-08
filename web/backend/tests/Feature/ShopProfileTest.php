<?php

namespace Tests\Feature;

use App\Jobs\SyncShopProfileJob;
use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopProfileSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * Tiêu chí: hồ sơ cửa hàng lưu đủ tiền tệ, múi giờ, email liên hệ, tên shop, địa chỉ thanh toán;
 * API lấy thông tin shop hoạt động không phát sinh lỗi.
 */
class ShopProfileTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');

        // Thay lời gọi GraphQL thật bằng dữ liệu mẫu, giữ nguyên phần ánh xạ + lưu DB
        $service = Mockery::mock(ShopProfileSyncService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('fetchShop')->andReturn($this->shopPayloadFixture());
        $this->app->instance(ShopProfileSyncService::class, $service);
    }

    public function test_sync_stores_every_required_field(): void
    {
        $profile = app(ShopProfileSyncService::class)->sync($this->shop);

        $this->assertSame('gid://shopify/Shop/123456', $profile->shopify_shop_id);
        $this->assertSame('Cửa hàng A', $profile->name);
        $this->assertSame('owner@shop-a.test', $profile->email);
        $this->assertSame('support@shop-a.test', $profile->contact_email);
        $this->assertSame('shop-a.myshopify.com', $profile->myshopify_domain);
        $this->assertSame('shop-a.vn', $profile->primary_domain);
        $this->assertSame('VND', $profile->currency_code);
        $this->assertSame('{{amount_no_decimals_with_comma_separator}}₫', $profile->money_format);
        $this->assertSame('{{amount_no_decimals_with_comma_separator}} VND', $profile->money_with_currency_format);
        $this->assertSame('Asia/Ho_Chi_Minh', $profile->iana_timezone);
        $this->assertSame('https://shop-a.myshopify.com', $profile->url);
        $this->assertSame('Basic', $profile->plan_name);
        $this->assertNotNull($profile->synced_at);

        $this->assertSame($this->shopPayloadFixture()['billingAddress'], $profile->fresh()->billing_address);
    }

    public function test_sync_updates_existing_profile_instead_of_duplicating(): void
    {
        $service = app(ShopProfileSyncService::class);
        $service->sync($this->shop);
        $service->sync($this->shop);

        $this->assertSame(1, ShopProfile::where('user_id', $this->shop->id)->count());
    }

    public function test_shop_api_returns_profile_and_syncs_on_first_call(): void
    {
        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken('shop-a.myshopify.com'),
        ])->get('/api/shop')
            ->assertOk()
            ->assertJsonPath('data.name', 'Cửa hàng A')
            ->assertJsonPath('data.currency_code', 'VND')
            ->assertJsonPath('data.iana_timezone', 'Asia/Ho_Chi_Minh')
            ->assertJsonPath('data.contact_email', 'support@shop-a.test')
            ->assertJsonPath('data.billing_address.address1', '1 Le Loi')
            ->assertJsonPath('data.billing_address.countryCodeV2', 'VN');
    }

    public function test_shop_sync_api_works(): void
    {
        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken('shop-a.myshopify.com'),
        ])->post('/api/shop/sync')
            ->assertOk()
            ->assertJsonPath('data.myshopify_domain', 'shop-a.myshopify.com');
    }

    public function test_after_authenticate_job_syncs_profile(): void
    {
        (new SyncShopProfileJob($this->shop))->handle(app(ShopProfileSyncService::class));

        $this->assertDatabaseHas('shop_profiles', ['user_id' => $this->shop->id, 'currency_code' => 'VND']);
    }

    public function test_api_connection_object_is_never_serialized_into_cache_or_queue(): void
    {
        $this->shop->api(); // khởi tạo client kết nối trên model

        $payload = serialize(new SyncShopProfileJob($this->shop));

        $this->assertStringNotContainsString('BasicShopifyAPI', $payload);
        $this->assertStringNotContainsString('GuzzleHttp', $payload);
        $this->assertStringNotContainsString('shpat_test_access_token', $payload);
    }
}
