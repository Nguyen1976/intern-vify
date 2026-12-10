<?php

namespace App\Jobs\Webhooks;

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
 * Đồng bộ xong thì LUÔN làm mới cache của shop (US3: "cập nhật thông tin cửa hàng mới nhất và làm mới bộ nhớ đệm").
 * Không chỉ tiền tệ: tên shop, múi giờ, email... đều có thể đang nằm trong dữ liệu đã cache.
 * Chi phí gần như bằng 0 — flush() chỉ tăng số version; lần đọc kế tiếp gọi lại Shopify một lần.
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

        $profile = $this->releaseIfThrottled(fn () => $service->sync($shop));
        if ($profile === null) {
            return; // bị throttle → đã release, chạy lại sau (chưa flush: dữ liệu chưa đổi)
        }

        // Sau khi hồ sơ đã là bản mới nhất mới flush: lần đọc tiếp theo sẽ dựng lại cache từ dữ liệu mới.
        ShopCache::flush($this->domain);

        Log::info('shopify.shop_update', [
            'shop' => $this->domain,
            'changed' => array_keys($profile->getChanges()), // các cột thực sự đổi trong lần đồng bộ này
            'cache_flushed' => true,
        ]);
    }
}
