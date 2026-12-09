<?php

namespace Tests\Feature;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Models\AppSubscription;
use App\Models\ShopProfile;
use App\Models\User;
use App\Support\ShopCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * Bản đồ dữ liệu GDPR: mọi bảng đều được khai báo; mọi nguồn hợp lệ;
 * redactShop qua tất cả nguồn xoá sạch dữ liệu của MỘT shop mà không đụng shop khác.
 */
class GdprDataMapTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    public function test_every_database_table_is_declared_in_gdpr_data_map(): void
    {
        $tables = array_column(Schema::getTables(), 'name');
        $declared = array_keys(config('gdpr.tables'));

        $missing = array_diff($tables, $declared);
        $this->assertSame([], array_values($missing),
            'Bảng mới chưa khai báo trong config/gdpr.php → tables: '.implode(', ', $missing)
            .'. Bảng có dữ liệu cá nhân không? Nguồn nào xuất/xoá nó?');
    }

    public function test_declared_handlers_exist(): void
    {
        $sourceNames = array_map(fn (CustomerDataSource $s) => $s->name(), app(DataSourceRegistry::class)->all());
        $pending = ['queue_payloads']; // nguồn sẽ thêm ở bước 11

        foreach (config('gdpr.tables') as $table => $handler) {
            if ($handler !== null) {
                $this->assertContains($handler, [...$sourceNames, ...$pending], "Bảng {$table} trỏ tới nguồn không tồn tại: {$handler}");
            }
        }
    }

    public function test_redact_shop_across_all_sources_removes_only_that_shop(): void
    {
        [$a, $b] = [$this->seedShop('shop-a.myshopify.com', 1), $this->seedShop('shop-b.myshopify.com', 2)];

        $subject = new GdprSubject('shop-a.myshopify.com', $a->id);
        $result = [];
        foreach (app(DataSourceRegistry::class)->all() as $source) {
            $result[$source->name()] = $source->redactShop($subject);
        }

        // shop A: sạch hoàn toàn (kể cả bản ghi shop — xoá cứng, không soft delete)
        $this->assertNull(User::withTrashed()->find($a->id));
        $this->assertSame(0, ShopProfile::where('user_id', $a->id)->count());
        $this->assertSame(0, AppSubscription::where('user_id', $a->id)->count());
        $this->assertSame(0, DB::table('webhook_receipts')->where('shop_domain', 'shop-a.myshopify.com')->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $a->id)->count());
        $this->assertNull(ShopCache::get('shop-a.myshopify.com', 'products:first'));
        $this->assertSame(1, $result['shop_record']);

        // shop B: còn nguyên
        $this->assertNotNull(User::withTrashed()->find($b->id));
        $this->assertSame(1, ShopProfile::where('user_id', $b->id)->count());
        $this->assertSame(1, AppSubscription::where('user_id', $b->id)->count());
        $this->assertSame(['x'], ShopCache::get('shop-b.myshopify.com', 'products:first'));

        // Chạy lại lần 2 (job retry) không lỗi
        foreach (app(DataSourceRegistry::class)->all() as $source) {
            $source->redactShop($subject);
        }
    }

    private function seedShop(string $domain, int $n): User
    {
        $shop = $this->makeShop($domain);
        $shop->delete(); // shop/redact tới khi shop đã gỡ app (soft-deleted)

        ShopProfile::create([
            'user_id' => $shop->id, 'shopify_shop_id' => "gid://shopify/Shop/{$n}", 'name' => $domain,
            'myshopify_domain' => $domain, 'currency_code' => 'VND', 'iana_timezone' => 'UTC',
            'billing_address' => ['address1' => '1 Đường A'],
        ]);
        AppSubscription::create([
            'user_id' => $shop->id, 'shopify_subscription_id' => "gid://shopify/AppSubscription/{$n}",
            'name' => 'Pro', 'status' => 'CANCELLED',
        ]);
        DB::table('webhook_receipts')->insert(['webhook_id' => "wh-{$n}", 'topic' => 'app/uninstalled', 'shop_domain' => $domain]);
        DB::table('sessions')->insert(['id' => "s-{$n}", 'user_id' => $shop->id, 'payload' => '', 'last_activity' => time()]);
        ShopCache::put($domain, 'products:first', ['x'], 600);

        return $shop;
    }
}
