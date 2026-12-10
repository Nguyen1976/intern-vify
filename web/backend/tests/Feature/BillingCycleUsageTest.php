<?php

namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\PlanLimitExceeded;
use App\Billing\PlanSource;
use App\Billing\ShopifyPlanSync;
use App\Billing\ShopPlans;
use App\Billing\UsageMeter;
use App\Models\PlanUsage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US2 · BE-7: gói trả phí đếm lượt theo CHU KỲ THANH TOÁN (neo theo currentPeriodEnd), Free theo tháng dương lịch.
 */
class BillingCycleUsageTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    /** Ngày gia hạn kế tiếp của subscription (giống dev store: duyệt Pro lúc 06:32:47 ngày 10/12). */
    private const RENEWS_AT = '2027-01-09T06:32:47Z';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
        $this->shop = $this->makeShop('shop-a.myshopify.com');
        config(['plans.allow_manual_override' => false, 'plans.test_charges' => true]);
    }

    private function syncPro(string $renewsAt = self::RENEWS_AT): void
    {
        $this->fakeShopifySubscriptions([[
            'id' => 'gid://shopify/AppSubscription/7', 'name' => 'Pro', 'status' => 'ACTIVE', 'currentPeriodEnd' => $renewsAt,
        ]]);
        app(ShopifyPlanSync::class)->sync($this->shop);
    }

    private function period(string $at): array
    {
        $p = app(UsageMeter::class)->period($this->shop, CarbonImmutable::parse($at, 'UTC'));

        return [$p['start']->toIso8601String(), $p['end']->toIso8601String()];
    }

    private function consume(int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(Entitlements::class)->consume($this->shop, PlanLimit::OrderEditsPerMonth);
        }
    }

    private function used(): int
    {
        return app(Entitlements::class)->usage($this->shop, PlanLimit::OrderEditsPerMonth)['used'];
    }

    // ---- kỳ đếm lượt ---------------------------------------------------------------------------

    public function test_free_plan_counts_by_calendar_month(): void
    {
        $this->assertSame(['2026-12-01T00:00:00+00:00', '2027-01-01T00:00:00+00:00'], $this->period('2026-12-20 12:00'));
    }

    public function test_sync_stores_billing_period_from_subscription(): void
    {
        $this->syncPro();

        $record = app(ShopPlans::class)->record($this->shop);
        $this->assertSame('2027-01-09 06:32:47', $record->period_end->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 06:32:47', $record->period_start->format('Y-m-d H:i:s'));
    }

    public function test_paid_plan_counts_by_billing_cycle(): void
    {
        $this->syncPro();

        $this->assertSame(['2026-12-10T06:32:47+00:00', '2027-01-09T06:32:47+00:00'], $this->period('2026-12-20 12:00'));
        $this->assertSame(['2026-12-10T06:32:47+00:00', '2027-01-09T06:32:47+00:00'], $this->period('2027-01-09 06:32:46'));
        $this->assertSame(['2027-01-09T06:32:47+00:00', '2027-02-08T06:32:47+00:00'], $this->period('2027-01-09 06:32:47'), 'Đúng mốc gia hạn thuộc kỳ MỚI');
    }

    public function test_cycle_rolls_forward_even_if_sync_is_late(): void
    {
        $this->syncPro(); // lần sync cuối biết period_end = 09/01; sau đó không sync nữa

        $this->assertSame(['2027-03-10T06:32:47+00:00', '2027-04-09T06:32:47+00:00'], $this->period('2027-03-20 00:00'));
    }

    public function test_usage_resets_at_renewal_not_at_month_start(): void
    {
        $this->syncPro();
        $this->consume(5);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:01', 'UTC')); // sang tháng mới nhưng CHƯA tới ngày gia hạn
        $this->assertSame(5, $this->used());

        $this->travelTo(CarbonImmutable::parse('2027-01-09 06:32:47', 'UTC')); // tới ngày gia hạn
        $this->assertSame(0, $this->used());
        $this->consume();
        $this->assertSame(1, PlanUsage::where('period_start', '2027-01-09')->value('used'));
        $this->assertSame(5, PlanUsage::where('period_start', '2026-12-10')->value('used'), 'Kỳ cũ giữ nguyên');
    }

    public function test_limit_error_and_billing_summary_use_billing_cycle(): void
    {
        $this->fakeShopifySubscriptions([[
            'id' => 'gid://shopify/AppSubscription/8', 'name' => 'Starter', 'status' => 'ACTIVE', 'currentPeriodEnd' => self::RENEWS_AT,
        ]]);
        app(ShopifyPlanSync::class)->sync($this->shop);
        PlanUsage::create(['user_id' => $this->shop->id, 'metric' => 'order_edits_per_month', 'period_start' => '2026-12-10', 'used' => 250]);

        $usage = app(Entitlements::class)->usage($this->shop, PlanLimit::OrderEditsPerMonth);
        $this->assertSame('2026-12-10T06:32:47+00:00', $usage['period_start']);
        $this->assertSame('2027-01-09T06:32:47+00:00', $usage['period_end']);

        try {
            $this->consume();
            $this->fail('Starter đã dùng 250/250 phải bị chặn');
        } catch (PlanLimitExceeded $e) {
            $this->assertSame('2027-01-09T06:32:47+00:00', $e->render()->getData(true)['resets_at']);
        }
    }

    public function test_downgrade_to_free_goes_back_to_calendar_month(): void
    {
        $this->syncPro();
        $this->fakeShopifySubscriptions([]);
        app(ShopifyPlanSync::class)->sync($this->shop);

        $record = app(ShopPlans::class)->record($this->shop);
        $this->assertSame(Plan::Free, $record->plan);
        $this->assertNull($record->period_end);
        $this->assertSame(['2026-12-01T00:00:00+00:00', '2027-01-01T00:00:00+00:00'], $this->period('2026-12-20 12:00'));
    }

    public function test_manual_plan_counts_by_calendar_month(): void
    {
        config(['plans.allow_manual_override' => true]);
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Manual);

        $this->assertSame(['2026-12-01T00:00:00+00:00', '2027-01-01T00:00:00+00:00'], $this->period('2026-12-20 12:00'));
    }
}
