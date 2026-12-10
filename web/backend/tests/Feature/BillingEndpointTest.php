<?php

namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\PlanSource;
use App\Billing\ShopPlans;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * BE-4: GET /api/billing — gọi qua đúng chuỗi xác thực thật (session token Admin).
 */
class BillingEndpointTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');
        $this->fakeShopifySubscriptions(); // mở trang billing sẽ sync gói → không gọi Shopify thật
        config(['plans.allow_manual_override' => true]); // các test dưới đặt gói bằng tay (Manual) và giữ nguyên
    }

    private function getBilling(string $shop = 'shop-a.myshopify.com')
    {
        return $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken($shop),
        ])->get('/api/billing');
    }

    private function consume(User $shop, int $times): void
    {
        $entitlements = app(Entitlements::class);
        for ($i = 0; $i < $times; $i++) {
            $entitlements->consume($shop, PlanLimit::OrderEditsPerMonth);
        }
    }

    public function test_new_shop_sees_free_plan_and_zero_usage(): void
    {
        $this->getBilling()
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'free')
            ->assertJsonPath('data.plan.name', 'Free')
            ->assertJsonPath('data.plan.limits', ['order_edits_per_month' => 50, 'max_items_per_action' => 10, 'max_visible_orders' => 50])
            ->assertJsonPath('data.plan.source', 'shopify') // mở trang billing → đã hỏi Shopify: không có subscription → Free
            ->assertJsonPath('data.plan.synced_at', fn ($v) => $v !== null)
            ->assertJsonPath('data.usage.order_edits_per_month', [
                'used' => 0,
                'limit' => 50,
                'remaining' => 50,
                'percent' => 0,
                'warning' => false,
                'exceeded' => false,
                // Không dùng travelTo ở test này: session token ký theo giờ thật, đổi giờ app là token "hết hạn".
                'period_start' => CarbonImmutable::now('UTC')->startOfMonth()->toIso8601String(),
                'period_end' => CarbonImmutable::now('UTC')->startOfMonth()->addMonth()->toIso8601String(),
            ])
            ->assertJsonPath('data.warn_at_percent', 80)
            ->assertJsonPath('data.upgrade_url', '/billing');
    }

    public function test_lists_all_four_plans_and_marks_current(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Manual);

        $plans = $this->getBilling()->assertOk()->json('data.plans');

        $this->assertSame(['free', 'starter', 'pro', 'enterprise'], array_column($plans, 'key'));
        $this->assertSame([false, false, true, false], array_column($plans, 'current'));
        $this->assertSame([50, 250, 1000, null], array_column(array_column($plans, 'limits'), 'order_edits_per_month'));
    }

    public function test_usage_and_warning_reflect_consumed_edits(): void
    {
        $this->consume($this->shop, 40);

        $this->getBilling()
            ->assertOk()
            ->assertJsonPath('data.usage.order_edits_per_month.used', 40)
            ->assertJsonPath('data.usage.order_edits_per_month.remaining', 10)
            ->assertJsonPath('data.usage.order_edits_per_month.percent', 80)
            ->assertJsonPath('data.usage.order_edits_per_month.warning', true)
            ->assertJsonPath('data.usage.order_edits_per_month.exceeded', false);
    }

    public function test_exceeded_when_quota_is_used_up(): void
    {
        $this->consume($this->shop, 50);

        $this->getBilling()
            ->assertJsonPath('data.usage.order_edits_per_month.remaining', 0)
            ->assertJsonPath('data.usage.order_edits_per_month.exceeded', true);
    }

    public function test_unlimited_plan_reports_null_limit_and_no_warning(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Enterprise, PlanSource::Manual);
        $this->consume($this->shop, 3);

        $this->getBilling()
            ->assertJsonPath('data.plan.source', 'manual')
            ->assertJsonPath('data.usage.order_edits_per_month.used', 3)
            ->assertJsonPath('data.usage.order_edits_per_month.limit', null)
            ->assertJsonPath('data.usage.order_edits_per_month.percent', null)
            ->assertJsonPath('data.usage.order_edits_per_month.warning', false);
    }

    public function test_each_shop_only_sees_its_own_billing(): void
    {
        $other = $this->makeShop('shop-b.myshopify.com');
        app(ShopPlans::class)->set($other, Plan::Starter, PlanSource::Manual);
        $this->consume($other, 7);

        $this->getBilling('shop-a.myshopify.com')
            ->assertJsonPath('data.plan.key', 'free')
            ->assertJsonPath('data.usage.order_edits_per_month.used', 0);
    }

    public function test_reading_billing_does_not_consume_quota(): void
    {
        $this->getBilling();
        $this->getBilling();

        $this->assertSame(0, app(Entitlements::class)->usage($this->shop, PlanLimit::OrderEditsPerMonth)['used']);
    }

    public function test_requires_session_token(): void
    {
        $this->getJson('/api/billing')->assertUnauthorized();
    }
}
