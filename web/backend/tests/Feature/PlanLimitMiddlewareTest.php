<?php

namespace Tests\Feature;

use App\Billing\Plan;
use App\Billing\PlanLimit;
use App\Billing\PlanSource;
use App\Billing\ShopPlans;
use App\Models\PlanUsage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * BE-3: middleware plan.quota / plan.items + định dạng lỗi thống nhất, cho cả Admin lẫn Storefront.
 *
 * Route thử nghiệm đăng ký ngay trong test. Phần xác thực JWT đã có test riêng (SessionTokenAuthTest,
 * StorefrontSessionTokenTest) nên ở đây giả lập kết quả của nó: Admin = actingAs(shop),
 * Storefront = đặt attribute 'storefront.shop' như verify.storefront làm.
 */
class PlanLimitMiddlewareTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
        $this->shop = $this->makeShop('shop-a.myshopify.com');

        Route::post('/_test/admin/edit', fn () => ['ok' => true])->middleware('plan.quota:order_edits_per_month');
        Route::post('/_test/admin/edit-fails', fn () => response()->json(['message' => 'Shopify lỗi'], 502))
            ->middleware('plan.quota:order_edits_per_month');
        Route::post('/_test/admin/edit-throws', fn () => throw new RuntimeException('boom'))
            ->middleware('plan.quota:order_edits_per_month');
        Route::post('/_test/admin/bulk', fn () => ['ok' => true])->middleware('plan.items:line_items');
        Route::post('/_test/storefront/edit', fn () => ['ok' => true])
            ->middleware([FakeStorefrontAuth::class, 'plan.quota:order_edits_per_month', 'plan.items:line_items']);
    }

    private function setUsed(int $used): void
    {
        PlanUsage::updateOrCreate(
            ['user_id' => $this->shop->id, 'metric' => PlanLimit::OrderEditsPerMonth->value, 'period_start' => '2026-12-01'],
            ['used' => $used],
        );
    }

    private function used(): int
    {
        return (int) PlanUsage::where('user_id', $this->shop->id)->value('used');
    }

    // ---- plan.quota --------------------------------------------------------------------------

    public function test_admin_successful_request_consumes_one_edit(): void
    {
        $this->actingAs($this->shop)->postJson('/_test/admin/edit')->assertOk();

        $this->assertSame(1, $this->used());
    }

    public function test_admin_request_over_quota_gets_unified_402_error(): void
    {
        $this->setUsed(50);

        $this->actingAs($this->shop)->postJson('/_test/admin/edit')
            ->assertStatus(402)
            ->assertExactJson([
                'message' => 'Gói Free chỉ cho phép tối đa 50 lượt chỉnh sửa đơn hàng mỗi tháng. Bạn đã dùng 50/50. Nâng cấp gói để tiếp tục hoặc chờ sang kỳ mới.',
                'code' => 'plan_limit_exceeded',
                'limit' => 'order_edits_per_month',
                'plan' => ['key' => 'free', 'name' => 'Free'],
                'max' => 50,
                'requested' => 1,
                'used' => 50,
                'resets_at' => '2027-01-01T00:00:00+00:00',
                'upgrade_url' => '/billing',
            ]);

        $this->assertSame(50, $this->used());
    }

    public function test_failed_response_refunds_the_edit(): void
    {
        $this->actingAs($this->shop)->postJson('/_test/admin/edit-fails')->assertStatus(502);

        $this->assertSame(0, $this->used());
    }

    public function test_exception_in_controller_refunds_the_edit(): void
    {
        $this->actingAs($this->shop)->postJson('/_test/admin/edit-throws')->assertStatus(500);

        $this->assertSame(0, $this->used());
    }

    public function test_storefront_request_shares_the_same_monthly_quota(): void
    {
        $this->setUsed(49);

        $this->postJson('/_test/storefront/edit')->assertOk();
        $this->postJson('/_test/storefront/edit')->assertStatus(402)->assertJsonPath('code', 'plan_limit_exceeded');
        $this->actingAs($this->shop)->postJson('/_test/admin/edit')->assertStatus(402);

        $this->assertSame(50, $this->used());
    }

    public function test_upgrade_unblocks_immediately(): void
    {
        $this->setUsed(50);
        app(ShopPlans::class)->set($this->shop, Plan::Pro, PlanSource::Manual);

        $this->actingAs($this->shop)->postJson('/_test/admin/edit')->assertOk();
        $this->assertSame(51, $this->used());
    }

    // ---- plan.items --------------------------------------------------------------------------

    public function test_free_plan_blocks_more_than_10_items(): void
    {
        $this->actingAs($this->shop)->postJson('/_test/admin/bulk', ['line_items' => range(1, 10)])->assertOk();

        $this->actingAs($this->shop)->postJson('/_test/admin/bulk', ['line_items' => range(1, 11)])
            ->assertStatus(402)
            ->assertJson([
                'code' => 'plan_limit_exceeded',
                'limit' => 'max_items_per_action',
                'max' => 10,
                'requested' => 11,
            ])
            ->assertJsonMissingPath('used');
    }

    public function test_items_check_runs_on_storefront_too_and_does_not_consume_quota_when_blocked(): void
    {
        $this->postJson('/_test/storefront/edit', ['line_items' => range(1, 11)])
            ->assertStatus(402)->assertJsonPath('limit', 'max_items_per_action');

        $this->assertSame(0, $this->used(), 'Bị chặn vì items thì lượt tháng phải được hoàn');
    }

    public function test_paid_plan_has_no_item_cap(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Starter, PlanSource::Manual);

        $this->actingAs($this->shop)->postJson('/_test/admin/bulk', ['line_items' => range(1, 200)])->assertOk();
    }

    public function test_missing_items_field_is_left_to_validation(): void
    {
        $this->actingAs($this->shop)->postJson('/_test/admin/bulk', [])->assertOk();
    }
}

/** Giả lập kết quả của verify.storefront: shop lấy từ token đã được kiểm → attribute 'storefront.shop'. */
class FakeStorefrontAuth
{
    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('storefront.shop', User::where('name', 'shop-a.myshopify.com')->first());

        return $next($request);
    }
}
