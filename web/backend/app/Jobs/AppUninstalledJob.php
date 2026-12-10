<?php

namespace App\Jobs;

use App\Jobs\Concerns\RetriesWebhookJob;
use App\Models\ShopProfile;
use App\Models\User;
use App\Services\ShopInstallationChecker;
use App\Support\ShopCache;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Osiset\ShopifyApp\Actions\CancelCurrentPlan;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Contracts\Queries\Shop as IShopQuery;
use Osiset\ShopifyApp\Messaging\Jobs\AppUninstalledJob as BaseAppUninstalledJob;

/**
 * Xử lý webhook app/uninstalled — được ShopifyWebhookController dispatch từ POST /webhooks/app/uninstalled
 * (map trong App\Webhooks\WebhookTopics).
 *
 * Khi merchant gỡ app, token của mình đã bị Shopify thu hồi → không gọi được API nữa.
 * Việc cần làm (CHỈ dọn quyền truy cập, CHƯA xoá dữ liệu — xoá là việc của shop/redact 48h sau):
 *
 *   0. chặn sự kiện cũ: token hiện tại còn gọi được API → app đang cài (đã cài lại) → bỏ qua
 *   1. package: xoá access token + refresh token, soft-delete shop (billing cũ đã bỏ — App\Shopify\ShopCommand)
 *   2. xoá session Laravel của shop (nếu có)
 *   3. xoá cache của shop                                                         (ShopCache::flush)
 *   4. đánh dấu hồ sơ shop: uninstalled_at = now()
 *
 * Idempotent (chạy lại an toàn): job có thể chạy 2 lần (retry). Lần 2 parent không tìm thấy shop
 * (đã soft-delete) nên bỏ qua; bước 2–4 tự tìm cả shop đã soft-delete và chạy lại vô hại.
 *
 * ShouldBeEncrypted: payload (có email chủ shop) được mã hoá trong bảng jobs/failed_jobs.
 *
 * Cài lại app: package restore shop (InstallShop) + SyncShopProfileJob đặt uninstalled_at = null.
 */
class AppUninstalledJob extends BaseAppUninstalledJob implements ShouldBeEncrypted
{
    use RetriesWebhookJob;

    public function handle(
        IShopCommand $shopCommand,
        IShopQuery $shopQuery,
        CancelCurrentPlan $cancelCurrentPlanAction
    ): bool {
        // Lưu domain dạng chuỗi trước: parent đổi $this->domain thành object ShopDomain.
        $domain = (string) $this->domain;

        // 0) Chặn sự kiện CŨ: webhook gỡ app có thể tới muộn (Shopify retry tới 4h) SAU KHI shop đã cài lại.
        //    Nếu token đang lưu vẫn gọi được API → app đang được cài → bỏ qua, KHÔNG xoá token mới.
        $active = User::where('name', $domain)->first();
        if ($active !== null && app(ShopInstallationChecker::class)->isInstalled($active)) {
            Log::warning('shopify.app_uninstalled.stale_ignored', ['shop' => $domain]);

            return true;
        }

        // 1) Phần của package: token + plan + soft delete.
        parent::handle($shopCommand, $shopQuery, $cancelCurrentPlanAction);

        // Shop trong bảng users có name = domain; withTrashed vì bước 1 vừa soft-delete.
        $shop = User::withTrashed()->where('name', $domain)->first();

        if ($shop !== null) {
            DB::transaction(function () use ($shop) {
                // 2) Session Laravel gắn với shop. Hiện app xác thực bằng session token JWT
                //    nên thường không có dòng nào — xoá để chắc không còn phiên đăng nhập sót lại.
                DB::table('sessions')->where('user_id', $shop->id)->delete();

                // 4) Đánh dấu đã gỡ; giữ nguyên dữ liệu hồ sơ cho tới shop/redact.
                ShopProfile::where('user_id', $shop->id)
                    ->whereNull('uninstalled_at') // giữ thời điểm gỡ ĐẦU TIÊN nếu job chạy lại
                    ->update(['uninstalled_at' => now()]);
            });
        }

        // 3) Cache: theo domain, chạy cả khi không tìm thấy shop (không tốn gì, chắc chắn sạch).
        //    Đặt NGOÀI transaction: cache không rollback được, nên làm sau khi DB đã commit.
        ShopCache::flush($domain);

        Log::info('shopify.app_uninstalled', ['shop' => $domain, 'found' => $shop !== null]);

        return true;
    }
}
