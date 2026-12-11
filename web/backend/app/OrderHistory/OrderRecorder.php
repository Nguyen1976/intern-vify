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
 *   6. Có đổi → trong MỘT transaction: 1 sự kiện tổng (order_total + delta) + các sự kiện chi tiết
 *      cùng batch_id, rồi ghi đè snapshot. Lỗi giữa chừng → rollback hết, job thử lại từ đầu.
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
    ) {}

    /**
     * @param  string|null  $signalUpdatedAt  updated_at trong payload webhook (nếu có) — để bỏ qua webhook cũ
     * @return OrderEvent|null sự kiện tổng của đợt vừa ghi, null nếu không ghi gì
     */
    public function record(User $shop, int $orderId, ?string $signalUpdatedAt = null): ?OrderEvent
    {
        return Cache::lock("order-history:{$shop->id}:{$orderId}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, fn () => $this->recordLocked($shop, $orderId, $signalUpdatedAt));
    }

    private function recordLocked(User $shop, int $orderId, ?string $signalUpdatedAt): ?OrderEvent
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
            Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => 'no tracked change']);

            return null;
        }

        $summary = DB::transaction(function () use ($shop, $orderId, $snapshot, $state, $changes) {
            $batch = [
                'user_id' => $shop->id,
                'batch_id' => (string) Str::uuid(),
                'order_id' => $orderId,
                'order_name' => $state['name'],
                'occurred_at' => $state['updated_at'] ? CarbonImmutable::parse($state['updated_at']) : now(),
            ];

            $summary = OrderEvent::create($batch + [
                'type' => OrderEventType::OrderUpdated,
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
            'types' => array_map(fn ($c) => $c['type']->value, $changes),
        ]);

        return $summary;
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
