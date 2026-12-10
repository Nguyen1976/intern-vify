<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\AppSubscriptionsUpdateJob;
use App\Models\AppSubscription;
use App\Models\ShopProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * app_subscriptions/update: lưu trạng thái gói từ payload; chặn sai shop (id trong body đã ký)
 * và chặn webhook cũ tới sau (updated_at).
 */
class AppSubscriptionsUpdateTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private const SHOP_GID = 'gid://shopify/Shop/1';

    private const SUB_GID = 'gid://shopify/AppSubscription/99';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        $this->fakeShopifySubscriptions(); // BE-5: job sync gói sau khi lưu → không gọi Shopify thật
        ShopProfile::create([
            'user_id' => $this->shop->id,
            'shopify_shop_id' => self::SHOP_GID,
            'name' => 'Cửa hàng A',
            'myshopify_domain' => self::SHOP,
            'currency_code' => 'VND',
            'iana_timezone' => 'Asia/Ho_Chi_Minh',
        ]);
    }

    /** Payload đúng dạng Shopify gửi. */
    private function send(string $status, string $updatedAt, string $shopGid = self::SHOP_GID): void
    {
        AppSubscriptionsUpdateJob::dispatchSync(self::SHOP, json_decode(json_encode([
            'app_subscription' => [
                'admin_graphql_api_id' => self::SUB_GID,
                'name' => 'Gói Pro',
                'status' => $status,
                'admin_graphql_api_shop_id' => $shopGid,
                'created_at' => '2026-12-01T10:00:00+07:00',
                'updated_at' => $updatedAt,
                'currency' => 'USD',
                'capped_amount' => '20.0',
            ],
        ])));
    }

    public function test_stores_subscription_status(): void
    {
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00');

        $sub = AppSubscription::firstWhere('shopify_subscription_id', self::SUB_GID);
        $this->assertSame($this->shop->id, $sub->user_id);
        $this->assertSame('ACTIVE', $sub->status);
        $this->assertTrue($sub->isActive());
        $this->assertSame('20.00', $sub->capped_amount);
    }

    public function test_newer_event_updates_existing_row(): void
    {
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00');
        $this->send('CANCELLED', '2026-12-09T11:00:00+07:00');

        $this->assertSame(1, AppSubscription::count());
        $this->assertSame('CANCELLED', AppSubscription::first()->status);
    }

    public function test_older_event_arriving_late_is_ignored(): void
    {
        // CANCELLED (11:00) tới trước, ACTIVE (10:00, bị Shopify retry) tới sau → giữ CANCELLED
        $this->send('CANCELLED', '2026-12-09T11:00:00+07:00');
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00');

        $this->assertSame('CANCELLED', AppSubscription::first()->status);
    }

    public function test_ordering_compares_real_instants_across_timezones(): void
    {
        // 10:00+07:00 = 03:00 UTC  <  05:00+00:00 → bản UTC là MỚI HƠN dù "10 > 5"
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00');
        $this->send('FROZEN', '2026-12-09T05:00:00+00:00');

        $sub = AppSubscription::first();
        $this->assertSame('FROZEN', $sub->status);
        $this->assertSame('2026-12-09 05:00:00', $sub->shopify_updated_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_subscription_of_another_shop_is_rejected(): void
    {
        // Header nói shop A nhưng body (đã ký) là của shop khác
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00', shopGid: 'gid://shopify/Shop/777');

        $this->assertSame(0, AppSubscription::count());
    }

    public function test_cancellation_after_uninstall_is_still_recorded(): void
    {
        $this->send('ACTIVE', '2026-12-09T10:00:00+07:00');
        $this->shop->delete(); // app/uninstalled đã soft-delete shop

        $this->send('CANCELLED', '2026-12-09T11:00:00+07:00');

        $this->assertSame('CANCELLED', AppSubscription::first()->status);
    }

    public function test_malformed_payload_is_ignored_without_error(): void
    {
        AppSubscriptionsUpdateJob::dispatchSync(self::SHOP, (object) ['unexpected' => true]);

        $this->assertSame(0, AppSubscription::count());
    }
}
