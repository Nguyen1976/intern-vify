<?php

namespace App\Jobs\Webhooks;

use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopProfileSyncService;
use App\Support\ShopCache;
use Illuminate\Support\Facades\Log;

/**
 * Webhook shop/update — thông tin shop thay đổi (tên, email, tiền tệ, múi giờ, địa chỉ, gói Shopify...).
 *
 * Payload có đủ dữ liệu shop, nhưng vẫn ĐỒNG BỘ LẠI QUA GRAPHQL (quyết định đã chốt):
 *  - một nguồn sự thật, một chỗ ánh xạ dữ liệu (ShopProfileSyncService) — dùng chung với lúc cài app
 *    và app/scopes_update; payload REST của webhook đặt tên trường khác GraphQL (snake_case, khác cấu trúc);
 *  - webhook có thể tới trễ/sai thứ tự → hỏi Shopify luôn lấy được trạng thái MỚI NHẤT.
 *
 * Việc riêng của topic này: tiền tệ / định dạng tiền đổi → cache giá cũ (vd danh sách sản phẩm) sai → xoá cache shop.
 */
class ShopUpdateJob extends WebhookJob
{
    public function handle(ShopProfileSyncService $service): void
    {
        $shop = User::where('name', $this->domain)->first();

        if ($shop === null) {
            Log::info('shopify.shop_update.ignored', ['shop' => $this->domain, 'reason' => 'shop not installed']);

            return;
        }

        $before = ShopProfile::where('user_id', $shop->id)->first(['currency_code', 'money_format']);

        $profile = $this->releaseIfThrottled(fn () => $service->sync($shop));
        if ($profile === null) {
            return; // bị throttle → đã release, chạy lại sau
        }

        $currencyChanged = $before !== null && (
            $before->currency_code !== $profile->currency_code
            || $before->money_format !== $profile->money_format
        );

        if ($currencyChanged) {
            ShopCache::flush($this->domain);
        }

        Log::info('shopify.shop_update', [
            'shop' => $this->domain,
            'changed' => array_keys($profile->getChanges()), // các cột thực sự đổi trong lần đồng bộ này
            'cache_flushed' => $currencyChanged,
        ]);
    }
}
