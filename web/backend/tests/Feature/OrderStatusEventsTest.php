<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\Orders\FulfillmentHeldJob;
use App\Jobs\Webhooks\Orders\FulfillmentReleasedJob;
use App\Jobs\Webhooks\Orders\OrderCancelledJob;
use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Jobs\Webhooks\Orders\RefundCreatedJob;
use App\Models\OrderEvent;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-6: huỷ đơn, hoàn tiền, giữ / nhả giao hàng — mỗi thao tác đúng loại sự kiện của nó (TC1),
 * tiền theo quy tắc "delta = tổng sau − tổng trước, đơn huỷ = 0".
 */
class OrderStatusEventsTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private const FO = 'gid://shopify/FulfillmentOrder/3';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->makeShop(self::SHOP);
    }

    /** Đơn gốc 25 USD (áo 20 + ship 5), snapshot mốc lúc 02:00. */
    private function placeOrder(): void
    {
        $this->fakeOrderFetcher([$this->orderState()]);
        OrderCreatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => '2026-12-11T02:00:00Z']);
    }

    private function cancelledState(string $at = '2026-12-11T03:00:00Z'): array
    {
        return $this->orderState(['updated_at' => $at, 'cancelled_at' => $at]); // Shopify vẫn báo tổng 25
    }

    private function cancel(string $reason = 'customer'): void
    {
        OrderCancelledJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'cancel_reason' => $reason, 'updated_at' => '2026-12-11T03:00:00Z']);
    }

    private function updated(string $at = '2026-12-11T03:00:00Z'): void
    {
        OrderUpdatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => $at]);
    }

    private function summaries()
    {
        return OrderEvent::whereNull('parent_id')->orderBy('id')->get();
    }

    public function test_tc1_cancel_is_recorded_as_order_cancelled_and_never_as_order_updated(): void
    {
        $this->placeOrder();
        $calls = $this->fakeOrderFetcher([$this->cancelledState()]);

        $this->cancel();
        $this->updated(); // bắn kèm, tới sau 30s → bỏ qua

        $summary = $this->summaries()->sole();
        $this->assertSame(OrderEventType::OrderCancelled, $summary->type);
        $this->assertSame(0, OrderEvent::where('type', OrderEventType::OrderUpdated)->count());
        $this->assertSame('-25.000', $summary->delta);     // −(tổng trước khi huỷ)
        $this->assertSame('0.000', $summary->order_total);
        $this->assertSame(['reason' => 'customer'], $summary->after);
        $this->assertSame('Huỷ đơn (lý do: customer)', $summary->summary);
        $this->assertSame(1, $calls->count());
    }

    public function test_tc1_cancel_still_correct_when_orders_updated_ran_first(): void
    {
        $this->placeOrder();
        $this->fakeOrderFetcher([$this->cancelledState(), $this->cancelledState()]);

        $this->updated();   // lỡ chạy trước: thấy tổng về 0 → ghi tạm order_updated
        $this->cancel();    // tới sau → đổi đợt đó thành order_cancelled

        $summary = $this->summaries()->sole();
        $this->assertSame(OrderEventType::OrderCancelled, $summary->type);
        $this->assertSame('-25.000', $summary->delta);
        $this->assertSame(['reason' => 'customer'], $summary->after);
    }

    public function test_cancel_does_not_relabel_an_unrelated_recent_update(): void
    {
        $this->placeOrder();
        $noted = $this->orderState(['updated_at' => '2026-12-11T02:30:00Z', 'note' => 'Gọi trước khi giao']);
        $cancelled = $this->cancelledState();
        $cancelled['note'] = 'Gọi trước khi giao';
        $this->fakeOrderFetcher([$noted, $cancelled]);

        $this->updated('2026-12-11T02:30:00Z'); // đổi ghi chú (tổng vẫn 25)
        $this->cancel();

        $this->assertSame([OrderEventType::OrderUpdated, OrderEventType::OrderCancelled], $this->summaries()->pluck('type')->all());
    }

    public function test_refund_after_cancel_is_recorded_without_subtracting_twice(): void
    {
        $this->placeOrder();
        $refunded = $this->cancelledState('2026-12-11T03:05:00Z');
        $refunded['line_items']['11']['quantity'] = 0; // hoàn hàng → currentQuantity giảm
        $this->fakeOrderFetcher([$this->cancelledState(), $refunded], refunds: [77 => ['amount' => '25.00', 'currency' => 'USD']]);

        $this->cancel();
        RefundCreatedJob::dispatchSync(self::SHOP, (object) ['id' => 77, 'order_id' => 5001, 'user_id' => 42]);

        [$cancel, $refund] = $this->summaries()->all();
        $this->assertSame(OrderEventType::RefundCreated, $refund->type);
        $this->assertSame('0.000', $refund->delta); // đã trừ lúc huỷ
        $this->assertSame(['refund_id' => 77, 'amount' => '25.00', 'currency' => 'USD'], $refund->after);
        $this->assertSame(ActorType::Staff, $refund->actor_type);
        $this->assertSame('gid://shopify/StaffMember/42', $refund->actor_id);
        $this->assertStringStartsWith('Hoàn tiền 25 USD', $refund->summary);
        // Tổng các delta = tổng hiện tại (0) − tổng lúc mốc (25)
        $this->assertTrue(BigDecimal::of($cancel->delta)->plus($refund->delta)->isEqualTo('-25'));
    }

    public function test_partial_refund_lowers_the_total(): void
    {
        $this->placeOrder();
        // Đơn 2 áo (45), hoàn 1 áo → tổng 25
        $two = $this->orderState(['updated_at' => '2026-12-11T02:10:00Z', 'total' => '45.00']);
        $two['line_items']['11']['quantity'] = 2;
        $one = $this->orderState(['updated_at' => '2026-12-11T03:00:00Z', 'total' => '25.00']);
        $this->fakeOrderFetcher([$two, $one], refunds: [78 => ['amount' => '20.00', 'currency' => 'USD']]);

        $this->updated('2026-12-11T02:10:00Z');
        RefundCreatedJob::dispatchSync(self::SHOP, (object) ['id' => 78, 'order_id' => 5001]);

        $refund = $this->summaries()->last();
        $this->assertSame(OrderEventType::RefundCreated, $refund->type);
        $this->assertSame('-20.000', $refund->delta);
        $this->assertSame(OrderEventType::LineItemChanged, $refund->children()->sole()->type);
        $this->assertSame(ActorType::Unknown, $refund->actor_type);
    }

    public function test_hold_and_release_look_up_the_order_and_keep_money_unchanged(): void
    {
        $this->placeOrder();
        $this->fakeOrderFetcher(
            [$this->orderState(['updated_at' => '2026-12-11T04:00:00Z']), $this->orderState(['updated_at' => '2026-12-11T05:00:00Z'])],
            fulfillmentOrders: [self::FO => 5001],
        );

        FulfillmentHeldJob::dispatchSync(self::SHOP, json_decode(json_encode([
            'fulfillment_order' => ['id' => self::FO, 'status' => 'on_hold'],
            'created_fulfillment_hold' => ['reason' => 'incorrect_address'],
        ])));
        FulfillmentReleasedJob::dispatchSync(self::SHOP, json_decode(json_encode(['fulfillment_order' => ['id' => self::FO, 'status' => 'open']])));

        [$held, $released] = $this->summaries()->all();
        $this->assertSame(OrderEventType::FulfillmentHeld, $held->type);
        $this->assertSame(['fulfillment_order_id' => self::FO, 'reason' => 'incorrect_address'], $held->after);
        $this->assertSame('Giữ giao hàng', $held->summary);
        $this->assertSame('0.000', $held->delta);
        $this->assertSame(OrderEventType::FulfillmentReleased, $released->type);
        $this->assertSame('0.000', $released->delta);
    }

    public function test_status_event_for_an_order_without_snapshot_is_still_recorded(): void
    {
        // Đơn đặt trước khi cài app: chưa có mốc, nhưng việc huỷ vẫn phải được ghi
        $this->fakeOrderFetcher([$this->cancelledState()]);

        $this->cancel('fraud');

        $summary = $this->summaries()->sole();
        $this->assertSame(OrderEventType::OrderCancelled, $summary->type);
        $this->assertNull($summary->delta); // không biết tổng trước → không đoán
        $this->assertSame('0.000', $summary->order_total);
    }

    public function test_unknown_fulfillment_order_records_nothing(): void
    {
        $this->fakeOrderFetcher();

        FulfillmentHeldJob::dispatchSync(self::SHOP, json_decode(json_encode(['fulfillment_order' => ['id' => 'gid://shopify/FulfillmentOrder/404']])));

        $this->assertSame(0, OrderEvent::count());
    }
}
