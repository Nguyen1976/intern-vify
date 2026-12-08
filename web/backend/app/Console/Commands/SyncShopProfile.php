<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ShopProfileSyncService;
use Illuminate\Console\Command;

class SyncShopProfile extends Command
{
    protected $signature = 'shop:sync {domain? : xxx.myshopify.com, bỏ trống để đồng bộ tất cả}';
    protected $description = 'Đồng bộ hồ sơ shop từ Shopify về bảng shop_profiles';

    public function handle(ShopProfileSyncService $service): int
    {
        $query = User::query()->whereNotNull('password');
        if ($domain = $this->argument('domain')) {
            $query->where('name', $domain);
        }

        $shops = $query->get();
        if ($shops->isEmpty()) {
            $this->error('Không tìm thấy shop nào');
            return self::FAILURE;
        }

        foreach ($shops as $shop) {
            try {
                $profile = $service->sync($shop);
                $this->info("✔ {$shop->name}: {$profile->name} | {$profile->currency_code} | {$profile->iana_timezone}");
            } catch (\Throwable $e) {
                $this->error("✘ {$shop->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}