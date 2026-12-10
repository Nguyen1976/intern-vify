<?php

namespace Tests\Unit;

use App\Billing\Plan;
use App\Billing\PlanLimit;
use RuntimeException;
use Tests\TestCase;

/**
 * BE-1: bảng gói duy nhất. Khoá đúng hạn mức US2 yêu cầu và giữ config ↔ enum luôn khớp nhau.
 */
class PlanTest extends TestCase
{
    /** Đúng con số trong đặc tả US2 — đổi hạn mức là phải đổi test này (cố ý). */
    public function test_limits_match_us2_specification(): void
    {
        $expected = [
            'free' => ['order_edits_per_month' => 50, 'max_items_per_action' => 10, 'max_visible_orders' => 50],
            'starter' => ['order_edits_per_month' => 250, 'max_items_per_action' => null, 'max_visible_orders' => null],
            'pro' => ['order_edits_per_month' => 1000, 'max_items_per_action' => null, 'max_visible_orders' => null],
            'enterprise' => ['order_edits_per_month' => null, 'max_items_per_action' => null, 'max_visible_orders' => null],
        ];

        foreach (Plan::cases() as $plan) {
            $this->assertSame($expected[$plan->value], $plan->toArray()['limits'], "Sai hạn mức gói {$plan->value}");
        }
    }

    public function test_default_plan_is_free(): void
    {
        $this->assertSame(Plan::Free, Plan::default());
    }

    public function test_config_and_enum_define_exactly_the_same_plans(): void
    {
        $this->assertEqualsCanonicalizing(
            array_map(fn (Plan $p) => $p->value, Plan::cases()),
            array_keys(config('plans.plans')),
            'Mỗi gói trong config phải có case trong enum Plan và ngược lại',
        );
    }

    public function test_every_plan_declares_every_limit_with_valid_value(): void
    {
        foreach (config('plans.plans') as $key => $plan) {
            $this->assertEqualsCanonicalizing(
                array_map(fn (PlanLimit $l) => $l->value, PlanLimit::cases()),
                array_keys($plan['limits']),
                "Gói {$key} phải khai báo đủ và chỉ đúng các hạn mức của PlanLimit",
            );

            foreach ($plan['limits'] as $name => $value) {
                $this->assertTrue($value === null || (is_int($value) && $value > 0), "{$key}.{$name} phải là số nguyên dương hoặc null");
            }
        }
    }

    public function test_allows_respects_limits_and_unlimited(): void
    {
        $this->assertTrue(Plan::Free->allows(PlanLimit::MaxItemsPerAction, 10));
        $this->assertFalse(Plan::Free->allows(PlanLimit::MaxItemsPerAction, 11));
        $this->assertTrue(Plan::Starter->allows(PlanLimit::MaxItemsPerAction, 500));
        $this->assertTrue(Plan::Enterprise->isUnlimited(PlanLimit::OrderEditsPerMonth));
        $this->assertFalse(Plan::Pro->isUnlimited(PlanLimit::OrderEditsPerMonth));
    }

    public function test_missing_limit_in_config_is_an_error_not_unlimited(): void
    {
        config(['plans.plans.free.limits' => ['order_edits_per_month' => 50]]);

        $this->expectException(RuntimeException::class);

        Plan::Free->limit(PlanLimit::MaxItemsPerAction);
    }

    public function test_maps_shopify_plan_name_case_insensitively(): void
    {
        $this->assertSame(Plan::Pro, Plan::fromShopifyPlanName(' pro '));
        $this->assertSame(Plan::Enterprise, Plan::fromShopifyPlanName('Enterprise'));
        $this->assertNull(Plan::fromShopifyPlanName('Gold'));
    }
}
