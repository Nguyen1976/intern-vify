<?php

namespace App\Jobs;

use App\Jobs\Concerns\RetriesWebhookJob;
use App\Models\User;
use App\OrderHistory\OrderHistoryMetafield;
use App\OrderHistory\OrderHistorySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * US5 · BE-8: ghi tóm tắt lịch sử của MỘT đơn lên metafield trên Shopify (khi shop đã bật).
 *
 * Job đọc lại DB lúc chạy, nên chỉ cần một job đang chờ cho mỗi đơn: ShouldBeUniqueUntilProcessing bỏ qua
 * job trùng khi đã có job chờ; job đã BẮT ĐẦU chạy thì job mới vẫn được xếp (để không lỡ đợt vừa ghi).
 *
 * Không vòng lặp: metafieldsSet có thể làm Shopify bắn orders/updated, nhưng diff không theo dõi metafield
 * → không sinh sự kiện → không dispatch job này lần nữa.
 */
class SyncOrderHistoryToShopifyJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RetriesWebhookJob;

    /** Khoá chống trùng tự hết sau chừng này giây (phòng job chờ bị mất). */
    public int $uniqueFor = 300;

    public function __construct(public int $shopId, public int $orderId) {}

    public function uniqueId(): string
    {
        return "{$this->shopId}:{$this->orderId}";
    }

    public function handle(OrderHistorySettings $settings, OrderHistoryMetafield $metafield): void
    {
        $shop = User::find($this->shopId);
        if ($shop === null || ! $settings->syncEnabled($shop)) {
            return; // shop đã gỡ app / vừa tắt tuỳ chọn
        }

        $this->releaseIfThrottled(function () use ($shop, $settings, $metafield) {
            $settings->ensureDefinition($shop); // lần bật trước Shopify lỗi → tạo bù ở đây

            return $metafield->write($shop, $this->orderId);
        });
    }
}
