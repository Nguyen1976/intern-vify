<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\User;
use App\OrderHistory\CustomerProfiles;
use App\OrderHistory\OrderRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesOrderFetcher;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-5: mỗi đợt sự kiện tạo/cập nhật hồ sơ khách theo (shop, shopify_customer_id) và gắn vào sự kiện.
 */
class CustomerProfilesTest extends TestCase
{
    use FakesOrderFetcher, InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');
    }

    /** Snapshot mốc rồi một lần đổi ghi chú → một đợt sự kiện; $customer ghi đè khách trong state. */
    private function recordNoteChange(int $orderId = 5001, array|null|false $customer = false, string $note = 'Gói quà'): ?OrderEvent
    {
        $base = $this->orderState(['order_id' => $orderId]);
        $changed = $this->orderState(['order_id' => $orderId, 'updated_at' => '2026-12-11T03:00:00Z', 'note' => $note]);
        if ($customer !== false) {
            $changed['customer'] = $customer;
        }
        $this->fakeOrderFetcher([$base, $changed]);

        $recorder = app(OrderRecorder::class);
        $recorder->record($this->shop, $orderId);

        return $recorder->record($this->shop, $orderId);
    }

    public function test_new_customer_gets_a_profile_linked_to_every_event_of_the_batch(): void
    {
        $summary = $this->recordNoteChange();

        $customer = Customer::sole();
        $this->assertSame(77, $customer->shopify_customer_id);
        $this->assertSame('an@example.com', $customer->email);
        $this->assertSame($this->shop->id, $customer->user_id);
        $this->assertSame($customer->id, $summary->customer_id);
        $this->assertSame($customer->id, $summary->children()->sole()->customer_id);
    }

    public function test_baseline_snapshot_alone_stores_no_customer_data(): void
    {
        $this->fakeOrderFetcher([$this->orderState()]);

        app(OrderRecorder::class)->record($this->shop, 5001);

        $this->assertSame(0, Customer::count());
    }

    public function test_changed_email_updates_the_same_profile(): void
    {
        $this->recordNoteChange(5001);
        $this->recordNoteChange(5002, ['id' => 77, 'name' => 'An Nguyễn', 'email' => 'an.moi@example.com']);

        $customer = Customer::sole(); // vẫn MỘT hồ sơ
        $this->assertSame('an.moi@example.com', $customer->email);
        $this->assertSame('An Nguyễn', $customer->name);
        $this->assertSame(2, OrderEvent::whereNull('parent_id')->where('customer_id', $customer->id)->count());
    }

    public function test_order_without_customer_leaves_customer_id_null(): void
    {
        $summary = $this->recordNoteChange(customer: null);

        $this->assertNull($summary->customer_id);
        $this->assertSame(0, Customer::count());
    }

    public function test_same_shopify_customer_in_two_shops_gets_two_profiles(): void
    {
        $other = $this->makeShop('shop-b.myshopify.com');
        $profiles = app(CustomerProfiles::class);

        $a = $profiles->sync($this->shop, ['id' => 77, 'name' => 'An', 'email' => 'an@example.com']);
        $b = $profiles->sync($other, ['id' => 77, 'name' => 'An', 'email' => 'an@example.com']);
        $again = $profiles->sync($this->shop, ['id' => 77, 'name' => 'An', 'email' => 'an@example.com']);

        $this->assertNotSame($a, $b);
        $this->assertSame($a, $again);
        $this->assertSame(2, Customer::count());
    }
}
