<?php

namespace Tests\Feature;

use App\Gdpr\GdprSubject;
use App\Gdpr\Sources\OrderHistorySource;
use App\Jobs\Webhooks\CustomersDataRequestJob;
use App\Jobs\Webhooks\CustomersRedactJob;
use App\Jobs\Webhooks\ShopRedactJob;
use App\Mail\CustomerDataExportMail;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Models\OrderEvent;
use App\Models\OrderHistorySetting;
use App\Models\OrderSnapshot;
use App\Models\ShopProfile;
use App\Models\User;
use App\OrderHistory\OrderEventType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-10: GDPR cho lịch sử đơn — customers/redact, customers/data_request, shop/redact
 * đi qua OrderHistorySource trong DataSourceRegistry của US3.
 */
class OrderHistoryGdprTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private const CUSTOMER = 191167;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
    }

    /** Một đợt (tổng + 1 con đổi địa chỉ) của đơn $orderId, gắn hồ sơ khách $customer (nếu có). */
    private function batch(int $orderId, ?Customer $customer = null, ?User $shop = null): string
    {
        $base = [
            'user_id' => ($shop ?? $this->shop)->id, 'batch_id' => (string) Str::uuid(), 'order_id' => $orderId,
            'order_name' => "#{$orderId}", 'customer_id' => $customer?->id, 'occurred_at' => now(),
        ];
        $summary = OrderEvent::create($base + ['type' => OrderEventType::OrderUpdated, 'summary' => 'Đổi địa chỉ giao hàng']);
        OrderEvent::create($base + [
            'parent_id' => $summary->id, 'type' => OrderEventType::ShippingAddressChanged,
            'before' => ['address1' => '1 Lê Lợi'], 'after' => ['address1' => '9 Trần Phú'],
        ]);
        OrderSnapshot::updateOrCreate(['user_id' => $base['user_id'], 'order_id' => $orderId], ['state' => ['email' => 'john@example.com']]);

        return $base['batch_id'];
    }

    private function john(?User $shop = null): Customer
    {
        return Customer::create(['user_id' => ($shop ?? $this->shop)->id, 'shopify_customer_id' => self::CUSTOMER, 'name' => 'John', 'email' => 'john@example.com']);
    }

    private function gdprPayload(array $orders = [299938], string $ordersKey = 'orders_to_redact'): object
    {
        return json_decode(json_encode([
            'shop_id' => 1, 'shop_domain' => self::SHOP,
            'customer' => ['id' => self::CUSTOMER, 'email' => 'john@example.com', 'phone' => '555-625-1199'],
            $ordersKey => $orders, 'data_request' => ['id' => 9999],
        ]));
    }

    public function test_customers_redact_removes_profile_events_and_snapshots_of_that_customer_only(): void
    {
        $john = $this->john();
        $johnsOrder = $this->batch(299938, $john);
        $johnsOtherOrder = $this->batch(400001, $john);    // không nêu trong payload nhưng gắn hồ sơ John
        $guestOrder = $this->batch(280263);                 // nêu trong payload, chưa có hồ sơ (khách vãng lai)
        $someoneElse = $this->batch(500001, Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 555]));

        CustomersRedactJob::dispatchSync(self::SHOP, $this->gdprPayload([299938, 280263]), 'wh-r-1');

        $this->assertNull(Customer::find($john->id));
        foreach ([$johnsOrder, $johnsOtherOrder, $guestOrder] as $batch) {
            $this->assertSame(0, OrderEvent::where('batch_id', $batch)->count());
        }
        $this->assertEqualsCanonicalizing([500001], OrderSnapshot::pluck('order_id')->all());
        $this->assertSame(2, OrderEvent::where('batch_id', $someoneElse)->count());

        $deleted = GdprRequest::firstWhere('webhook_id', 'wh-r-1')->result['deleted']['order_history'];
        $this->assertSame(6 + 3 + 1, $deleted); // 3 đợt × 2 sự kiện + 3 snapshot + 1 hồ sơ
    }

    public function test_customers_redact_never_touches_another_shop(): void
    {
        $other = $this->makeShop('shop-b.myshopify.com');
        $otherJohn = $this->john($other);
        $this->batch(299938, $otherJohn, $other); // cùng khách, cùng id đơn, KHÁC shop

        CustomersRedactJob::dispatchSync(self::SHOP, $this->gdprPayload(), 'wh-r-2');

        $this->assertNotNull(Customer::find($otherJohn->id));
        $this->assertSame(2, OrderEvent::where('user_id', $other->id)->count());
        $this->assertSame(1, OrderSnapshot::where('user_id', $other->id)->count());
    }

    public function test_redact_is_idempotent(): void
    {
        $this->batch(299938, $this->john());
        $source = app(OrderHistorySource::class);
        $subject = new GdprSubject(self::SHOP, $this->shop->id, (string) self::CUSTOMER, orderIds: ['299938']);

        $this->assertSame(4, $source->redactCustomer($subject));
        $this->assertSame(0, $source->redactCustomer($subject)); // chạy lại an toàn
    }

    public function test_data_request_exports_profile_events_and_snapshots(): void
    {
        Mail::fake();
        ShopProfile::create([
            'user_id' => $this->shop->id, 'shopify_shop_id' => 'gid://shopify/Shop/1', 'name' => 'Cửa hàng A',
            'email' => 'owner@shop-a.test', 'myshopify_domain' => self::SHOP, 'currency_code' => 'USD', 'iana_timezone' => 'UTC',
        ]);
        $this->batch(299938, $this->john());

        CustomersDataRequestJob::dispatchSync(self::SHOP, $this->gdprPayload([299938], 'orders_requested'), 'wh-dr-1');

        $this->assertContains('order_history', GdprRequest::firstWhere('webhook_id', 'wh-dr-1')->result['sources_with_data']);
        Mail::assertSent(CustomerDataExportMail::class);

        $export = app(OrderHistorySource::class)->exportCustomer(new GdprSubject(self::SHOP, $this->shop->id, (string) self::CUSTOMER));
        $this->assertSame(['shopify_customer_id' => self::CUSTOMER, 'name' => 'John', 'email' => 'john@example.com'], $export['customer']);
        $this->assertCount(2, $export['order_events']);
        $this->assertSame(['address1' => '9 Trần Phú'], $export['order_events'][1]['after']);
        $this->assertSame([['order_id' => 299938, 'state' => ['email' => 'john@example.com']]], $export['order_snapshots']);
        $this->assertSame(1, Customer::count()); // xuất không xoá gì
    }

    public function test_data_request_for_unknown_customer_exports_nothing(): void
    {
        $this->batch(400001);

        $export = app(OrderHistorySource::class)->exportCustomer(new GdprSubject(self::SHOP, $this->shop->id, '999', orderIds: []));

        $this->assertSame([], $export);
    }

    public function test_shop_redact_removes_all_order_history_of_the_shop(): void
    {
        $this->batch(299938, $this->john());
        OrderHistorySetting::create(['user_id' => $this->shop->id, 'sync_to_shopify' => true]);
        $other = $this->makeShop('shop-b.myshopify.com');
        $this->batch(299938, $this->john($other), $other);
        $this->shop->delete(); // shop/redact chỉ chạy khi shop đã gỡ app (soft-delete), xem ShopRedactJob

        ShopRedactJob::dispatchSync(self::SHOP, (object) ['shop_id' => 1, 'shop_domain' => self::SHOP], 'wh-sr-1');

        foreach ([OrderEvent::class, OrderSnapshot::class, Customer::class] as $model) {
            $this->assertSame(0, $model::where('user_id', $this->shop->id)->count(), $model);
            $this->assertSame($model === OrderEvent::class ? 2 : 1, $model::where('user_id', $other->id)->count(), $model);
        }
        $this->assertSame(0, OrderHistorySetting::where('user_id', $this->shop->id)->count());
    }
}
