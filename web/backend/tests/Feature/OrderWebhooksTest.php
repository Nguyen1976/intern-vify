<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\Orders\FulfillmentHeldJob;
use App\Jobs\Webhooks\Orders\FulfillmentReleasedJob;
use App\Jobs\Webhooks\Orders\OrderCancelledJob;
use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderEditedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Jobs\Webhooks\Orders\RefundCreatedJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-2: 7 webhook đơn hàng đi qua cổng webhook → đúng job; orders/updated chạy trễ 30s;
 * job rút đúng id đơn từ từng kiểu payload (chưa xử lý nghiệp vụ — BE-3 → BE-6).
 */
class OrderWebhooksTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
    }

    /** Payload rút gọn theo đúng hình dạng Shopify gửi cho từng topic. */
    public static function topics(): array
    {
        $order = ['id' => 5001, 'name' => '#1001', 'updated_at' => '2026-12-11T09:00:00+07:00'];

        return [
            'orders/create' => ['orders/create', OrderCreatedJob::class, $order, ['order_id' => 5001]],
            'orders/updated' => ['orders/updated', OrderUpdatedJob::class, $order, ['order_id' => 5001, 'updated_at' => $order['updated_at']]],
            'orders/edited' => ['orders/edited', OrderEditedJob::class,
                ['order_edit' => ['id' => 9, 'order_id' => 5001, 'user_id' => 42, 'app_id' => null]],
                ['order_id' => 5001, 'staff_id' => 42, 'app_id' => null]],
            'orders/cancelled' => ['orders/cancelled', OrderCancelledJob::class, $order + ['cancel_reason' => 'customer'],
                ['order_id' => 5001, 'cancel_reason' => 'customer']],
            'refunds/create' => ['refunds/create', RefundCreatedJob::class, ['id' => 77, 'order_id' => 5001],
                ['order_id' => 5001, 'refund_id' => 77]],
            'placed_on_hold' => ['fulfillment_orders/placed_on_hold', FulfillmentHeldJob::class,
                ['fulfillment_order' => ['id' => 'gid://shopify/FulfillmentOrder/3', 'status' => 'ON_HOLD']],
                ['order_id' => null, 'fulfillment_order_id' => 'gid://shopify/FulfillmentOrder/3']],
            'hold_released' => ['fulfillment_orders/hold_released', FulfillmentReleasedJob::class,
                ['fulfillment_order' => ['id' => 'gid://shopify/FulfillmentOrder/3', 'status' => 'OPEN']],
                ['order_id' => null, 'fulfillment_order_id' => 'gid://shopify/FulfillmentOrder/3']],
        ];
    }

    private function sendWebhook(string $topic, array $body, string $webhookId = 'wh-o-1')
    {
        $raw = json_encode($body);
        $server = [
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $this->apiSecret, true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $webhookId,
            'CONTENT_TYPE' => 'application/json',
        ];

        return $this->call('POST', "/webhooks/{$topic}", [], [], [], $server, $raw);
    }

    #[DataProvider('topics')]
    public function test_topic_is_accepted_and_queues_its_job(string $topic, string $job, array $body): void
    {
        Queue::fake();

        $this->sendWebhook($topic, $body)->assertOk();
        // Shopify gửi lại cùng webhook id → không xếp job lần 2 (chống trùng của US3 áp dụng luôn)
        $this->sendWebhook($topic, $body)->assertOk();

        Queue::assertPushed($job, 1);
        $this->assertDatabaseHas('webhook_receipts', ['webhook_id' => 'wh-o-1', 'topic' => $topic]);
    }

    public function test_orders_updated_is_delayed_but_orders_edited_is_not(): void
    {
        Queue::fake();
        config(['order-history.updated_delay_seconds' => 30]);

        $this->sendWebhook('orders/updated', ['id' => 5001], 'wh-u');
        $this->sendWebhook('orders/edited', ['order_edit' => ['order_id' => 5001]], 'wh-e');

        Queue::assertPushed(OrderUpdatedJob::class, fn (OrderUpdatedJob $j) => $j->delay === 30);
        Queue::assertPushed(OrderEditedJob::class, fn (OrderEditedJob $j) => $j->delay === null);
    }

    #[DataProvider('topics')]
    public function test_job_extracts_only_identifiers_from_the_payload(string $topic, string $job, array $body, array $expected): void
    {
        $this->makeShop(self::SHOP);
        $this->fakeOrderFetcher(); // orders/create + updated gọi OrderRecorder (BE-3) → không gọi Shopify thật
        Log::spy();

        $job::dispatchSync(self::SHOP, json_decode(json_encode($body)));

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) use ($expected) {
            if ($message !== 'order_history.signal') {
                return false;
            }
            foreach ($expected as $key => $value) {
                if (! array_key_exists($key, $context) || $context[$key] !== $value) {
                    return false;
                }
            }

            return ! array_key_exists('email', $context) && ! array_key_exists('customer', $context);
        })->once();
    }

    public function test_job_for_a_shop_that_is_not_installed_is_ignored(): void
    {
        Log::spy();

        OrderUpdatedJob::dispatchSync('ghost.myshopify.com', (object) ['id' => 5001]);

        Log::shouldHaveReceived('info')->with('order_history.signal.ignored', \Mockery::type('array'))->once();
        Log::shouldNotHaveReceived('warning');
    }
}
