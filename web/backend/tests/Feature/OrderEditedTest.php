<?php

namespace Tests\Feature;

use App\Jobs\Webhooks\Orders\OrderCreatedJob;
use App\Jobs\Webhooks\Orders\OrderEditedJob;
use App\Jobs\Webhooks\Orders\OrderUpdatedJob;
use App\Models\OrderEvent;
use App\Models\User;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-4: orders/edited → đợt order_edited có người sửa; orders/updated cùng lần sửa không ghi đôi;
 * tổng tiền & chênh lệch đúng (TC2).
 */
class OrderEditedTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
    }

    /** Đơn gốc: 1 áo × 20 + ship 5 = 25 USD (updated_at 02:00). */
    private function placeOrder(): void
    {
        $this->fakeOrderFetcher([$this->orderState()]);
        OrderCreatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => '2026-12-11T02:00:00Z']);
    }

    /** State sau khi sửa: áo 1 → 3, tổng 65 (updated_at 03:00). */
    private function editedState(): array
    {
        $state = $this->orderState(['updated_at' => '2026-12-11T03:00:00Z', 'total' => '65.00', 'presentment_total' => '65.00']);
        $state['line_items']['11']['quantity'] = 3;

        return $state;
    }

    private function edited(?int $staffId = 42, ?int $appId = null): void
    {
        OrderEditedJob::dispatchSync(self::SHOP, json_decode(json_encode(
            ['order_edit' => ['id' => 9, 'order_id' => 5001, 'user_id' => $staffId, 'app_id' => $appId]],
        )));
    }

    private function updated(string $updatedAt = '2026-12-11T03:00:00Z'): void
    {
        OrderUpdatedJob::dispatchSync(self::SHOP, (object) ['id' => 5001, 'updated_at' => $updatedAt]);
    }

    private function summaries()
    {
        return OrderEvent::whereNull('parent_id')->get();
    }

    public function test_edit_handled_first_records_order_edited_with_staff_and_updated_is_skipped(): void
    {
        $this->placeOrder();
        $calls = $this->fakeOrderFetcher([$this->editedState()]);

        $this->edited(staffId: 42);
        $this->updated(); // tới sau 30s, cùng updated_at → bỏ qua, không gọi API

        $summary = $this->summaries()->sole();
        $this->assertSame(OrderEventType::OrderEdited, $summary->type);
        $this->assertSame(ActorType::Staff, $summary->actor_type);
        $this->assertSame('gid://shopify/StaffMember/42', $summary->actor_id);
        $this->assertSame('40.000', $summary->delta);
        $this->assertSame(ActorType::Staff, $summary->children()->sole()->actor_type);
        $this->assertSame(1, $calls->count());
    }

    public function test_updated_handled_first_is_relabelled_by_the_late_edited_webhook(): void
    {
        $this->placeOrder();
        // updated ghi đợt; edited hỏi lại thấy đúng state đó → diff rỗng → đổi đợt
        $this->fakeOrderFetcher([$this->editedState(), $this->editedState()]);

        $this->updated();
        $this->assertSame(OrderEventType::OrderUpdated, $this->summaries()->sole()->type);

        $this->travel(90)->seconds();
        $this->edited(staffId: 42);

        $summary = $this->summaries()->sole(); // vẫn MỘT đợt
        $this->assertSame(OrderEventType::OrderEdited, $summary->type);
        $this->assertSame('gid://shopify/StaffMember/42', $summary->actor_id);
        $this->assertSame('40.000', $summary->delta); // tiền giữ nguyên
        $this->assertTrue($summary->children->every(fn ($c) => $c->actor_type === ActorType::Staff));
    }

    public function test_relabel_only_inside_the_merge_window(): void
    {
        $this->placeOrder();
        $this->fakeOrderFetcher([$this->editedState(), $this->editedState()]);

        $this->updated();
        $this->travel(config('order-history.edited_merge_window_seconds') + 1)->seconds();
        $this->edited();

        // Quá cửa sổ: không đoán đợt cũ là của lần sửa này
        $this->assertSame(OrderEventType::OrderUpdated, $this->summaries()->sole()->type);
        $this->assertSame(ActorType::Unknown, $this->summaries()->sole()->actor_type);
    }

    public function test_edit_by_an_app_is_attributed_to_the_app(): void
    {
        $this->placeOrder();
        $this->fakeOrderFetcher([$this->editedState()]);

        $this->edited(staffId: null, appId: 555);

        $summary = $this->summaries()->sole();
        $this->assertSame(ActorType::App, $summary->actor_type);
        $this->assertSame('gid://shopify/App/555', $summary->actor_id);
    }

    public function test_tc2_adding_a_product_increases_total_in_shop_currency(): void
    {
        $this->placeOrder();
        // Thêm 2 đôi tất × 7.50; khách trả bằng VND nhưng tiền lưu theo tiền của shop (USD)
        $state = $this->orderState([
            'updated_at' => '2026-12-11T03:00:00Z',
            'total' => '40.00',
            'presentment_total' => '1000000',
            'presentment_currency' => 'VND',
        ]);
        $state['line_items']['13'] = ['title' => 'Tất', 'variant' => 'L', 'variant_id' => 301, 'quantity' => 2, 'price' => '7.50'];
        $this->fakeOrderFetcher([$state]);

        $this->edited();

        $summary = $this->summaries()->sole();
        $this->assertTrue(BigDecimal::of($summary->delta)->isGreaterThan(0));
        $this->assertSame('15.000', $summary->delta);
        $this->assertSame('40.000', $summary->order_total);
        $this->assertNotSame('5.000', $summary->order_total); // không phải phí ship
        $this->assertSame('USD', $summary->currency);
        $this->assertSame('VND', $summary->presentment_currency);
        $this->assertSame(OrderEventType::LineItemAdded, $summary->children()->sole()->type);
    }

    public function test_tc2_removing_a_product_gives_a_negative_delta(): void
    {
        $this->placeOrder();
        $state = $this->orderState(['updated_at' => '2026-12-11T03:00:00Z', 'total' => '5.00']);
        $state['line_items']['11']['quantity'] = 0; // Shopify giữ dòng bị xoá với currentQuantity 0
        $this->fakeOrderFetcher([$state]);

        $this->edited();

        $summary = $this->summaries()->sole();
        $this->assertSame('-20.000', $summary->delta);
        $this->assertSame('Xoá 1 × Áo thun (M)', $summary->summary);
    }
}
