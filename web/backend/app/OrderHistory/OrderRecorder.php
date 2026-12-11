<?php

namespace App\OrderHistory;

use App\Models\OrderEvent;
use App\Models\OrderSnapshot;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * US5 · BE-3: từ tín hiệu "đơn X vừa đổi" → ghi một ĐỢT sự kiện.
 *
 *   1. Khoá theo đơn: hai webhook của cùng một đơn không bao giờ so snapshot cùng lúc
 *      (không có khoá: cả hai cùng đọc snapshot cũ → cùng thấy thay đổi → ghi đôi).
 *   2. Webhook cũ hơn snapshot (tới muộn / sai thứ tự) → bỏ qua, khỏi tốn một lần gọi API.
 *   3. Hỏi lại Shopify trạng thái hiện tại (OrderFetcher).
 *   4. Chưa có snapshot (đơn đặt trước khi cài app, hoặc orders/create) → chỉ lưu làm MỐC, không sinh sự kiện.
 *   5. So với snapshot (OrderDiff). Không đổi gì (kể cả tổng) → chỉ cập nhật snapshot.
 *   5b. orders/edited mà diff rỗng → orders/updated đã ghi trước: đổi đợt gần nhất thành order_edited (BE-4).
 *   6. Có đổi → trong MỘT transaction: hồ sơ khách (BE-5) + 1 sự kiện tổng (order_total + delta)
 *      + các sự kiện chi tiết cùng batch_id (cùng customer_id), rồi ghi đè snapshot. Lỗi giữa chừng → rollback hết, job thử lại từ đầu.
 */
class OrderRecorder
{
    /** Giữ khoá tối đa (giây) — lớn hơn thời gian một lần fetch + ghi; job timeout là 60s. */
    private const LOCK_SECONDS = 60;

    /** Chờ khoá tối đa (giây); quá thì ném LockTimeoutException → job thử lại theo backoff. */
    private const LOCK_WAIT_SECONDS = 15;

    public function __construct(
        private readonly OrderFetcher $fetcher,
        private readonly OrderDiff $diff,
        private readonly CustomerProfiles $customers,
    ) {}

    /**
     * @param  string|null  $signalUpdatedAt  updated_at trong payload webhook (nếu có) — để bỏ qua webhook cũ
     * @param  OrderEventType  $type  loại sự kiện TỔNG: order_updated (orders/updated) hoặc order_edited (orders/edited)
     * @param  ActorType  $actorType  ai gây ra thay đổi — chỉ orders/edited cho biết (BE-4)
     * @param  string|null  $actorId  GID của StaffMember / App
     * @return OrderEvent|null sự kiện tổng của đợt vừa ghi (hoặc vừa đổi loại), null nếu không ghi gì
     */
    public function record(
        User $shop,
        int $orderId,
        ?string $signalUpdatedAt = null,
        OrderEventType $type = OrderEventType::OrderUpdated,
        ActorType $actorType = ActorType::Unknown,
        ?string $actorId = null,
    ): ?OrderEvent {
        return Cache::lock("order-history:{$shop->id}:{$orderId}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, fn () => $this->recordLocked($shop, $orderId, $signalUpdatedAt, $type, $actorType, $actorId));
    }

    private function recordLocked(User $shop, int $orderId, ?string $signalUpdatedAt, OrderEventType $type, ActorType $actorType, ?string $actorId): ?OrderEvent
    {
        $snapshot = OrderSnapshot::where('user_id', $shop->id)->where('order_id', $orderId)->first();

        if ($snapshot?->source_updated_at && $signalUpdatedAt
            && CarbonImmutable::parse($signalUpdatedAt)->lessThanOrEqualTo($snapshot->source_updated_at)) {
            // Snapshot đã mới bằng/hơn trạng thái webhook này mô tả → không có gì mới
            Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => 'stale webhook']);

            return null;
        }

        $state = $this->fetcher->fetch($shop, $orderId);
        if ($state === null) {
            Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => 'order not found']);

            return null;
        }

        if ($snapshot === null) {
            $this->saveSnapshot($shop, $orderId, $state);
            Log::info('order_history.baseline', ['shop' => $shop->name, 'order_id' => $orderId]);

            return null;
        }

        $changes = $this->diff->changes($snapshot->state, $state);
        $totalChanged = ! OrderDiff::sameMoney($snapshot->order_total, $state['total']);

        if ($changes === [] && ! $totalChanged) {
            $this->saveSnapshot($shop, $orderId, $state); // cập nhật source_updated_at

            if ($type === OrderEventType::OrderEdited) {
                // orders/updated của CÙNG lần sửa đã lỡ chạy trước và ghi đợt order_updated → đổi đợt đó, không tạo đợt thứ hai
                return $this->relabelRecentBatch($shop, $orderId, $actorType, $actorId);
            }

            Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => 'no tracked change']);

            return null;
        }

        $summary = DB::transaction(function () use ($shop, $orderId, $snapshot, $state, $changes, $type, $actorType, $actorId) {
            $batch = [
                'user_id' => $shop->id,
                'batch_id' => (string) Str::uuid(),
                'order_id' => $orderId,
                'order_name' => $state['name'],
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                // BE-5: hồ sơ khách tạo/cập nhật trong CÙNG transaction → rollback thì không để lại hồ sơ mồ côi
                'customer_id' => $this->customers->sync($shop, $state['customer'] ?? null),
                'occurred_at' => $state['updated_at'] ? CarbonImmutable::parse($state['updated_at']) : now(),
            ];

            $summary = OrderEvent::create($batch + [
                'type' => $type,
                'summary' => $this->summaryText($changes, $snapshot->order_total, $state['total']),
                'order_total' => $state['total'],
                'delta' => $this->delta($snapshot->order_total, $state['total']),
                'currency' => $state['currency'],
                'presentment_total' => $state['presentment_total'],
                'presentment_currency' => $state['presentment_currency'],
            ]);

            foreach ($changes as $change) {
                OrderEvent::create($batch + [
                    'parent_id' => $summary->id,
                    'type' => $change['type'],
                    'summary' => Str::limit($change['summary'], 250),
                    'before' => $change['before'],
                    'after' => $change['after'],
                    // chi tiết: không mang tiền → cộng delta trên Dashboard không bị đếm đôi
                ]);
            }

            $this->saveSnapshot($shop, $orderId, $state);

            return $summary;
        });

        Log::info('order_history.recorded', [
            'shop' => $shop->name,
            'order_id' => $orderId,
            'batch_id' => $summary->batch_id,
            'type' => $type->value,
            'types' => array_map(fn ($c) => $c['type']->value, $changes),
        ]);

        return $summary;
    }

    /**
     * Đổi đợt order_updated GẦN NHẤT của đơn (trong cửa sổ config('order-history.edited_merge_window_seconds'))
     * thành order_edited + gắn người sửa — cho cả sự kiện tổng lẫn chi tiết của đợt.
     * Không có đợt nào trong cửa sổ → lần sửa này không đổi trường nào được theo dõi → không ghi gì.
     */
    private function relabelRecentBatch(User $shop, int $orderId, ActorType $actorType, ?string $actorId): ?OrderEvent
    {
        $summary = OrderEvent::where('user_id', $shop->id)
            ->where('order_id', $orderId)
            ->whereNull('parent_id')
            ->where('type', OrderEventType::OrderUpdated)
            ->where('created_at', '>=', now()->subSeconds((int) config('order-history.edited_merge_window_seconds')))
            ->latest('id')
            ->first();

        if ($summary === null) {
            Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => 'edit with no tracked change']);

            return null;
        }

        DB::transaction(function () use ($summary, $actorType, $actorId) {
            OrderEvent::where('batch_id', $summary->batch_id)->update(['actor_type' => $actorType, 'actor_id' => $actorId]);
            $summary->update(['type' => OrderEventType::OrderEdited]);
        });

        Log::info('order_history.relabelled', ['shop' => $shop->name, 'order_id' => $orderId, 'batch_id' => $summary->batch_id]);

        return $summary->fresh();
    }

    /** @param  array<string, mixed>  $state */
    private function saveSnapshot(User $shop, int $orderId, array $state): void
    {
        OrderSnapshot::updateOrCreate(
            ['user_id' => $shop->id, 'order_id' => $orderId],
            [
                // Chỉ các trường được theo dõi — không lưu khách hàng / tổng vào state
                'state' => array_intersect_key($state, array_flip(['name', 'email', 'note', 'shipping_address', 'line_items'])),
                'order_total' => $state['total'],
                'currency' => $state['currency'],
                'source_updated_at' => $state['updated_at'] ? CarbonImmutable::parse($state['updated_at']) : null,
            ],
        );
    }

    /** Tổng mới − tổng cũ, dạng chuỗi decimal. Không biết tổng cũ → null (không đoán). */
    private function delta(?string $old, ?string $new): ?string
    {
        if ($old === null || $new === null) {
            return null;
        }

        return (string) BigDecimal::of($new)->minus(BigDecimal::of($old));
    }

    private function summaryText(array $changes, ?string $oldTotal, ?string $newTotal): string
    {
        if ($changes === []) {
            return 'Tổng đơn '.OrderDiff::displayMoney($oldTotal).' → '.OrderDiff::displayMoney($newTotal); // vd đổi phí ship / giảm giá: chỉ tổng thay đổi
        }

        return Str::limit(implode(', ', array_column($changes, 'summary')), 250);
    }
}
