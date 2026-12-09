<?php

namespace Tests\Feature;

use App\Jobs\AppUninstalledJob;
use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopProfileSyncService;
use App\Support\ShopCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * app/uninstalled: xoá token + session + cache, đánh dấu hồ sơ đã gỡ, GIỮ dữ liệu hồ sơ;
 * chạy lại an toàn; cài lại thì bỏ dấu đã gỡ.
 */
class AppUninstalledTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();

        $this->shop = $this->makeShop(self::SHOP); // password = access token giả
        ShopProfile::create([
            'user_id' => $this->shop->id,
            'shopify_shop_id' => 'gid://shopify/Shop/1',
            'name' => 'Cửa hàng A',
            'myshopify_domain' => self::SHOP,
            'currency_code' => 'VND',
            'iana_timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        DB::table('sessions')->insert([
            'id' => 'sess-1', 'user_id' => $this->shop->id, 'payload' => '', 'last_activity' => time(),
        ]);
        ShopCache::put(self::SHOP, 'products:first', ['cached'], 600);
    }

    /** Gửi webhook thật qua cổng; phpunit dùng QUEUE_CONNECTION=sync nên job chạy ngay trong request. */
    private function sendUninstallWebhook(string $webhookId = 'wh-uninstall-1')
    {
        $raw = json_encode(['id' => 1, 'myshopify_domain' => self::SHOP]);

        return $this->call('POST', '/webhooks/app/uninstalled', [], [], [], [
            'HTTP_X_SHOPIFY_TOPIC' => 'app/uninstalled',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $this->apiSecret, true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $webhookId,
            'CONTENT_TYPE' => 'application/json',
        ], $raw);
    }

    public function test_uninstall_revokes_access_and_marks_profile(): void
    {
        $this->sendUninstallWebhook()->assertOk();

        $shop = User::withTrashed()->find($this->shop->id);
        $this->assertSame('', $shop->password, 'access token phải bị xoá');
        $this->assertTrue($shop->trashed(), 'shop phải bị soft-delete');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->shop->id)->count());
        $this->assertNull(ShopCache::get(self::SHOP, 'products:first'));

        $profile = ShopProfile::where('user_id', $this->shop->id)->first();
        $this->assertNotNull($profile, 'hồ sơ phải được GIỮ cho tới shop/redact');
        $this->assertNotNull($profile->uninstalled_at);
        $this->assertSame('Cửa hàng A', $profile->name);
    }

    public function test_running_job_twice_is_safe_and_keeps_first_uninstall_time(): void
    {
        $this->sendUninstallWebhook('wh-a')->assertOk();
        $first = ShopProfile::where('user_id', $this->shop->id)->value('uninstalled_at');

        $this->travel(5)->minutes();
        // Retry của queue: chạy thẳng job lần 2 (không qua cổng, vì cổng sẽ chặn trùng)
        AppUninstalledJob::dispatchSync(self::SHOP, (object) ['myshopify_domain' => self::SHOP]);

        $this->assertEquals($first, ShopProfile::where('user_id', $this->shop->id)->value('uninstalled_at'));
    }

    public function test_unknown_shop_is_ignored(): void
    {
        AppUninstalledJob::dispatchSync('ghost.myshopify.com', (object) []);

        $this->assertFalse(User::withTrashed()->find($this->shop->id)->trashed());
    }

    public function test_reinstall_clears_uninstalled_mark(): void
    {
        $this->sendUninstallWebhook()->assertOk();

        // Cài lại: package restore shop, rồi after_authenticate_job đồng bộ lại hồ sơ
        $shop = User::withTrashed()->find($this->shop->id);
        $shop->restore();

        $service = Mockery::mock(ShopProfileSyncService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('fetchShop')->andReturn([
            'id' => 'gid://shopify/Shop/1',
            'name' => 'Cửa hàng A',
            'myshopifyDomain' => self::SHOP,
            'currencyCode' => 'VND',
            'ianaTimezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $service->sync($shop);

        $this->assertNull(ShopProfile::where('user_id', $this->shop->id)->value('uninstalled_at'));
    }
}
