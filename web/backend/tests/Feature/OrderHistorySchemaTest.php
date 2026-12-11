<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\OrderSnapshot;
use App\Models\User;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-1: danh mục loại sự kiện + bảng order_events / order_snapshots / customers.
 */
class OrderHistorySchemaTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');
    }

    /** @param array<string, mixed> $overrides */
    private function event(array $overrides = []): OrderEvent
    {
        return OrderEvent::create($overrides + [
            'user_id' => $this->shop->id,
            'batch_id' => (string) Str::uuid(),
            'order_id' => 5001,
            'order_name' => '#1001',
            'type' => OrderEventType::OrderEdited,
            'order_total' => '60.00',
            'delta' => '40.00',
            'currency' => 'USD',
            'occurred_at' => now(),
        ]);
    }

    public function test_enum_has_exactly_the_13_agreed_types_each_with_a_label(): void
    {
        $this->assertSame([
            'order_edited', 'order_updated', 'order_cancelled', 'refund_created',
            'fulfillment_held', 'fulfillment_released',
            'line_item_added', 'line_item_removed', 'line_item_changed', 'variant_changed',
            'shipping_address_changed', 'email_changed', 'note_changed',
        ], OrderEventType::values());

        foreach (OrderEventType::cases() as $type) {
            $this->assertNotSame('', $type->label());
        }
        $this->assertTrue(OrderEventType::OrderCancelled->isSummary());
        $this->assertFalse(OrderEventType::LineItemChanged->isSummary());
    }

    public function test_batch_of_summary_and_detail_events_round_trips_with_casts(): void
    {
        $summary = $this->event();
        $summary->children()->create([
            'user_id' => $this->shop->id,
            'batch_id' => $summary->batch_id,
            'order_id' => 5001,
            'type' => OrderEventType::LineItemChanged,
            'before' => ['title' => 'Áo thun', 'quantity' => 1],
            'after' => ['title' => 'Áo thun', 'quantity' => 3],
            'occurred_at' => $summary->occurred_at,
        ]);

        $fresh = OrderEvent::with('children')->find($summary->id);
        $this->assertSame(OrderEventType::OrderEdited, $fresh->type);
        $this->assertSame(ActorType::Unknown, $fresh->actor_type); // mặc định
        $this->assertSame('40.000', $fresh->delta);                // chuỗi decimal, không phải float

        $child = $fresh->children->sole();
        $this->assertSame(3, $child->after['quantity']);
        $this->assertNull($child->delta);
        $this->assertSame($summary->batch_id, $child->batch_id);
    }

    public function test_database_rejects_a_type_outside_the_enum(): void
    {
        $this->expectException(QueryException::class);

        // Đi thẳng xuống DB, bỏ qua cast của model → chứng minh chính CHECK của DB chặn (TC3)
        DB::table('order_events')->insert([
            'user_id' => $this->shop->id,
            'batch_id' => (string) Str::uuid(),
            'order_id' => 5001,
            'type' => 'order_whatever',
            'actor_type' => 'unknown',
            'occurred_at' => now(),
        ]);
    }

    public function test_database_rejects_an_unknown_actor_type(): void
    {
        $this->expectException(QueryException::class);

        DB::table('order_events')->insert([
            'user_id' => $this->shop->id,
            'batch_id' => (string) Str::uuid(),
            'order_id' => 5001,
            'type' => 'order_updated',
            'actor_type' => 'robot',
            'occurred_at' => now(),
        ]);
    }

    public function test_customer_and_snapshot_are_unique_per_shop(): void
    {
        Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 77, 'name' => 'An']);
        OrderSnapshot::create(['user_id' => $this->shop->id, 'order_id' => 5001, 'state' => ['note' => null]]);

        // Cùng khách / cùng đơn ở SHOP KHÁC thì được
        $other = $this->makeShop('shop-b.myshopify.com');
        Customer::create(['user_id' => $other->id, 'shopify_customer_id' => 77]);
        OrderSnapshot::create(['user_id' => $other->id, 'order_id' => 5001, 'state' => []]);

        $this->expectException(QueryException::class);
        Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 77]);
    }

    public function test_deleting_the_customer_keeps_events_but_unlinks_them(): void
    {
        $customer = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 77]);
        $event = $this->event(['customer_id' => $customer->id]);

        $customer->delete();

        $this->assertNull($event->fresh()->customer_id);
    }

    public function test_deleting_a_summary_event_deletes_its_children(): void
    {
        $summary = $this->event();
        $this->event(['parent_id' => $summary->id, 'batch_id' => $summary->batch_id, 'type' => OrderEventType::NoteChanged]);

        $summary->delete();

        $this->assertSame(0, OrderEvent::count());
    }

    public function test_force_deleting_the_shop_removes_all_its_history(): void
    {
        $customer = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 77]);
        $this->event(['customer_id' => $customer->id]);
        OrderSnapshot::create(['user_id' => $this->shop->id, 'order_id' => 5001, 'state' => []]);

        $this->shop->forceDelete(); // shop/redact

        $this->assertSame(0, OrderEvent::count());
        $this->assertSame(0, OrderSnapshot::count());
        $this->assertSame(0, Customer::count());
    }
}
