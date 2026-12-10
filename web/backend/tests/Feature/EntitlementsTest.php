<?php

namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\PlanLimitExceeded;
use App\Billing\PlanSource;
use App\Billing\ShopPlans;
use App\Models\PlanUsage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * BE-3: đếm lượt theo tháng + bảng phân quyền gói (Entitlements).
 */
class EntitlementsTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    private Entitlements $entitlements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
        $this->shop = $this->makeShop('shop-a.myshopify.com');
        $this->entitlements = app(Entitlements::class);
    }

    private function setPlan(Plan $plan, ?User $shop = null): void
    {
        app(ShopPlans::class)->set($shop ?? $this->shop, $plan, PlanSource::Manual);
    }

    private function setUsed(int $used, string $period = '2026-12-01'): void
    {
        PlanUsage::updateOrCreate(
            ['user_id' => $this->shop->id, 'metric' => PlanLimit::OrderEditsPerMonth->value, 'period_start' => $period],
            ['used' => $used],
        );
    }

    private function used(): int
    {
        return $this->entitlements->usage($this->shop, PlanLimit::OrderEditsPerMonth)['used'];
    }

    // ---- đếm lượt theo tháng --------------------------------------------------------------

    public function test_consume_counts_up_and_free_stops_at_50(): void
    {
        $this->setUsed(49);

        $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->assertSame(50, $this->used());

        try {
            $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);
            $this->fail('Lượt thứ 51 của gói Free phải bị chặn');
        } catch (PlanLimitExceeded $e) {
            $this->assertSame(50, $e->used);
            $this->assertSame(50, $e->max());
        }

        $this->assertSame(50, $this->used(), 'Bị chặn thì không được trừ lượt');
    }

    public function test_consume_of_several_is_all_or_nothing(): void
    {
        $this->setUsed(49);

        $this->expectException(PlanLimitExceeded::class);
        try {
            $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth, 2); // chỉ còn 1
        } finally {
            $this->assertSame(49, $this->used());
        }
    }

    public function test_new_month_starts_from_zero_and_keeps_history(): void
    {
        $this->setUsed(50);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:05', 'UTC'));
        $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);

        $this->assertSame(1, $this->used());
        $this->assertSame(50, PlanUsage::where('period_start', '2026-12-01')->value('used'), 'Tháng cũ giữ nguyên');
    }

    public function test_refund_goes_back_to_the_period_it_was_taken_from(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:59:59', 'UTC'));
        $receipt = $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:01', 'UTC'));
        $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->entitlements->refund($receipt);

        $this->assertSame(0, PlanUsage::where('period_start', '2026-12-01')->value('used'));
        $this->assertSame(1, PlanUsage::where('period_start', '2027-01-01')->value('used'));
    }

    public function test_refund_never_goes_negative(): void
    {
        $receipt = $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->entitlements->refund($receipt);
        $this->entitlements->refund($receipt);

        $this->assertSame(0, $this->used());
    }

    public function test_upgrade_takes_effect_immediately_on_same_month_usage(): void
    {
        $this->setUsed(50);
        $this->assertFalse($this->entitlements->canConsume($this->shop, PlanLimit::OrderEditsPerMonth));

        $this->setPlan(Plan::Starter);

        $this->assertTrue($this->entitlements->canConsume($this->shop, PlanLimit::OrderEditsPerMonth));
        $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->assertSame(51, $this->used());
    }

    public function test_enterprise_is_unlimited_but_still_counted(): void
    {
        $this->setPlan(Plan::Enterprise);
        $this->setUsed(100000);

        $this->entitlements->consume($this->shop, PlanLimit::OrderEditsPerMonth);

        $usage = $this->entitlements->usage($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->assertSame(100001, $usage['used']);
        $this->assertNull($usage['limit']);
        $this->assertNull($usage['remaining']);
        $this->assertFalse($usage['warning']);
    }

    public function test_usage_is_per_shop(): void
    {
        $other = $this->makeShop('shop-b.myshopify.com');
        $this->setUsed(50);

        $this->entitlements->consume($other, PlanLimit::OrderEditsPerMonth);

        $this->assertSame(1, $this->entitlements->usage($other, PlanLimit::OrderEditsPerMonth)['used']);
    }

    // ---- tóm tắt cho BE-4 ----------------------------------------------------------------

    public function test_usage_summary_warns_from_80_percent(): void
    {
        $this->setUsed(39);
        $this->assertFalse($this->entitlements->usage($this->shop, PlanLimit::OrderEditsPerMonth)['warning']);

        $this->setUsed(40);
        $usage = $this->entitlements->usage($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->assertSame(
            ['used' => 40, 'limit' => 50, 'remaining' => 10, 'percent' => 80, 'warning' => true, 'exceeded' => false],
            array_intersect_key($usage, array_flip(['used', 'limit', 'remaining', 'percent', 'warning', 'exceeded'])),
        );
        $this->assertSame('2026-12-01T00:00:00+00:00', $usage['period_start']);
        $this->assertSame('2027-01-01T00:00:00+00:00', $usage['period_end']);
    }

    // ---- trần của một lần thao tác ----------------------------------------------------------

    public function test_free_allows_10_items_per_action_but_not_11(): void
    {
        $this->entitlements->ensureWithin($this->shop, PlanLimit::MaxItemsPerAction, 10);

        $this->expectException(PlanLimitExceeded::class);
        $this->entitlements->ensureWithin($this->shop, PlanLimit::MaxItemsPerAction, 11);
    }

    public function test_paid_plans_have_no_item_cap_and_no_visible_orders_cap(): void
    {
        $this->setPlan(Plan::Starter);

        $this->entitlements->ensureWithin($this->shop, PlanLimit::MaxItemsPerAction, 500);
        $this->assertNull($this->entitlements->limit($this->shop, PlanLimit::MaxVisibleOrders));
    }

    public function test_wrong_kind_of_limit_is_a_programming_error(): void
    {
        $this->expectException(LogicException::class);
        $this->entitlements->consume($this->shop, PlanLimit::MaxItemsPerAction);
    }

    public function test_deleting_shop_deletes_its_usage(): void
    {
        $this->setUsed(5);
        $this->shop->forceDelete();

        $this->assertSame(0, PlanUsage::count());
    }
}
