<?php

namespace App\OrderHistory;

use App\Models\OrderHistorySetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * US5 · BE-8: đọc / đổi cài đặt lịch sử đơn của shop.
 */
class OrderHistorySettings
{
    public function __construct(private readonly OrderHistoryMetafield $metafield) {}

    /** Chưa có dòng nào → mặc định (tắt), không ghi DB chỉ vì đọc. */
    public function for(User $shop): OrderHistorySetting
    {
        return OrderHistorySetting::firstOrNew(['user_id' => $shop->id], ['sync_to_shopify' => false]);
    }

    public function syncEnabled(User $shop): bool
    {
        return (bool) OrderHistorySetting::where('user_id', $shop->id)->value('sync_to_shopify');
    }

    /**
     * Bật lần đầu → tạo metafield definition ngay để chủ shop ghim được luôn. Shopify lỗi lúc này KHÔNG làm
     * hỏng việc lưu cài đặt: metafield_definition_at vẫn null, job ghi metafield sẽ thử tạo lại.
     */
    public function setSync(User $shop, bool $enabled): OrderHistorySetting
    {
        $setting = $this->for($shop);
        $setting->sync_to_shopify = $enabled;
        $setting->save();

        if ($enabled && $setting->metafield_definition_at === null) {
            try {
                $this->ensureDefinition($shop, $setting);
            } catch (Throwable $e) {
                Log::warning('order_history.definition_deferred', ['shop' => $shop->name, 'error' => $e->getMessage()]);
            }
        }

        return $setting;
    }

    public function ensureDefinition(User $shop, ?OrderHistorySetting $setting = null): void
    {
        $setting ??= $this->for($shop);
        if ($setting->metafield_definition_at !== null) {
            return;
        }

        $this->metafield->createDefinition($shop);
        $setting->metafield_definition_at = now();
        $setting->save();
    }

    public function retentionDays(): int
    {
        return (int) config('order-history.retention_days');
    }
}
