<?php

namespace Tests\Feature;

use App\Gdpr\GdprSubject;
use App\Gdpr\Sources\QueuePayloadSource;
use App\Jobs\Webhooks\CustomersRedactJob;
use App\Models\AppSubscription;
use App\Models\GdprRequest;
use App\Models\ShopProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * shop/redact + lưới an toàn 30 ngày + canh hạn + mã hoá payload hàng đợi.
 */
class ShopRedactTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
    }

    /** Shop đã gỡ app (soft-deleted) kèm đủ loại dữ liệu. */
    private function uninstalledShop(string $domain = self::SHOP, ?\DateTimeInterface $uninstalledAt = null): User
    {
        $shop = $this->makeShop($domain);
        ShopProfile::create([
            'user_id' => $shop->id, 'shopify_shop_id' => 'gid://shopify/Shop/'.crc32($domain), 'name' => $domain,
            'email' => "owner@{$domain}", 'myshopify_domain' => $domain, 'currency_code' => 'VND', 'iana_timezone' => 'UTC',
            'uninstalled_at' => $uninstalledAt ?? now(),
        ]);
        AppSubscription::create(['user_id' => $shop->id, 'shopify_subscription_id' => 'gid://shopify/AppSubscription/'.crc32($domain), 'name' => 'Pro', 'status' => 'CANCELLED']);
        DB::table('webhook_receipts')->insert(['webhook_id' => Str::uuid(), 'topic' => 'app/uninstalled', 'shop_domain' => $domain]);

        $this->travelTo($uninstalledAt ?? now(), fn () => $shop->delete());

        return $shop;
    }

    private function sendShopRedact(string $webhookId = 'wh-sr-1')
    {
        $raw = json_encode(['shop_id' => 1, 'shop_domain' => self::SHOP]);

        return $this->call('POST', '/webhooks/shop/redact', [], [], [], [
            'HTTP_X_SHOPIFY_TOPIC' => 'shop/redact',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $this->apiSecret, true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $webhookId,
            'CONTENT_TYPE' => 'application/json',
        ], $raw);
    }

    public function test_shop_redact_hard_deletes_everything_and_keeps_evidence(): void
    {
        $shop = $this->uninstalledShop();
        $other = $this->uninstalledShop('shop-b.myshopify.com');

        $this->sendShopRedact()->assertOk();

        $this->assertNull(User::withTrashed()->find($shop->id), 'phải xoá CỨNG, không còn cả bản soft-delete');
        $this->assertSame(0, ShopProfile::where('user_id', $shop->id)->count());
        $this->assertSame(0, AppSubscription::where('user_id', $shop->id)->count());
        $this->assertSame(0, DB::table('webhook_receipts')->where('shop_domain', self::SHOP)->count());

        // shop B không bị đụng tới
        $this->assertNotNull(User::withTrashed()->find($other->id));

        // Bằng chứng: còn sổ gdpr_requests với số bản ghi đã xoá
        $request = GdprRequest::firstWhere('webhook_id', 'wh-sr-1');
        $this->assertSame(GdprRequest::STATUS_COMPLETED, $request->status);
        $this->assertSame(1, $request->result['deleted']['shop_record']);
        $this->assertSame(1, $request->result['deleted']['shop_profiles']);
    }

    public function test_installed_shop_is_never_deleted(): void
    {
        $shop = $this->makeShop(self::SHOP); // đang cài (không soft-deleted)

        $this->sendShopRedact()->assertOk();

        $this->assertNotNull(User::find($shop->id));
        $this->assertSame('shop is installed', GdprRequest::first()->result['skipped']);
    }

    public function test_purge_command_deletes_shops_uninstalled_more_than_30_days_ago(): void
    {
        $old = $this->uninstalledShop('old.myshopify.com', now()->subDays(31));
        $recent = $this->uninstalledShop('recent.myshopify.com', now()->subDays(10));
        $active = $this->makeShop('active.myshopify.com');

        $this->artisan('gdpr:purge-uninstalled')->assertSuccessful();

        $this->assertNull(User::withTrashed()->find($old->id));
        $this->assertNotNull(User::withTrashed()->find($recent->id), 'mới gỡ 10 ngày → còn chờ shop/redact');
        $this->assertNotNull(User::find($active->id));

        $request = GdprRequest::firstWhere('shop_domain', 'old.myshopify.com');
        $this->assertSame('shop/redact', $request->topic);
        $this->assertSame('gdpr:purge-uninstalled', $request->result['source']);

        // Chạy lại cùng ngày: không lỗi, không còn gì để xoá
        $this->artisan('gdpr:purge-uninstalled')->assertSuccessful();
    }

    public function test_purge_dry_run_deletes_nothing(): void
    {
        $old = $this->uninstalledShop('old.myshopify.com', now()->subDays(31));

        $this->artisan('gdpr:purge-uninstalled --dry-run')->expectsOutputToContain('old.myshopify.com')->assertSuccessful();

        $this->assertNotNull(User::withTrashed()->find($old->id));
    }

    public function test_check_overdue_fails_when_a_request_is_past_due(): void
    {
        GdprRequest::create(['webhook_id' => 'a', 'topic' => 'customers/redact', 'shop_domain' => self::SHOP, 'status' => 'failed',
            'received_at' => now()->subDays(31), 'due_at' => now()->subDay(), 'error' => 'boom']);

        $this->artisan('gdpr:check-overdue')->expectsOutputToContain('QUÁ HẠN')->assertFailed();
    }

    public function test_check_overdue_passes_when_everything_is_on_time(): void
    {
        GdprRequest::create(['webhook_id' => 'b', 'topic' => 'customers/redact', 'shop_domain' => self::SHOP, 'status' => 'completed',
            'received_at' => now()->subDays(31), 'due_at' => now()->subDay(), 'completed_at' => now()->subDays(20)]);

        $this->artisan('gdpr:check-overdue')->assertSuccessful();
    }

    public function test_queued_gdpr_payload_is_encrypted_and_still_redactable(): void
    {
        // Đẩy job thật vào queue database (không phải sync) để xem đúng payload Laravel ghi xuống bảng
        config(['queue.default' => 'database']);
        Queue::connection('database')->push(new CustomersRedactJob(self::SHOP, (object) [
            'customer' => (object) ['id' => 191167, 'email' => 'john@example.com', 'phone' => '555-625-1199'],
        ], 'wh-enc'));

        $payload = DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString('john@example.com', $payload, 'payload phải được mã hoá');
        $this->assertStringNotContainsString('555-625-1199', $payload);

        // Giả sử job lỗi hết lượt và rơi vào failed_jobs — nguồn vẫn đọc (giải mã) và xoá được
        DB::table('failed_jobs')->insert(['uuid' => Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => $payload, 'exception' => 'x', 'failed_at' => now()]);

        $deleted = app(QueuePayloadSource::class)->redactCustomer(new GdprSubject(self::SHOP, null, '191167'));

        $this->assertSame(1, $deleted);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
