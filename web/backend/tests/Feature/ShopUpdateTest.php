<?php

namespace Tests\Feature;

use App\Exceptions\ShopifyThrottledException;
use App\Jobs\Webhooks\ShopUpdateJob;
use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopProfileSyncService;
use App\Support\ShopCache;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * shop/update: đồng bộ lại hồ sơ qua GraphQL; đổi tiền tệ thì xoá cache shop;
 * bị THROTTLED thì release đúng số giây Shopify tính, không tính là lỗi.
 */
class ShopUpdateTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        ShopProfile::create([
            'user_id' => $this->shop->id,
            'shopify_shop_id' => 'gid://shopify/Shop/1',
            'name' => 'Tên cũ',
            'myshopify_domain' => self::SHOP,
            'currency_code' => 'VND',
            'iana_timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        ShopCache::put(self::SHOP, 'products:first', ['giá theo VND'], 600);
    }

    private function shopifyReturns(array $overrides = []): void
    {
        $service = Mockery::mock(ShopProfileSyncService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('fetchShop')->andReturn($overrides + [
            'id' => 'gid://shopify/Shop/1',
            'name' => 'Tên mới',
            'myshopifyDomain' => self::SHOP,
            'currencyCode' => 'VND',
            'ianaTimezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $this->app->instance(ShopProfileSyncService::class, $service);
    }

    private function runJob(): void
    {
        ShopUpdateJob::dispatchSync(self::SHOP, (object) ['myshopify_domain' => self::SHOP]);
    }

    public function test_resyncs_profile_from_shopify(): void
    {
        $this->shopifyReturns();

        $this->runJob();

        $this->assertSame('Tên mới', ShopProfile::where('user_id', $this->shop->id)->value('name'));
    }

    public function test_any_shop_update_refreshes_shop_cache(): void
    {
        // Chỉ đổi tên (tiền tệ giữ nguyên) vẫn phải làm mới cache — US3: "làm mới bộ nhớ đệm"
        $this->shopifyReturns();

        $this->runJob();

        $this->assertNull(ShopCache::get(self::SHOP, 'products:first'));
    }

    public function test_currency_change_flushes_shop_cache(): void
    {
        $this->shopifyReturns(['currencyCode' => 'USD']);

        $this->runJob();

        $this->assertSame('USD', ShopProfile::where('user_id', $this->shop->id)->value('currency_code'));
        $this->assertNull(ShopCache::get(self::SHOP, 'products:first'));
    }

    public function test_uninstalled_shop_is_ignored(): void
    {
        $service = Mockery::mock(ShopProfileSyncService::class);
        $service->shouldNotReceive('sync');
        $this->app->instance(ShopProfileSyncService::class, $service);
        $this->shop->delete();

        $this->runJob();

        $this->assertSame('Tên cũ', ShopProfile::where('user_id', $this->shop->id)->value('name'));
    }

    public function test_throttled_job_is_released_for_the_wait_shopify_computed(): void
    {
        $service = Mockery::mock(ShopProfileSyncService::class);
        $service->shouldReceive('sync')->andThrow(new ShopifyThrottledException(7));
        $this->app->instance(ShopProfileSyncService::class, $service);

        // Gắn một queue job giả để bắt lời gọi release(giây)
        $job = new ShopUpdateJob(self::SHOP, (object) []);
        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('release')->once()->with(Mockery::on(fn ($s) => $s >= 7 && $s <= 10)); // 7s + jitter 0–3s
        $job->setJob($queueJob);

        $this->app->call([$job, 'handle']);

        $this->assertSame('Tên cũ', ShopProfile::where('user_id', $this->shop->id)->value('name'));
    }

    public function test_throttle_wait_is_computed_from_graphql_cost(): void
    {
        $body = [
            'errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]],
            'extensions' => ['cost' => [
                'requestedQueryCost' => 52,
                'throttleStatus' => ['maximumAvailable' => 2000, 'currentlyAvailable' => 12, 'restoreRate' => 100],
            ]],
        ];

        // cần 52, còn 12, hồi 100 điểm/giây → ceil(40/100) = 1 giây
        $this->assertSame(1, ShopifyThrottledException::fromGraphBody($body)->retryAfter);

        $body['extensions']['cost']['throttleStatus']['restoreRate'] = 10;
        $this->assertSame(4, ShopifyThrottledException::fromGraphBody($body)->retryAfter); // ceil(40/10)

        $this->assertNull(ShopifyThrottledException::fromGraphBody(['errors' => [['message' => 'Access denied']]]));
    }
}
