<?php

namespace Tests\Feature;

use App\Jobs\SyncOrderHistoryToShopifyJob;
use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Models\OrderEvent;
use App\Models\OrderHistorySetting;
use App\Models\User;
use App\OrderHistory\AdminGraph;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderHistoryMetafield;
use App\OrderHistory\OrderHistorySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-8: cài đặt "ghi tóm tắt lên Shopify", metafield definition, job metafieldsSet, không vòng lặp.
 */
class OrderHistorySyncTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    /** @var \ArrayObject<int, array{query: string, variables: array}> các lần gọi GraphQL của phần metafield */
    private \ArrayObject $graphCalls;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        $this->fakeAdminGraph();
    }

    /** AdminGraph giả: ghi lại mutation, trả kết quả theo $responses (mặc định: thành công, không userErrors). */
    private function fakeAdminGraph(array $responses = []): void
    {
        $this->graphCalls = $calls = new \ArrayObject;
        $this->app->instance(AdminGraph::class, new class($calls, $responses) extends AdminGraph
        {
            public function __construct(private \ArrayObject $calls, private array $responses) {}

            public function query(User $shop, string $query, array $variables = []): array
            {
                $this->calls->append(['query' => $query, 'variables' => $variables]);
                foreach ($this->responses as $needle => $data) {
                    if (str_contains($query, $needle)) {
                        return $data;
                    }
                }

                return [];
            }
        });
    }

    private function api(string $method, array $body = [])
    {
        return $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken(self::SHOP),
        ])->json($method, '/api/settings/order-history', $body);
    }

    private function mutations(string $name): array
    {
        return array_values(array_filter($this->graphCalls->getArrayCopy(), fn ($c) => str_contains($c['query'], $name)));
    }

    private function enable(): void
    {
        app(OrderHistorySettings::class)->setSync($this->shop, true);
    }

    /** Snapshot mốc + một lần đổi ghi chú qua orders/updated. */
    private function noteChange(): void
    {
        $this->fakeOrderFetcher([$this->orderState(), $this->orderState(['updated_at' => '2026-12-11T03:00:00Z', 'note' => 'Gói quà'])]);
        OrderCreatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => '2026-12-11T02:00:00Z']);
        OrderUpdatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => '2026-12-11T03:00:00Z']);
    }

    public function test_settings_default_to_off_and_report_retention(): void
    {
        $this->api('GET')->assertOk()->assertExactJson(['data' => ['sync_to_shopify' => false, 'retention_days' => 90]]);
        $this->assertSame(0, OrderHistorySetting::count()); // đọc không ghi DB
    }

    public function test_enabling_saves_and_creates_the_definition_once(): void
    {
        $this->api('PUT', ['sync_to_shopify' => true])->assertOk()->assertJsonPath('data.sync_to_shopify', true);
        $this->api('PUT', ['sync_to_shopify' => false])->assertOk();
        $this->api('PUT', ['sync_to_shopify' => true])->assertOk();

        $definitions = $this->mutations('metafieldDefinitionCreate');
        $this->assertCount(1, $definitions);
        $def = $definitions[0]['variables']['definition'];
        $this->assertSame(['$app:order_history', 'log', 'json', 'ORDER', ['admin' => 'MERCHANT_READ']],
            [$def['namespace'], $def['key'], $def['type'], $def['ownerType'], $def['access']]);
        $this->assertNotNull(OrderHistorySetting::sole()->metafield_definition_at);
    }

    public function test_wrong_type_is_rejected_with_422(): void
    {
        $this->api('PUT', ['sync_to_shopify' => 'yes'])->assertStatus(422)->assertJsonValidationErrors('sync_to_shopify');
        $this->api('PUT', [])->assertStatus(422);
    }

    public function test_shopify_failure_on_enable_still_saves_setting_and_job_retries_the_definition(): void
    {
        $this->fakeAdminGraph(['metafieldDefinitionCreate' => ['metafieldDefinitionCreate' => [
            'userErrors' => [['message' => 'Lỗi tạm', 'code' => 'INTERNAL']],
        ]]]);
        Log::spy();

        $this->api('PUT', ['sync_to_shopify' => true])->assertOk();
        $this->assertNull(OrderHistorySetting::sole()->metafield_definition_at);

        $this->fakeAdminGraph(); // Shopify ổn lại
        (new SyncOrderHistoryToShopifyJob($this->shop->id, 5001))->handle(app(OrderHistorySettings::class), app(OrderHistoryMetafield::class));

        $this->assertCount(1, $this->mutations('metafieldDefinitionCreate'));
        $this->assertNotNull(OrderHistorySetting::sole()->metafield_definition_at);
    }

    public function test_no_job_when_sync_is_off(): void
    {
        Queue::fake([SyncOrderHistoryToShopifyJob::class]);

        $this->noteChange();

        $this->assertSame(1, OrderEvent::whereNull('parent_id')->count());
        Queue::assertNotPushed(SyncOrderHistoryToShopifyJob::class);
    }

    public function test_job_is_queued_after_a_batch_when_sync_is_on(): void
    {
        $this->enable();
        Queue::fake([SyncOrderHistoryToShopifyJob::class]);

        $this->noteChange();

        Queue::assertPushed(SyncOrderHistoryToShopifyJob::class, fn ($job) => $job->shopId === $this->shop->id && $job->orderId === 5001);
    }

    public function test_job_writes_latest_20_batches_without_customer_data(): void
    {
        $this->enable();
        foreach (range(1, 22) as $i) {
            OrderEvent::create([
                'user_id' => $this->shop->id, 'batch_id' => (string) Str::uuid(), 'order_id' => 5001,
                'type' => OrderEventType::OrderUpdated, 'summary' => "Thay đổi {$i}", 'delta' => '1.00', 'currency' => 'USD',
                'occurred_at' => now()->subMinutes(30 - $i),
                'before' => ['email' => 'an@example.com'], // before/after KHÔNG được đưa lên Shopify
            ]);
        }

        (new SyncOrderHistoryToShopifyJob($this->shop->id, 5001))->handle(app(OrderHistorySettings::class), app(OrderHistoryMetafield::class));

        $input = $this->mutations('metafieldsSet')[0]['variables']['metafields'][0];
        $this->assertSame(['gid://shopify/Order/5001', '$app:order_history', 'log', 'json'],
            [$input['ownerId'], $input['namespace'], $input['key'], $input['type']]);

        $value = json_decode($input['value'], true);
        $this->assertCount(20, $value['entries']);
        $this->assertSame('Thay đổi 22', $value['entries'][0]['summary']); // mới nhất trước
        $this->assertSame(['at', 'type', 'label', 'summary', 'delta', 'currency', 'actor'], array_keys($value['entries'][0]));
        $this->assertStringNotContainsString('@', $input['value']);
    }

    public function test_job_does_nothing_if_sync_was_turned_off_meanwhile(): void
    {
        (new SyncOrderHistoryToShopifyJob($this->shop->id, 5001))->handle(app(OrderHistorySettings::class), app(OrderHistoryMetafield::class));

        $this->assertSame([], $this->graphCalls->getArrayCopy());
    }

    public function test_user_errors_are_logged_not_thrown(): void
    {
        $this->enable();
        $this->fakeAdminGraph(['metafieldsSet' => ['metafieldsSet' => [
            'userErrors' => [['field' => ['metafields', '0', 'ownerId'], 'message' => 'Owner does not exist.', 'code' => 'INVALID_VALUE']],
        ]]]);
        Log::spy();

        (new SyncOrderHistoryToShopifyJob($this->shop->id, 5001))->handle(app(OrderHistorySettings::class), app(OrderHistoryMetafield::class));

        Log::shouldHaveReceived('warning')->with('order_history.metafield_rejected', \Mockery::type('array'))->once();
    }

    public function test_writing_the_metafield_does_not_create_new_events(): void
    {
        $this->enable();
        $this->noteChange(); // 1 đợt + job (queue sync) ghi metafield
        $this->assertCount(1, $this->mutations('metafieldsSet'));

        // metafieldsSet làm Shopify bắn orders/updated: trạng thái đơn (trừ metafield) không đổi
        $this->fakeOrderFetcher([$this->orderState(['updated_at' => '2026-12-11T03:05:00Z', 'note' => 'Gói quà'])]);
        OrderUpdatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => '2026-12-11T03:05:00Z']);

        $this->assertSame(1, OrderEvent::whereNull('parent_id')->count());
        $this->assertCount(1, $this->mutations('metafieldsSet')); // không ghi lại → không vòng lặp
    }

    public function test_requires_session_token(): void
    {
        $this->getJson('/api/settings/order-history')->assertUnauthorized();
        $this->putJson('/api/settings/order-history', ['sync_to_shopify' => true])->assertUnauthorized();
    }
}
