<?php

namespace Tests\Feature;

use App\Billing\Plan;
use App\Billing\PlanSource;
use App\Billing\ShopifyPlanSync;
use App\Billing\ShopPlans;
use App\Jobs\Webhooks\AppSubscriptionsUpdateJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US2 · BE-5: đồng bộ gói từ Shopify (Billing API activeSubscriptions) vào shop_plans.
 */
class ShopifyPlanSyncTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        config(['plans.allow_manual_override' => false, 'plans.accept_test_charges' => false]); // như production
    }

    private function sub(string $name, string $status = 'ACTIVE', bool $test = false, int $id = 1): array
    {
        return ['id' => "gid://shopify/AppSubscription/{$id}", 'name' => $name, 'status' => $status, 'test' => $test];
    }

    private function sync(bool $force = false)
    {
        return app(ShopifyPlanSync::class)->sync($this->shop, $force);
    }

    // ---- ánh xạ subscription → gói -------------------------------------------------------

    public function test_active_subscription_sets_matching_plan(): void
    {
        $this->fakeShopifySubscriptions([$this->sub('Starter', id: 42)]);

        $record = $this->sync();

        $this->assertSame(Plan::Starter, $record->plan);
        $this->assertSame(PlanSource::Shopify, $record->source);
        $this->assertSame('gid://shopify/AppSubscription/42', $record->shopify_subscription_id);
        $this->assertNotNull($record->synced_at);
    }

    public function test_plan_name_match_is_case_insensitive(): void
    {
        $this->fakeShopifySubscriptions([$this->sub('  pro ')]);

        $this->assertSame(Plan::Pro, $this->sync()->plan);
    }

    public function test_no_active_subscription_means_free(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Shopify, ['shopify_subscription_id' => 'gid://x/1']);
        $this->fakeShopifySubscriptions([]);

        $record = $this->sync();

        $this->assertSame(Plan::Free, $record->plan);
        $this->assertNull($record->shopify_subscription_id);
    }

    public function test_non_active_subscription_is_ignored(): void
    {
        $this->fakeShopifySubscriptions([$this->sub('Pro', 'PENDING')]);

        $this->assertSame(Plan::Free, $this->sync()->plan);
    }

    public function test_unknown_plan_name_keeps_current_plan_and_logs_error(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Starter, PlanSource::Shopify);
        $this->fakeShopifySubscriptions([$this->sub('Gold Plan')]);
        Log::spy();

        $record = $this->sync();

        $this->assertSame(Plan::Starter, $record->plan, 'Lỗi cấu hình tên gói không được hạ gói của shop');
        $this->assertNotNull($record->synced_at);
        Log::shouldHaveReceived('error')->withArgs(fn ($msg) => $msg === 'billing.unknown_shopify_plan')->once();
    }

    // ---- charge thử --------------------------------------------------------------------------

    public function test_test_charge_does_not_unlock_paid_plan_in_production(): void
    {
        $this->fakeShopifySubscriptions([$this->sub('Enterprise', test: true)]);

        $this->assertSame(Plan::Free, $this->sync()->plan);
    }

    public function test_test_charge_counts_when_accepted_in_dev(): void
    {
        config(['plans.accept_test_charges' => true]);
        $this->fakeShopifySubscriptions([$this->sub('Enterprise', test: true)]);

        $this->assertSame(Plan::Enterprise, $this->sync()->plan);
    }

    // ---- gói đặt tay (plan:set) -------------------------------------------------------------

    public function test_manual_plan_is_kept_in_local_until_forced(): void
    {
        config(['plans.allow_manual_override' => true]);
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Manual);
        $calls = $this->fakeShopifySubscriptions([$this->sub('Starter')]);

        $this->assertSame(Plan::Pro, $this->sync()->plan);
        $this->assertCount(0, $calls, 'Đang giữ gói đặt tay thì không cần hỏi Shopify');

        $record = $this->sync(force: true);
        $this->assertSame(Plan::Starter, $record->plan);
        $this->assertSame(PlanSource::Shopify, $record->source);
    }

    public function test_manual_plan_is_overwritten_when_override_is_disabled(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Enterprise, PlanSource::Manual);
        $this->fakeShopifySubscriptions([]);

        $this->assertSame(Plan::Free, $this->sync()->plan);
    }

    // ---- khi nào hỏi lại -----------------------------------------------------------------------

    public function test_sync_if_stale_only_calls_shopify_after_max_age(): void
    {
        $calls = $this->fakeShopifySubscriptions([$this->sub('Starter')]);
        $sync = app(ShopifyPlanSync::class);

        $sync->syncIfStale($this->shop);
        $sync->syncIfStale($this->shop);
        $this->assertCount(1, $calls);

        $this->travel(config('plans.sync_max_age') + 1)->seconds();
        $sync->syncIfStale($this->shop);
        $this->assertCount(2, $calls);
    }

    // ---- kích hoạt từ webhook ------------------------------------------------------------------

    private function webhook(): void
    {
        AppSubscriptionsUpdateJob::dispatchSync(self::SHOP, json_decode(json_encode([
            'app_subscription' => [
                'admin_graphql_api_id' => 'gid://shopify/AppSubscription/7',
                'name' => 'Pro',
                'status' => 'ACTIVE',
                'admin_graphql_api_shop_id' => 'gid://shopify/Shop/1',
                'created_at' => '2026-12-10T09:00:00+07:00',
                'updated_at' => '2026-12-10T09:01:00+07:00',
                'currency' => 'USD',
            ],
        ])));
    }

    public function test_subscription_webhook_upgrades_plan_immediately(): void
    {
        $this->fakeShopifySubscriptions([$this->sub('Pro', id: 7)]);

        $this->webhook();

        $this->assertSame(Plan::Pro, app(ShopPlans::class)->current($this->shop));
    }

    public function test_webhook_for_uninstalled_shop_does_not_call_shopify(): void
    {
        $calls = $this->fakeShopifySubscriptions([$this->sub('Pro')]);
        $this->shop->delete();

        $this->webhook();

        $this->assertCount(0, $calls);
    }

    // ---- lệnh & trang billing ----------------------------------------------------------------

    public function test_plan_sync_command_forces_shopify_plan(): void
    {
        config(['plans.allow_manual_override' => true]);
        app(ShopPlans::class)->set($this->shop, Plan::Enterprise, PlanSource::Manual);
        $this->fakeShopifySubscriptions([$this->sub('Starter')]);

        $this->artisan('plan:sync', ['shop' => 'shop-a'])
            ->expectsOutputToContain('Starter (nguồn: shopify)')
            ->assertSuccessful();
    }

    public function test_billing_page_still_works_when_shopify_fails(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Shopify);
        $sync = \Mockery::mock(ShopifyPlanSync::class);
        $sync->shouldReceive('syncIfStale')->andThrow(new RuntimeException('Shopify down'));
        $this->app->instance(ShopifyPlanSync::class, $sync);

        $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->sessionToken(self::SHOP)])
            ->get('/api/billing')
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'pro');
    }
}
