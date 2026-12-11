<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\User;
use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-7: API Dashboard — hợp đồng JSON của diagram 04, bộ lọc, phân trang theo đợt, 422, cô lập theo shop (TC3).
 */
class OrderEventsApiTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
    }

    private function api(string $uri, string $shop = self::SHOP)
    {
        return $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken($shop),
        ])->get($uri);
    }

    /**
     * Tạo một đợt: sự kiện tổng + children (danh sách loại chi tiết).
     *
     * @param  list<OrderEventType>  $children
     */
    private function batch(array $attrs = [], array $children = [], ?User $shop = null): OrderEvent
    {
        $base = [
            'user_id' => ($shop ?? $this->shop)->id,
            'batch_id' => (string) Str::uuid(),
            'order_id' => 5550001,
            'order_name' => '#1042',
            'occurred_at' => '2026-12-09T03:12:44Z',
        ];
        $summary = OrderEvent::create(array_replace($base, [
            'type' => OrderEventType::OrderEdited,
            'summary' => 'Thêm 1 × Áo thun (M)',
            'order_total' => '385000.00',
            'delta' => '85000.00',
            'currency' => 'VND',
            'presentment_total' => '385000.00',
            'presentment_currency' => 'VND',
            'actor_type' => ActorType::Staff,
            'actor_id' => 'gid://shopify/StaffMember/77',
        ], $attrs));

        foreach ($children as $type) {
            OrderEvent::create(array_replace($base, [
                'batch_id' => $summary->batch_id,
                'order_id' => $summary->order_id,
                'order_name' => $summary->order_name,
                'occurred_at' => $summary->occurred_at,
                'parent_id' => $summary->id,
                'type' => $type,
                'summary' => $type->label(),
                'after' => ['title' => 'Áo thun', 'variant' => 'M', 'quantity' => 1, 'price' => '150000.00'],
            ]));
        }

        return $summary;
    }

    public function test_types_come_from_the_enum_and_are_all_accepted_by_the_database(): void
    {
        $types = $this->api('/api/order-events/types')->assertOk()->json('data');

        $this->assertSame(OrderEventType::values(), array_column($types, 'value'));
        $this->assertSame(['value' => 'fulfillment_held', 'label' => 'Giữ giao hàng'], $types[array_search('fulfillment_held', array_column($types, 'value'))]);

        // TC3: mọi loại API trả về đều ghi được vào cột type (CHECK của DB chấp nhận)
        foreach ($types as $type) {
            DB::table('order_events')->insert([
                'user_id' => $this->shop->id, 'batch_id' => (string) Str::uuid(), 'order_id' => 1,
                'type' => $type['value'], 'actor_type' => 'unknown', 'occurred_at' => now(),
            ]);
        }
        $this->assertSame(count(OrderEventType::cases()), OrderEvent::count());
    }

    public function test_list_matches_the_diagram_contract(): void
    {
        $customer = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 31, 'name' => 'Nguyễn A', 'email' => 'a@example.com']);
        $summary = $this->batch(['customer_id' => $customer->id], [OrderEventType::LineItemAdded, OrderEventType::LineItemRemoved]);

        $response = $this->api('/api/order-events')->assertOk();

        $response->assertExactJson([
            'data' => [[
                'id' => $summary->id,
                'batch_id' => $summary->batch_id,
                'order_id' => 'gid://shopify/Order/5550001',
                'order_name' => '#1042',
                'type' => 'order_edited',
                'summary' => 'Thêm 1 × Áo thun (M)',
                'before' => null,
                'after' => null,
                'order_total' => '385000.000',
                'delta' => '85000.000',
                'currency' => 'VND',
                'presentment_total' => '385000.000',
                'presentment_currency' => 'VND',
                'actor' => ['type' => 'staff', 'id' => 'gid://shopify/StaffMember/77'],
                'customer' => ['id' => $customer->id, 'name' => 'Nguyễn A', 'email' => 'a@example.com'],
                'occurred_at' => '2026-12-09T03:12:44+00:00',
                'children' => [
                    ['id' => $summary->id + 1, 'type' => 'line_item_added', 'summary' => 'Thêm sản phẩm', 'before' => null,
                        'after' => ['title' => 'Áo thun', 'variant' => 'M', 'quantity' => 1, 'price' => '150000.00']],
                    ['id' => $summary->id + 2, 'type' => 'line_item_removed', 'summary' => 'Xoá sản phẩm', 'before' => null,
                        'after' => ['title' => 'Áo thun', 'variant' => 'M', 'quantity' => 1, 'price' => '150000.00']],
                ],
            ]],
            'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1],
        ]);
    }

    public function test_paginates_by_batch_newest_first(): void
    {
        foreach (range(1, 51) as $i) {
            $this->batch(['occurred_at' => now()->subMinutes(60 - $i), 'order_name' => "#{$i}"], [OrderEventType::NoteChanged]);
        }

        $first = $this->api('/api/order-events')->assertOk();
        $this->assertCount(50, $first->json('data'));
        $this->assertSame(['page' => 1, 'per_page' => 50, 'total' => 51], $first->json('meta'));
        $this->assertSame('#51', $first->json('data.0.order_name')); // mới nhất trước

        $second = $this->api('/api/order-events?page=2')->assertOk();
        $this->assertSame(['#1'], array_column($second->json('data'), 'order_name'));
    }

    public function test_type_filter_matches_summary_or_detail_types(): void
    {
        $edited = $this->batch([], [OrderEventType::LineItemAdded]);
        $emailBatch = $this->batch(['type' => OrderEventType::OrderUpdated], [OrderEventType::EmailChanged]);
        $this->batch(['type' => OrderEventType::OrderCancelled]);

        $this->assertSame([$edited->id], array_column($this->api('/api/order-events?type=order_edited')->json('data'), 'id'));
        $this->assertSame([$emailBatch->id], array_column($this->api('/api/order-events?type[]=email_changed')->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$edited->id, $emailBatch->id],
            array_column($this->api('/api/order-events?type[]=line_item_added&type[]=email_changed')->json('data'), 'id'));
    }

    public function test_unknown_type_is_rejected_with_422_under_the_type_key(): void
    {
        $this->api('/api/order-events?type[]=order_edited&type[]=order_whatever')
            ->assertStatus(422)
            ->assertJsonPath('errors.type.0', 'Loại sự kiện không hợp lệ.');
    }

    public function test_order_filter_accepts_name_number_and_gid(): void
    {
        $target = $this->batch(['order_id' => 5550001, 'order_name' => '#1042']);
        $this->batch(['order_id' => 5550002, 'order_name' => '#1043']);

        foreach (['%231042', '1042', '5550001', 'gid://shopify/Order/5550001'] as $q) {
            $this->assertSame([$target->id], array_column($this->api("/api/order-events?order={$q}")->json('data'), 'id'), $q);
        }
    }

    public function test_customer_and_date_filters(): void
    {
        $customer = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 31]);
        $mine = $this->batch(['customer_id' => $customer->id, 'occurred_at' => '2026-12-10T23:30:00Z']);
        $this->batch(['occurred_at' => '2026-12-11T00:30:00Z']);
        $this->batch(['occurred_at' => '2026-11-30T12:00:00Z']);

        $this->assertSame([$mine->id], array_column($this->api("/api/order-events?customer={$customer->id}")->json('data'), 'id'));
        // to chỉ có ngày → tính hết ngày đó
        $this->assertSame([$mine->id], array_column($this->api('/api/order-events?from=2026-12-01&to=2026-12-10')->json('data'), 'id'));
        $this->api('/api/order-events?from=2026-12-10&to=2026-12-01')->assertStatus(422);
    }

    public function test_events_of_one_order(): void
    {
        $a = $this->batch(['order_id' => 5550001]);
        $b = $this->batch(['order_id' => 5550001, 'occurred_at' => '2026-12-10T00:00:00Z']);
        $this->batch(['order_id' => 5550002]);

        $data = $this->api('/api/orders/5550001/events')->assertOk()->json('data');

        $this->assertSame([$b->id, $a->id], array_column($data, 'id'));
        $this->api('/api/orders/abc/events')->assertNotFound();
    }

    public function test_a_shop_never_sees_another_shops_history(): void
    {
        $other = $this->makeShop('shop-b.myshopify.com');
        $this->batch(['order_id' => 5550001], shop: $other);

        $this->assertSame([], $this->api('/api/order-events')->json('data'));
        $this->assertSame([], $this->api('/api/orders/5550001/events')->json('data'));
        $this->assertSame(1, OrderEvent::where('user_id', $other->id)->count()); // dữ liệu shop B có thật, chỉ là không lộ ra
    }

    public function test_requires_session_token(): void
    {
        $this->getJson('/api/order-events')->assertUnauthorized();
        $this->getJson('/api/order-events/types')->assertUnauthorized();
    }
}
