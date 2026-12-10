<?php

namespace Tests\Feature;

use App\Shopify\ShopCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Objects\Values\PlanId;
use Osiset\ShopifyApp\Objects\Values\ShopId;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US2 · BE-8: bỏ hệ thống gói cũ của package (plans, charges, users.plan_id) —
 * "loại bỏ hoàn toàn các bảng định nghĩa tên gói trùng lặp hoặc mâu thuẫn".
 * Luồng gỡ app / cài lại vẫn chạy: xem AppUninstalledTest.
 */
class PackageBillingRemovedTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    public function test_package_plan_tables_and_column_are_gone(): void
    {
        $this->assertFalse(Schema::hasTable('plans'));
        $this->assertFalse(Schema::hasTable('charges'));
        $this->assertFalse(Schema::hasColumn('users', 'plan_id'));
    }

    public function test_only_one_plan_catalog_exists(): void
    {
        $this->assertSame(['free', 'starter', 'pro', 'enterprise'], array_keys(config('plans.plans')));
        $this->assertTrue(Schema::hasTable('shop_plans'));
    }

    public function test_package_shop_command_is_replaced(): void
    {
        $this->assertInstanceOf(ShopCommand::class, app(IShopCommand::class));
    }

    public function test_setting_a_package_plan_fails_loudly(): void
    {
        $shop = $this->makeShop();

        $this->expectException(LogicException::class);
        app(IShopCommand::class)->setToPlan(ShopId::fromNative($shop->id), PlanId::fromNative(1));
    }

    public function test_uninstall_and_reinstall_do_not_touch_removed_tables(): void
    {
        $shop = $this->makeShop();
        $command = app(IShopCommand::class);

        $this->assertTrue($command->clean(ShopId::fromNative($shop->id)));
        $this->assertTrue($command->softDelete(ShopId::fromNative($shop->id)));
        $this->assertSoftDeleted($shop);

        $this->assertTrue($command->restore(ShopId::fromNative($shop->id)));
        $this->assertNotSoftDeleted($shop);
        $this->assertSame('', $shop->fresh()->password);
    }

    public function test_package_billing_routes_are_off_and_billing_path_is_the_spa(): void
    {
        $this->assertFalse(Route::has('billing'));
        $this->assertFalse(Route::has('billing.process'));
        $this->assertFalse(Route::has('billing.usage_charge'));

        // /billing (upgrade_url) phải rơi vào route SPA, không phải BillingController của package
        $route = Route::getRoutes()->match(Request::create('/billing', 'GET'));
        $this->assertSame('{path}', $route->uri());
    }
}
