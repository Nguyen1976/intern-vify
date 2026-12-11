<?php

namespace App\OrderHistory;

use App\Jobs\SyncOrderHistoryToShopifyJob;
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
 * US5: từ tín hiệu "đơn X vừa đổi" → ghi một ĐỢT sự kiện. Mọi webhook đơn hàng đi qua MỘT luồng này.
 *
 *   1. Khoá theo đơn: hai webhook của cùng một đơn không bao giờ so snapshot cùng lúc
 *      (không có khoá: cả hai cùng đọc snapshot cũ → cùng thấy thay đổi → ghi đôi).
 *   2. orders/updated cũ hơn snapshot (tới muộn / sai thứ tự) → bỏ qua, khỏi tốn một lần gọi API.
 *   3. Hỏi lại Shopify trạng thái hiện tại (OrderFetcher). Đơn đã huỷ → tổng tính là 0.
 *   4. Chưa có snapshot → lưu làm MỐC. orders/create/updated/edited: không sinh sự kiện (không có "trước");
 *      huỷ / hoàn / giữ / nhả: VẪN ghi sự kiện (đó là một việc đã xảy ra), delta = null vì không biết tổng trước.
 *   5. So với snapshot (OrderDiff) + so tổng. Không đổi gì:
 *        - orders/updated → bỏ qua;
 *        - orders/edited, huỷ, hoàn → orders/updated của CÙNG thao tác đã lỡ ghi trước → đổi loại đợt đó (relabel);
 *        - huỷ / hoàn / giữ / nhả không có đợt để đổi → vẫn ghi sự kiện (delta = 0 nếu tổng không đổi).
 *   6. Ghi trong MỘT transaction: hồ sơ khách (BE-5) + 1 sự kiện tổng (order_total + delta + `after` riêng
 *      của loại, vd lý do huỷ / số tiền hoàn) + các sự kiện chi tiết cùng batch_id, rồi ghi đè snapshot.
 *
 *   7. Shop đã bật "ghi tóm tắt lên Shopify" → xếp job ghi metafield của đơn (BE-8).
 *
 * QUY TẮC TIỀN (BE-4/BE-6): delta luôn = tổng sau − tổng trong snapshot, với đơn đã huỷ tính tổng = 0.
 * → Cộng mọi delta của một đơn = tổng hiện tại − tổng lúc mốc. Huỷ rồi hoàn tiền không bị trừ hai lần.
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
        private readonly OrderHistorySettings $settings,
    ) {}

    /**
     * @param  string|null  $signalUpdatedAt  updated_at trong payload orders/updated — để bỏ qua webhook cũ
     * @param  OrderEventType  $type  loại sự kiện TỔNG của đợt
     * @param  ActorType  $actorType  ai gây ra thay đổi — chỉ orders/edited cho biết (BE-4)
     * @param  string|null  $actorId  GID của StaffMember / App
     * @param  array<string, mixed>|null  $details  ghi vào `after` của sự kiện tổng, vd ['reason' => 'customer']
     * @param  string|null  $headline  câu mở đầu summary, vd "Huỷ đơn (lý do: customer)"
     * @return OrderEvent|null sự kiện tổng của đợt vừa ghi (hoặc vừa đổi loại), null nếu không ghi gì
     */
    public function record(
        User $shop,
        int $orderId,
        ?string $signalUpdatedAt = null,
        OrderEventType $type = OrderEventType::OrderUpdated,
        ActorType $actorType = ActorType::Unknown,
        ?string $actorId = null,
        ?array $details = null,
        ?string $headline = null,
    ): ?OrderEvent {
        $event = new PendingEvent($type, $actorType, $actorId, $details, $headline);

        $summary = Cache::lock("order-history:{$shop->id}:{$orderId}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, fn () => $this->recordLocked($shop, $orderId, $signalUpdatedAt, $event));

        // BE-8: có đợt mới (hoặc vừa đổi loại) và shop đã bật → ghi tóm tắt lên metafield của đơn.
        // Dispatch SAU khi transaction đã commit và khoá đã nhả: job đọc DB thấy đúng dữ liệu mới.
        if ($summary !== null && $this->settings->syncEnabled($shop)) {
            SyncOrderHistoryToShopifyJob::dispatch($shop->id, $orderId);
        }

        return $summary;
    }

    private function recordLocked(User $shop, int $orderId, ?string $signalUpdatedAt, PendingEvent $event): ?OrderEvent
    {
        $snapshot = OrderSnapshot::where('user_id', $shop->id)->where('order_id', $orderId)->first();

        if ($snapshot?->source_updated_at && $signalUpdatedAt && ! $event->type->isStatusEvent()
            && CarbonImmutable::parse($signalUpdatedAt)->lessThanOrEqualTo($snapshot->source_updated_at)) {
            // Snapshot đã mới bằng/hơn trạng thái webhook này mô tả → không có gì mới
            return $this->skip($shop, $orderId, 'stale webhook');
        }

        $state = $this->fetcher->fetch($shop, $orderId);
        if ($state === null) {
            return $this->skip($shop, $orderId, 'order not found');
        }
        $state = $this->countCancelledAsZero($state);

        if ($snapshot === null) {
            if (! $event->type->isStatusEvent()) {
                $this->saveSnapshot($shop, $orderId, $state);
                Log::info('order_history.baseline', ['shop' => $shop->name, 'order_id' => $orderId]);

                return null;
            }

            return $this->writeBatch($shop, $orderId, $state, [], null, $event);
        }

        $changes = $this->diff->changes($snapshot->state, $state);
        $totalChanged = ! OrderDiff::sameMoney($snapshot->order_total, $state['total']);

        if ($changes === [] && ! $totalChanged) {
            $this->saveSnapshot($shop, $orderId, $state); // cập nhật source_updated_at

            if ($event->type === OrderEventType::OrderUpdated) {
                return $this->skip($shop, $orderId, 'no tracked change');
            }
            if ($relabelled = $this->relabelRecentBatch($shop, $orderId, $event)) {
                return $relabelled;
            }
            if (! $event->type->isStatusEvent()) {
                return $this->skip($shop, $orderId, 'edit with no tracked change');
            }
        }

        return $this->writeBatch($shop, $orderId, $state, $changes, $snapshot->order_total, $event);
    }

    /**
     * @param  list<array{type: OrderEventType, before: array|null, after: array|null, summary: string}>  $changes
     * @param  string|null  $oldTotal  tổng trong snapshot; null = chưa có mốc → delta null
     */
    private function writeBatch(User $shop, int $orderId, array $state, array $changes, ?string $oldTotal, PendingEvent $event): OrderEvent
    {
        $summary = DB::transaction(function () use ($shop, $orderId, $state, $changes, $oldTotal, $event) {
            $batch = [
                'user_id' => $shop->id,
                'batch_id' => (string) Str::uuid(),
                'order_id' => $orderId,
                'order_name' => $state['name'],
                'actor_type' => $event->actorType,
                'actor_id' => $event->actorId,
                // BE-5: hồ sơ khách tạo/cập nhật trong CÙNG transaction → rollback thì không để lại hồ sơ mồ côi
                'customer_id' => $this->customers->sync($shop, $state['customer'] ?? null),
                'occurred_at' => $state['updated_at'] ? CarbonImmutable::parse($state['updated_at']) : now(),
            ];

            $summary = OrderEvent::create($batch + [
                'type' => $event->type,
                'summary' => $this->summaryText($event->headline, $changes, $oldTotal, $state['total']),
                'after' => $event->details,
                'order_total' => $state['total'],
                'delta' => $this->delta($oldTotal, $state['total']),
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
            'type' => $event->type->value,
            'types' => array_map(fn ($c) => $c['type']->value, $changes),
        ]);

        return $summary;
    }

    /**
     * Webhook riêng (edited / cancelled / refund) tới SAU orders/updated của cùng thao tác: đợt đã bị ghi là
     * order_updated → đổi đợt GẦN NHẤT (ghi trong config('order-history.relabel_window_seconds')) sang đúng loại,
     * gắn người thao tác + `after` riêng, thay summary — tiền giữ nguyên. Chỉ đổi đợt "trông giống" thao tác đó,
     * để không nhận nhầm một lần đổi ghi chú ngay trước:
     *   - huỷ: đợt phải đưa tổng về 0;
     *   - hoàn tiền: đợt chỉ được có giảm số lượng / xoá dòng (hoàn hàng làm currentQuantity giảm);
     *   - sửa đơn: không ràng buộc (sửa đơn có thể đổi gần như mọi thứ).
     * Giữ / nhả giao hàng không bao giờ relabel: chúng không làm đổi trường nào được theo dõi.
     */
    private function relabelRecentBatch(User $shop, int $orderId, PendingEvent $event): ?OrderEvent
    {
        if (! in_array($event->type, [OrderEventType::OrderEdited, OrderEventType::OrderCancelled, OrderEventType::RefundCreated], true)) {
            return null;
        }

        $summary = OrderEvent::with('children')
            ->where('user_id', $shop->id)
            ->where('order_id', $orderId)
            ->whereNull('parent_id')
            ->where('type', OrderEventType::OrderUpdated)
            ->where('created_at', '>=', now()->subSeconds((int) config('order-history.relabel_window_seconds')))
            ->latest('id')
            ->first();

        $fits = match ($event->type) {
            OrderEventType::OrderCancelled => $summary !== null && OrderDiff::sameMoney($summary->order_total, '0'),
            OrderEventType::RefundCreated => $summary !== null && $summary->children->every(
                fn (OrderEvent $c) => in_array($c->type, [OrderEventType::LineItemChanged, OrderEventType::LineItemRemoved], true)),
            default => $summary !== null,
        };
        if (! $fits) {
            return null;
        }

        DB::transaction(function () use ($summary, $event) {
            OrderEvent::where('batch_id', $summary->batch_id)
                ->update(['actor_type' => $event->actorType, 'actor_id' => $event->actorId]);

            $summary->update([
                'type' => $event->type,
                'after' => $event->details,
                'summary' => $event->headline === null ? $summary->summary : Str::limit(
                    implode(' · ', array_filter([$event->headline, $summary->children->pluck('summary')->implode(', ')])), 250),
            ]);
        });

        Log::info('order_history.relabelled', [
            'shop' => $shop->name, 'order_id' => $orderId, 'batch_id' => $summary->batch_id, 'type' => $event->type->value,
        ]);

        return $summary->fresh();
    }

    /** Đơn đã huỷ không còn giá trị: tổng (cả tiền shop lẫn tiền khách) tính là 0. */
    private function countCancelledAsZero(array $state): array
    {
        if (! empty($state['cancelled_at'])) {
            $state['total'] = '0';
            $state['presentment_total'] = '0';
        }

        return $state;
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

    private function skip(User $shop, int $orderId, string $reason): null
    {
        Log::info('order_history.skipped', ['shop' => $shop->name, 'order_id' => $orderId, 'reason' => $reason]);

        return null;
    }

    /** Tổng mới − tổng cũ, dạng chuỗi decimal. Không biết tổng cũ → null (không đoán). */
    private function delta(?string $old, ?string $new): ?string
    {
        if ($old === null || $new === null) {
            return null;
        }

        return (string) BigDecimal::of($new)->minus(BigDecimal::of($old));
    }

    private function summaryText(?string $headline, array $changes, ?string $oldTotal, ?string $newTotal): string
    {
        $details = implode(', ', array_column($changes, 'summary'));

        if ($headline !== null) {
            return Str::limit(implode(' · ', array_filter([$headline, $details])), 250);
        }
        if ($changes === []) {
            // vd đổi phí ship / giảm giá: chỉ tổng thay đổi
            return 'Tổng đơn '.OrderDiff::displayMoney($oldTotal).' → '.OrderDiff::displayMoney($newTotal);
        }

        return Str::limit($details, 250);
    }
}
