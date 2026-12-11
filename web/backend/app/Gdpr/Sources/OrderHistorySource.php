<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\OrderHistorySetting;
use App\Models\OrderSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * US5 · BE-10: lịch sử đơn hàng — customers, order_events, order_snapshots, order_history_settings.
 *
 * Dữ liệu khách nằm ở: hồ sơ `customers` (tên, email), before/after của sự kiện (email, địa chỉ),
 * state của snapshot (email, địa chỉ). Một khách "chạm" tới:
 *   - các sự kiện gắn customer_id của hồ sơ khách đó (mọi đơn của khách app từng ghi),
 *   - các đơn Shopify nêu trong payload (orders_requested / orders_to_redact) — kể cả khi chưa có hồ sơ.
 *
 * Xoá theo ĐỢT (batch_id): không để lại đợt thiếu con hay con mồ côi. Metafield trên Shopify không có
 * dữ liệu khách (chỉ summary) nên không cần xoá bên Shopify.
 */
class OrderHistorySource implements CustomerDataSource
{
    public function name(): string
    {
        return 'order_history';
    }

    public function exportCustomer(GdprSubject $subject): array
    {
        if ($subject->shopUserId === null) {
            return [];
        }

        $customer = $this->customer($subject);
        $orderIds = $this->orderIds($subject, $customer);
        if ($customer === null && $orderIds === []) {
            return [];
        }

        $events = $this->eventsQuery($subject, $customer, $orderIds)
            ->orderBy('occurred_at')->orderBy('id')
            ->get()
            ->map(fn (OrderEvent $e) => [
                'order_id' => $e->order_id,
                'order_name' => $e->order_name,
                'type' => $e->type->value,
                'summary' => $e->summary,
                'before' => $e->before,
                'after' => $e->after,
                'occurred_at' => $e->occurred_at->utc()->toIso8601String(),
            ])->all();

        $snapshots = OrderSnapshot::where('user_id', $subject->shopUserId)
            ->whereIn('order_id', $orderIds)
            ->get()
            ->map(fn (OrderSnapshot $s) => ['order_id' => $s->order_id, 'state' => $s->state])
            ->all();

        return array_filter([
            'customer' => $customer ? ['shopify_customer_id' => $customer->shopify_customer_id, 'name' => $customer->name, 'email' => $customer->email] : null,
            'order_events' => $events,
            'order_snapshots' => $snapshots,
        ], fn ($v) => $v !== null && $v !== []);
    }

    public function redactCustomer(GdprSubject $subject): int
    {
        if ($subject->shopUserId === null) {
            return 0;
        }

        $customer = $this->customer($subject);
        $orderIds = $this->orderIds($subject, $customer);
        if ($customer === null && $orderIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($subject, $customer, $orderIds) {
            $batchIds = $this->eventsQuery($subject, $customer, $orderIds)->distinct()->pluck('batch_id');

            // Con trước, rồi tổng (không phụ thuộc cascade — chạy lại an toàn)
            $deleted = OrderEvent::where('user_id', $subject->shopUserId)->whereIn('batch_id', $batchIds)->whereNotNull('parent_id')->delete()
                + OrderEvent::where('user_id', $subject->shopUserId)->whereIn('batch_id', $batchIds)->delete();

            $deleted += OrderSnapshot::where('user_id', $subject->shopUserId)->whereIn('order_id', $orderIds)->delete();
            $deleted += $customer?->delete() ? 1 : 0;

            return $deleted;
        });
    }

    public function redactShop(GdprSubject $subject): int
    {
        if ($subject->shopUserId === null) {
            return 0;
        }

        return DB::transaction(fn () => OrderEvent::where('user_id', $subject->shopUserId)->whereNotNull('parent_id')->delete()
            + OrderEvent::where('user_id', $subject->shopUserId)->delete()
            + OrderSnapshot::where('user_id', $subject->shopUserId)->delete()
            + Customer::where('user_id', $subject->shopUserId)->delete()
            + OrderHistorySetting::where('user_id', $subject->shopUserId)->delete());
    }

    private function customer(GdprSubject $subject): ?Customer
    {
        if ($subject->customerId === null || ! ctype_digit($subject->customerId)) {
            return null;
        }

        return Customer::where('user_id', $subject->shopUserId)
            ->where('shopify_customer_id', (int) $subject->customerId)
            ->first();
    }

    /**
     * Đơn nêu trong payload ∪ đơn có sự kiện gắn với hồ sơ khách.
     *
     * @return list<int>
     */
    private function orderIds(GdprSubject $subject, ?Customer $customer): array
    {
        $ids = array_map('intval', array_filter($subject->orderIds, 'ctype_digit'));

        if ($customer !== null) {
            $ids = array_merge($ids, OrderEvent::where('user_id', $subject->shopUserId)
                ->where('customer_id', $customer->id)->distinct()->pluck('order_id')->all());
        }

        return array_values(array_unique($ids));
    }

    private function eventsQuery(GdprSubject $subject, ?Customer $customer, array $orderIds)
    {
        return OrderEvent::where('user_id', $subject->shopUserId)
            ->where(fn ($q) => $q
                ->whereIn('order_id', $orderIds)
                ->when($customer, fn ($q) => $q->orWhere('customer_id', $customer->id)));
    }
}
