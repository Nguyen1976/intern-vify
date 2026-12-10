<?php

namespace Tests\Feature;

use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\PlanSource;
use App\Billing\ShopPlans;
use App\Models\ShopPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * BE-2: gói hiện tại của shop + nguồn gói tạm (plan:set).
 */
class ShopPlansTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    private ShopPlans $plans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        $this->plans = app(ShopPlans::class);
        config(['plans.allow_manual_override' => true]);
    }

    // ---- gói mặc định ------------------------------------------------------------------

    public function test_new_shop_defaults_to_free_with_us2_limits(): void
    {
        $plan = $this->plans->current($this->shop);

        $this->assertSame(Plan::Free, $plan);
        $this->assertSame(50, $plan->limit(PlanLimit::OrderEditsPerMonth));
        $this->assertSame(10, $plan->limit(PlanLimit::MaxItemsPerAction));
        $this->assertSame(50, $plan->limit(PlanLimit::MaxVisibleOrders));
        $this->assertSame(PlanSource::Default, $this->shop->shopPlan->source);
    }

    public function test_reading_twice_creates_a_single_row(): void
    {
        $this->plans->current($this->shop);
        $this->plans->current($this->shop);

        $this->assertSame(1, ShopPlan::where('user_id', $this->shop->id)->count());
    }

    // ---- đặt gói -------------------------------------------------------------------------

    public function test_set_changes_plan_and_source_in_place(): void
    {
        $this->plans->set($this->shop, Plan::Pro, PlanSource::Manual);

        $this->assertSame(Plan::Pro, $this->plans->current($this->shop));
        $this->assertSame(PlanSource::Manual, $this->shop->fresh()->shopPlan->source);
        $this->assertSame(1, ShopPlan::count());
    }

    /** Chỉ lưu khoá gói: đổi hạn mức trong config là shop cũ áp dụng ngay, không phải sửa DB. */
    public function test_limits_come_from_config_not_from_stored_row(): void
    {
        $this->plans->current($this->shop); // shop đã có dòng gói Free

        config(['plans.plans.free.limits.order_edits_per_month' => 100]);

        $this->assertSame(100, $this->plans->current($this->shop)->limit(PlanLimit::OrderEditsPerMonth));
    }

    public function test_plan_row_is_removed_with_the_shop(): void
    {
        $this->plans->set($this->shop, Plan::Starter, PlanSource::Manual);

        $this->shop->forceDelete(); // như shop/redact

        $this->assertSame(0, ShopPlan::count());
    }

    // ---- lệnh plan:set (nguồn gói tạm) ----------------------------------------------------

    public function test_command_sets_plan_when_manual_override_allowed(): void
    {
        $this->artisan('plan:set', ['shop' => 'shop-a', 'plan' => 'starter'])
            ->expectsOutputToContain('Free → Starter')
            ->assertSuccessful();

        $this->assertSame(Plan::Starter, $this->plans->current($this->shop));
    }

    public function test_command_refuses_to_change_plan_when_override_disabled(): void
    {
        config(['plans.allow_manual_override' => false]);

        $this->artisan('plan:set', ['shop' => self::SHOP, 'plan' => 'enterprise'])->assertFailed();

        $this->assertSame(Plan::Free, $this->plans->current($this->shop));
    }

    public function test_command_can_still_show_current_plan_when_override_disabled(): void
    {
        config(['plans.allow_manual_override' => false]);

        $this->artisan('plan:set', ['shop' => self::SHOP])
            ->expectsOutputToContain('Free')
            ->assertSuccessful();
    }

    public function test_command_rejects_unknown_plan(): void
    {
        $this->artisan('plan:set', ['shop' => self::SHOP, 'plan' => 'gold'])
            ->expectsOutputToContain('Gói không hợp lệ')
            ->assertFailed();
    }

    public function test_command_rejects_unknown_or_uninstalled_shop(): void
    {
        $this->artisan('plan:set', ['shop' => 'shop-z.myshopify.com', 'plan' => 'pro'])->assertFailed();

        $this->shop->delete(); // soft delete = đã gỡ app
        $this->artisan('plan:set', ['shop' => self::SHOP, 'plan' => 'pro'])->assertFailed();
    }

    public function test_manual_override_is_off_by_default_outside_local(): void
    {
        // Giá trị mặc định của config khi không đặt biến môi trường: chỉ bật ở local (test chạy APP_ENV=testing)
        $this->assertFalse((bool) (require config_path('plans.php'))['allow_manual_override']);
    }
}
