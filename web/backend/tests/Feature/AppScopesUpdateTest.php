<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\AppScopesUpdateJob;
use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopProfileSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * app/scopes_update: hỏi lại Shopify và lưu quyền đang được cấp; cảnh báo khi thiếu quyền bắt buộc.
 */
class AppScopesUpdateTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        config(['shopify-app.api_scopes' => 'read_orders,write_orders,read_products']);
        $this->shop = $this->makeShop(self::SHOP);
    }

    /** Giả lập Shopify trả về danh sách quyền đang cấp (không gọi mạng thật). */
    private function shopifyGrants(array $scopes): void
    {
        $service = Mockery::mock(ShopProfileSyncService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('fetchShop')->andReturn([
            'id' => 'gid://shopify/Shop/1',
            'name' => 'Cửa hàng A',
            'myshopifyDomain' => self::SHOP,
            'currencyCode' => 'VND',
            'ianaTimezone' => 'Asia/Ho_Chi_Minh',
            'accessScopes' => $scopes,
        ]);
        $this->app->instance(ShopProfileSyncService::class, $service);
    }

    private function runJob(array $payload = ['previous' => [], 'current' => []]): void
    {
        AppScopesUpdateJob::dispatchSync(self::SHOP, (object) $payload);
    }

    public function test_stores_scopes_reported_by_shopify_not_by_payload(): void
    {
        $this->shopifyGrants(['read_products', 'write_orders']);

        // Payload nói "current" có read_customers — nhưng Shopify (nguồn sự thật) thì không
        $this->runJob(['previous' => ['read_products'], 'current' => ['read_products', 'read_customers']]);

        $this->assertSame(
            ['read_products', 'write_orders'],
            ShopProfile::where('user_id', $this->shop->id)->value('access_scopes'),
        );
    }

    public function test_warns_when_required_scope_is_missing(): void
    {
        Log::spy();
        $this->shopifyGrants(['write_orders']); // thiếu read_products

        $this->runJob();

        Log::shouldHaveReceived('warning')
            ->with('shopify.scopes_update.missing_required', Mockery::on(fn ($ctx) => $ctx['missing'] === ['read_products']))
            ->once();
    }

    public function test_write_scope_implies_read_scope(): void
    {
        $this->assertSame([], AppScopesUpdateJob::missingScopes(['write_orders', 'read_products'], ['read_orders', 'write_orders', 'read_products']));
        $this->assertSame(['write_orders'], AppScopesUpdateJob::missingScopes(['read_orders'], ['read_orders', 'write_orders']));
    }

    public function test_uninstalled_shop_is_ignored(): void
    {
        $service = Mockery::mock(ShopProfileSyncService::class);
        $service->shouldNotReceive('sync');
        $this->app->instance(ShopProfileSyncService::class, $service);

        $this->shop->delete(); // soft delete = đã gỡ app

        $this->runJob();

        $this->assertSame(0, ShopProfile::count());
    }
}
