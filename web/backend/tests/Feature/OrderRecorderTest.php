<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Models\OrderEvent;
use App\Models\OrderSnapshot;
use App\Models\User;
use App\OrderHistory\OrderEventType;
use App\OrderHistory\OrderFetcher;
use App\OrderHistory\OrderRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-3: OrderRecorder — mốc snapshot, so thay đổi, ghi một đợt, bỏ qua webhook trùng / cũ.
 * Shopify được thay bằng fetcher giả (FakesOrderFetcher).
 */
class OrderRecorderTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');
    }

    private function record(?string $signalUpdatedAt = null): ?OrderEvent
    {
        return app(OrderRecorder::class)->record($this->shop, 5001, $signalUpdatedAt);
    }

    /** Lưu sẵn snapshot mốc = orderState() mặc định (như sau orders/create). */
    private function baseline(): void
    {
        $this->fakeOrderFetcher([$this->orderState()]);
        $this->record();
    }

    public function test_first_signal_only_stores_a_baseline_snapshot(): void
    {
        $this->baseline();

        $snapshot = OrderSnapshot::sole();
        $this->assertSame(0, OrderEvent::count());
        $this->assertSame('25.000', $snapshot->order_total);
        $this->assertSame(['name', 'email', 'note', 'shipping_address', 'line_items'], array_keys($snapshot->state));
        $this->assertArrayNotHasKey('customer', $snapshot->state); // hồ sơ khách là việc của BE-5
    }

    public function test_address_change_records_one_batch_with_before_and_after(): void
    {
        $this->baseline();
        $new = $this->orderState(['updated_at' => '2026-12-11T03:00:00Z']);
        $new['shipping_address']['address1'] = '9 Trần Phú';
        $this->fakeOrderFetcher([$new]);

        $summary = $this->record('2026-12-11T03:00:00Z');

        $this->assertSame(OrderEventType::OrderUpdated, $summary->type);
        $this->assertSame('25.000', $summary->order_total);
        $this->assertSame('0.000', $summary->delta);
        $this->assertSame('#1001', $summary->order_name);
        $this->assertSame('2026-12-11 03:00:00', $summary->occurred_at->utc()->format('Y-m-d H:i:s'));

        $child = $summary->children()->sole();
        $this->assertSame(OrderEventType::ShippingAddressChanged, $child->type);
        $this->assertSame('1 Lê Lợi', $child->before['address1']);
        $this->assertSame('9 Trần Phú', $child->after['address1']);
        $this->assertNull($child->delta);
        $this->assertSame($summary->batch_id, $child->batch_id);

        $this->assertSame('9 Trần Phú', OrderSnapshot::sole()->state['shipping_address']['address1']);
    }

    public function test_redelivered_or_older_webhook_is_skipped_without_calling_shopify(): void
    {
        $this->baseline(); // snapshot updated_at = 02:00
        $calls = $this->fakeOrderFetcher([$this->orderState(['note' => 'không được đọc tới'])]);

        $this->assertNull($this->record('2026-12-11T02:00:00Z')); // cùng thời điểm (gửi lại)
        $this->assertNull($this->record('2026-12-11T01:30:00Z')); // cũ hơn (tới sai thứ tự)

        $this->assertSame(0, $calls->count());
        $this->assertSame(0, OrderEvent::count());
    }

    public function test_change_outside_tracked_fields_records_nothing(): void
    {
        $this->baseline();
        // vd chỉ đổi trạng thái thanh toán: updated_at mới nhưng các trường theo dõi + tổng giữ nguyên
        $this->fakeOrderFetcher([$this->orderState(['updated_at' => '2026-12-11T04:00:00Z'])]);

        $this->assertNull($this->record('2026-12-11T04:00:00Z'));

        $this->assertSame(0, OrderEvent::count());
        $this->assertSame('2026-12-11 04:00:00', OrderSnapshot::sole()->source_updated_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_quantity_change_gives_delta_equal_to_added_value(): void
    {
        $this->baseline();
        $new = $this->orderState(['updated_at' => '2026-12-11T05:00:00Z', 'total' => '65.00', 'presentment_total' => '65.00']);
        $new['line_items']['11']['quantity'] = 3;
        $this->fakeOrderFetcher([$new]);

        $summary = $this->record();

        // 1 → 3 áo × 20 = +40; tổng 25 (gồm ship 5) → 65. Không ra 0, không lấy phí ship (TC2)
        $this->assertSame('65.000', $summary->order_total);
        $this->assertSame('40.000', $summary->delta);
        $this->assertSame('USD', $summary->currency);
        $this->assertSame('Áo thun (M): số lượng 1 → 3', $summary->summary);
        $this->assertSame(OrderEventType::LineItemChanged, $summary->children()->sole()->type);
    }

    public function test_total_only_change_records_a_summary_without_children(): void
    {
        $this->baseline();
        // vd sửa phí ship: không trường nào được theo dõi đổi, nhưng tổng đổi
        $this->fakeOrderFetcher([$this->orderState(['updated_at' => '2026-12-11T06:00:00Z', 'total' => '22.00'])]);

        $summary = $this->record();

        $this->assertSame('-3.000', $summary->delta);
        $this->assertSame('Tổng đơn 25 → 22', $summary->summary);
        $this->assertSame(0, $summary->children()->count());
    }

    public function test_order_not_found_records_nothing(): void
    {
        $this->fakeOrderFetcher([null]);

        $this->assertNull($this->record());
        $this->assertSame(0, OrderSnapshot::count());
    }

    public function test_webhook_jobs_run_the_recorder_end_to_end(): void
    {
        $edited = $this->orderState(['updated_at' => '2026-12-11T07:00:00Z', 'note' => 'Gói quà']);
        $this->fakeOrderFetcher([$this->orderState(), $edited]);

        OrderCreatedJob::dispatchSync('shop-a.myshopify.com', (object) ['id' => 5001, 'updated_at' => '2026-12-11T02:00:00Z']);
        OrderUpdatedJob::dispatchSync('shop-a.myshopify.com', (object) ['id' => 5001, 'updated_at' => '2026-12-11T07:00:00Z']);

        $summary = OrderEvent::whereNull('parent_id')->sole();
        $this->assertSame(OrderEventType::OrderUpdated, $summary->type);
        $this->assertSame(OrderEventType::NoteChanged, $summary->children()->sole()->type);
        $this->assertSame(['note' => 'Gói quà'], $summary->children()->sole()->after);
    }

    public function test_events_of_one_shop_never_touch_another_shops_snapshot(): void
    {
        $this->baseline();
        $other = $this->makeShop('shop-b.myshopify.com');
        $this->fakeOrderFetcher([$this->orderState(['note' => 'shop B'])]);

        app(OrderRecorder::class)->record($other, 5001); // cùng order id, khác shop → mốc riêng

        $this->assertSame(2, OrderSnapshot::count());
        $this->assertSame(0, OrderEvent::count());
    }

    public function test_fetcher_normalizes_graphql_order_node(): void
    {
        $state = app(OrderFetcher::class)->normalize([
            'id' => 'gid://shopify/Order/5001',
            'name' => '#1001',
            'updatedAt' => '2026-12-11T02:00:00Z',
            'email' => 'an@example.com',
            'note' => null,
            'shippingAddress' => ['name' => 'An', 'address1' => '1 Lê Lợi', 'city' => 'Hà Nội', 'countryCodeV2' => 'VN'],
            'currentTotalPriceSet' => [
                'shopMoney' => ['amount' => '65.0', 'currencyCode' => 'USD'],
                'presentmentMoney' => ['amount' => '1650000.0', 'currencyCode' => 'VND'],
            ],
            'customer' => ['id' => 'gid://shopify/Customer/77', 'displayName' => 'An', 'defaultEmailAddress' => ['emailAddress' => 'an@example.com']],
            'lineItems' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [
                ['id' => 'gid://shopify/LineItem/11', 'title' => 'Áo thun', 'currentQuantity' => 3,
                    'variant' => ['id' => 'gid://shopify/ProductVariant/101', 'title' => 'M'],
                    'originalUnitPriceSet' => ['shopMoney' => ['amount' => '20.0']]],
            ]],
        ]);

        $this->assertSame(5001, $state['order_id']);
        $this->assertSame(['11' => ['title' => 'Áo thun', 'variant' => 'M', 'variant_id' => 101, 'quantity' => 3, 'price' => '20.0']], $state['line_items']);
        $this->assertSame(['65.0', 'USD', '1650000.0', 'VND'], [$state['total'], $state['currency'], $state['presentment_total'], $state['presentment_currency']]);
        $this->assertSame('VN', $state['shipping_address']['country']);
        $this->assertSame(['id' => 77, 'name' => 'An', 'email' => 'an@example.com'], $state['customer']);
    }
}
