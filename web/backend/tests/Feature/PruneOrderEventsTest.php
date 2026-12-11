<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\OrderSnapshot;
use App\Models\User;
use App\OrderHistory\OrderEventType;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US5 · BE-9: order-events:prune xoá đợt sự kiện cũ hơn retention_days (theo lô), snapshot im lặng, hồ sơ khách mồ côi.
 */
class PruneOrderEventsTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private User $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop('shop-a.myshopify.com');
    }

    /** Một đợt (tổng + 1 con) xảy ra cách đây $daysAgo ngày. */
    private function batch(int $daysAgo, ?int $customerId = null, int $orderId = 5001): OrderEvent
    {
        $base = [
            'user_id' => $this->shop->id, 'batch_id' => (string) Str::uuid(), 'order_id' => $orderId,
            'customer_id' => $customerId, 'occurred_at' => now()->subDays($daysAgo),
        ];
        $summary = OrderEvent::create($base + ['type' => OrderEventType::OrderUpdated]);
        OrderEvent::create($base + ['type' => OrderEventType::NoteChanged, 'parent_id' => $summary->id]);

        return $summary;
    }

    public function test_deletes_batches_older_than_retention_and_keeps_newer_ones(): void
    {
        $old = $this->batch(91);
        $recent = $this->batch(89);

        $this->artisan('order-events:prune')->assertSuccessful();

        $this->assertNull(OrderEvent::find($old->id));
        $this->assertSame(0, OrderEvent::where('batch_id', $old->batch_id)->count()); // cả con
        $this->assertSame(2, OrderEvent::where('batch_id', $recent->batch_id)->count());
    }

    public function test_deletes_in_chunks_until_everything_old_is_gone(): void
    {
        foreach (range(1, 1005) as $i) {
            $this->batch(100);
        }

        $this->artisan('order-events:prune')
            ->expectsOutputToContain('Đã xoá 1005 đợt (2010 sự kiện)')
            ->assertSuccessful();

        $this->assertSame(0, OrderEvent::count());
    }

    public function test_days_option_and_config_override_the_default(): void
    {
        $batch = $this->batch(40);

        $this->artisan('order-events:prune --days=60')->assertSuccessful();
        $this->assertNotNull(OrderEvent::find($batch->id));

        config(['order-history.retention_days' => 30]);
        $this->artisan('order-events:prune')->assertSuccessful();
        $this->assertNull(OrderEvent::find($batch->id));
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $this->batch(91);

        $this->artisan('order-events:prune --dry-run')->expectsOutputToContain('sẽ xoá 1 đợt')->assertSuccessful();

        $this->assertSame(2, OrderEvent::count());
    }

    public function test_orphaned_customers_and_quiet_snapshots_are_removed(): void
    {
        $this->travel(-100)->days();
        $orphan = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 1]);
        $active = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 2]);
        $quiet = OrderSnapshot::create(['user_id' => $this->shop->id, 'order_id' => 5001, 'state' => []]);
        $stillHasEvents = OrderSnapshot::create(['user_id' => $this->shop->id, 'order_id' => 6001, 'state' => []]);
        $this->travelBack();
        $recentSnapshot = OrderSnapshot::create(['user_id' => $this->shop->id, 'order_id' => 7001, 'state' => []]);
        $this->batch(91, $orphan->id);                                  // đơn 5001: chỉ có sự kiện cũ
        $this->batch(10, $active->id, orderId: 6001);                    // đơn 6001: còn sự kiện mới

        $this->artisan('order-events:prune')->expectsOutputToContain('1 snapshot')->assertSuccessful();

        $this->assertNull(Customer::find($orphan->id));             // không còn sự kiện nào → xoá
        $this->assertNotNull(Customer::find($active->id));          // còn sự kiện trong 90 ngày → giữ
        $this->assertNull(OrderSnapshot::find($quiet->id));         // đơn im lặng > 90 ngày, hết sự kiện → xoá
        $this->assertNotNull(OrderSnapshot::find($stillHasEvents->id)); // đơn còn sự kiện → giữ mốc
        $this->assertNotNull(OrderSnapshot::find($recentSnapshot->id)); // mốc mới (chưa có sự kiện) → giữ
    }

    public function test_recently_updated_customer_without_events_is_kept(): void
    {
        // Hồ sơ vừa tạo (đợt của nó đang được ghi) — chưa có sự kiện nhưng không được xoá
        $fresh = Customer::create(['user_id' => $this->shop->id, 'shopify_customer_id' => 3]);

        $this->artisan('order-events:prune')->assertSuccessful();

        $this->assertNotNull(Customer::find($fresh->id));
    }

    public function test_rejects_non_positive_days(): void
    {
        $this->batch(1);

        $this->artisan('order-events:prune --days=0')->assertFailed();

        $this->assertSame(2, OrderEvent::count());
    }

    public function test_is_scheduled_daily_at_0230(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'order-events:prune'));

        $this->assertNotNull($event);
        $this->assertSame('30 2 * * *', $event->expression);
    }
}
