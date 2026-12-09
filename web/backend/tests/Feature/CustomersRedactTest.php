<?php

namespace Tests\Feature;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Jobs\AppUninstalledJob;
use App\Jobs\Webhooks\CustomersRedactJob;
use App\Jobs\Webhooks\ShopUpdateJob;
use App\Models\GdprRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * customers/redact: xoá dữ liệu của đúng khách, đúng shop, qua mọi nguồn (kể cả failed_jobs);
 * ghi sổ gdpr_requests kèm số bản ghi đã xoá.
 */
class CustomersRedactTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->makeShop(self::SHOP);
    }

    private function payload(string $shop = self::SHOP, int $customerId = 191167): object
    {
        return json_decode(json_encode([
            'shop_id' => 1,
            'shop_domain' => $shop,
            'customer' => ['id' => $customerId, 'email' => 'john@example.com', 'phone' => '555-625-1199'],
            'orders_to_redact' => [299938, 280263],
        ]));
    }

    /** Ghi một job lỗi vào failed_jobs đúng như Laravel làm (payload chứa lệnh đã serialize). */
    private function failJob(object $job): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['data' => ['commandName' => $job::class, 'command' => serialize($job)]]),
            'exception' => 'RuntimeException: boom',
            'failed_at' => now(),
        ]);
    }

    public function test_full_webhook_flow_records_request(): void
    {
        $raw = json_encode($this->payload());
        $this->call('POST', '/webhooks/customers/redact', [], [], [], [
            'HTTP_X_SHOPIFY_TOPIC' => 'customers/redact',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $this->apiSecret, true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => 'wh-redact-1',
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertOk();

        $request = GdprRequest::firstWhere('webhook_id', 'wh-redact-1');
        $this->assertSame(GdprRequest::STATUS_COMPLETED, $request->status);
        $this->assertSame('customers/redact', $request->topic);
        $this->assertSame('191167', $request->shopify_customer_id);
        $this->assertSame(2, $request->result['orders_to_redact']);
        $this->assertArrayHasKey('queue_payloads', $request->result['deleted']);
    }

    public function test_removes_failed_jobs_holding_this_customers_data_only(): void
    {
        $this->failJob(new CustomersRedactJob(self::SHOP, $this->payload(), 'old-1'));                       // khách này, shop này → XOÁ
        $this->failJob(new CustomersRedactJob(self::SHOP, $this->payload(customerId: 555), 'old-2'));        // khách khác → giữ
        $this->failJob(new CustomersRedactJob('shop-b.myshopify.com', $this->payload('shop-b.myshopify.com'), 'old-3')); // cùng khách, shop khác → giữ
        $this->failJob(new ShopUpdateJob(self::SHOP, (object) ['myshopify_domain' => self::SHOP]));          // không có khách → giữ

        CustomersRedactJob::dispatchSync(self::SHOP, $this->payload(), 'wh-redact-2');

        $this->assertSame(3, DB::table('failed_jobs')->count());
        $this->assertSame(1, GdprRequest::firstWhere('webhook_id', 'wh-redact-2')->result['deleted']['queue_payloads']);
    }

    public function test_shop_redact_also_reaches_package_uninstall_jobs_in_failed_jobs(): void
    {
        // AppUninstalledJob kế thừa job của package (thuộc tính protected) — nguồn vẫn phải đọc được
        $this->failJob(new AppUninstalledJob(self::SHOP, (object) ['email' => 'owner@shop-a.test']));
        $this->failJob(new AppUninstalledJob('shop-b.myshopify.com', (object) []));

        $deleted = app(\App\Gdpr\Sources\QueuePayloadSource::class)->redactShop(new GdprSubject(self::SHOP));

        $this->assertSame(1, $deleted);
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_every_source_receives_the_customer_subject(): void
    {
        $seen = new \ArrayObject;
        $this->app->bind('test.spy_source', fn () => new class($seen) implements CustomerDataSource
        {
            public function __construct(private \ArrayObject $seen) {}

            public function name(): string
            {
                return 'spy';
            }

            public function exportCustomer(GdprSubject $s): array
            {
                return [];
            }

            public function redactCustomer(GdprSubject $s): int
            {
                $this->seen['subject'] = $s;

                return 4;
            }

            public function redactShop(GdprSubject $s): int
            {
                return 0;
            }
        });
        config(['gdpr.sources' => [...config('gdpr.sources'), 'test.spy_source']]);

        CustomersRedactJob::dispatchSync(self::SHOP, $this->payload(), 'wh-redact-3');

        $subject = $seen['subject'];
        $this->assertSame(self::SHOP, $subject->shopDomain);
        $this->assertSame('191167', $subject->customerId);
        $this->assertSame('john@example.com', $subject->customerEmail);
        $this->assertSame(['299938', '280263'], $subject->orderIds);
        $this->assertSame(4, GdprRequest::firstWhere('webhook_id', 'wh-redact-3')->result['deleted']['spy']);
    }
}
