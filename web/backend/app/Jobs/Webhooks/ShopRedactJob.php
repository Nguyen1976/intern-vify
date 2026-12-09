<?php

namespace App\Jobs\Webhooks;

use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Models\GdprRequest;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Webhook shop/redact — Shopify gửi ~48h sau khi shop gỡ app (và KHÔNG cài lại):
 * xoá TOÀN BỘ dữ liệu của shop. Payload: shop_id, shop_domain.
 *
 * Quyết định đã chốt: xoá NGAY khi nhận (không đợi), + lệnh dự phòng gdpr:purge-uninstalled chạy hằng ngày
 * xoá các shop đã gỡ quá 30 ngày mà vì lý do nào đó chưa được xoá (webhook không tới, job lỗi...).
 *
 * Xoá CỨNG qua mọi nguồn (DataSourceRegistry, shop_record đứng cuối) — soft delete chưa phải là xoá.
 * gdpr_requests của shop được GIỮ (chỉ có domain + id) làm bằng chứng đã xoá.
 */
class ShopRedactJob extends GdprJob
{
    protected function topic(): string
    {
        return 'shop/redact';
    }

    protected function process(GdprRequest $request, GdprSubject $subject, DataSourceRegistry $registry): array
    {
        // Chốt an toàn: shop đang cài (bản ghi chưa soft-delete) → KHÔNG xoá.
        // Shopify chỉ gửi shop/redact khi shop không cài lại, nhưng webhook có thể tới trễ đúng lúc vừa cài lại.
        if (User::where('name', $subject->shopDomain)->exists()) {
            Log::warning('shopify.gdpr.shop_redact.skipped_installed', ['shop' => $subject->shopDomain]);

            return ['skipped' => 'shop is installed'];
        }

        return ['deleted' => self::redactShop($subject, $registry)];
    }

    /**
     * Xoá toàn bộ dữ liệu một shop qua mọi nguồn. Dùng chung cho webhook và lệnh dự phòng 30 ngày.
     *
     * @return array<string, int> số bản ghi đã xoá theo từng nguồn
     */
    public static function redactShop(GdprSubject $subject, DataSourceRegistry $registry): array
    {
        $deleted = [];
        foreach ($registry->all() as $source) {
            $deleted[$source->name()] = $source->redactShop($subject);
        }

        Log::info('shopify.gdpr.shop_redacted', ['shop' => $subject->shopDomain, 'deleted' => array_filter($deleted)]);

        return $deleted;
    }
}
