<?php

namespace App\Console\Commands;

use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Jobs\Webhooks\ShopRedactJob;
use App\Models\GdprRequest;
use App\Models\ShopProfile;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Lưới an toàn cho shop/redact: xoá dữ liệu các shop đã gỡ app quá N ngày (mặc định 30)
 * mà vẫn còn dữ liệu — vì webhook shop/redact không tới, bị lỗi, hay app đang sập lúc đó.
 * Chạy hằng ngày bằng scheduler (routes/console.php).
 *
 * Mỗi shop bị xoá ghi một dòng gdpr_requests (topic "shop/redact", webhook_id "purge:<domain>:<ngày>")
 * để có cùng bằng chứng như khi xoá qua webhook.
 */
class PurgeUninstalledShops extends Command
{
    protected $signature = 'gdpr:purge-uninstalled {--days=30 : Gỡ app quá bao nhiêu ngày thì xoá} {--dry-run : Chỉ liệt kê, không xoá}';

    protected $description = 'Xoá dữ liệu các shop đã gỡ app quá N ngày (dự phòng cho webhook shop/redact)';

    public function handle(DataSourceRegistry $registry): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));

        // Shop đã gỡ (soft-deleted) từ trước mốc → chưa cài lại suốt N ngày
        $shops = User::onlyTrashed()->where('deleted_at', '<', $cutoff)->get(['id', 'name']);

        if ($shops->isEmpty()) {
            $this->info('Không có shop nào cần xoá.');

            return self::SUCCESS;
        }

        foreach ($shops as $shop) {
            if ($this->option('dry-run')) {
                $this->line("[dry-run] sẽ xoá: {$shop->name}");

                continue;
            }

            // firstOrCreate: chạy lại trong cùng ngày (lần trước lỗi giữa chừng) dùng lại đúng dòng cũ
            $request = GdprRequest::firstOrCreate(['webhook_id' => 'purge:'.$shop->name.':'.now()->toDateString()], [
                'topic' => 'shop/redact',
                'shop_domain' => $shop->name,
                'shopify_shop_id' => ShopProfile::where('user_id', $shop->id)->value('shopify_shop_id'),
                'status' => GdprRequest::STATUS_PROCESSING,
                'received_at' => now(),
                'due_at' => now(),
            ]);

            $deleted = ShopRedactJob::redactShop(new GdprSubject($shop->name, $shop->id), $registry);
            $request->markCompleted(['deleted' => $deleted, 'source' => 'gdpr:purge-uninstalled']);

            $this->info("Đã xoá: {$shop->name}");
        }

        return self::SUCCESS;
    }
}
