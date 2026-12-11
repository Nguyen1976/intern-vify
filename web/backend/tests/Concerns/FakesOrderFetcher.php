<?php

namespace Tests\Concerns;

use App\Models\User;
use App\OrderHistory\OrderFetcher;

/**
 * US5: thay OrderFetcher bằng bản giả — không gọi Shopify, trả lần lượt các state đã xếp sẵn.
 */
trait FakesOrderFetcher
{
    /**
     * @param  list<array<string, mixed>|null>  $states  state trả về cho mỗi lần fetch (hết hàng → null)
     * @param  array<int, array{amount: string, currency: string}>  $refunds  refund id → số tiền hoàn (tiền shop)
     * @param  array<string, int>  $fulfillmentOrders  GID fulfillment order → id đơn
     * @return \ArrayObject<int, int> đếm số lần fetch: $calls->count()
     */
    protected function fakeOrderFetcher(array $states = [], array $refunds = [], array $fulfillmentOrders = []): \ArrayObject
    {
        $calls = new \ArrayObject;
        $this->app->instance(OrderFetcher::class, new class($states, $calls, $refunds, $fulfillmentOrders) extends OrderFetcher
        {
            public function __construct(
                private array $states,
                private \ArrayObject $calls,
                private array $refunds,
                private array $fulfillmentOrders,
            ) {}

            public function fetch(User $shop, int $orderId): ?array
            {
                $this->calls->append($orderId);

                return array_shift($this->states);
            }

            public function refund(User $shop, int $refundId): ?array
            {
                return $this->refunds[$refundId] ?? null;
            }

            public function orderIdForFulfillmentOrder(User $shop, string $fulfillmentOrderGid): ?int
            {
                return $this->fulfillmentOrders[$fulfillmentOrderGid] ?? null;
            }
        });

        return $calls;
    }

    /**
     * State đơn chuẩn hoá giống OrderFetcher::normalize(); $overrides ghi đè từng khoá.
     *
     * @return array<string, mixed>
     */
    protected function orderState(array $overrides = []): array
    {
        return array_replace([
            'order_id' => 5001,
            'name' => '#1001',
            'updated_at' => '2026-12-11T02:00:00Z',
            'cancelled_at' => null,
            'email' => 'an@example.com',
            'note' => null,
            'shipping_address' => ['name' => 'An', 'company' => null, 'address1' => '1 Lê Lợi', 'address2' => null,
                'city' => 'Hà Nội', 'province' => null, 'zip' => '100000', 'country' => 'VN'],
            'line_items' => [
                '11' => ['title' => 'Áo thun', 'variant' => 'M', 'variant_id' => 101, 'quantity' => 1, 'price' => '20.00'],
            ],
            'total' => '25.00', // 20 + ship 5
            'currency' => 'USD',
            'presentment_total' => '25.00',
            'presentment_currency' => 'USD',
            'customer' => ['id' => 77, 'name' => 'An', 'email' => 'an@example.com'],
        ], $overrides);
    }
}
