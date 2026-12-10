<?php

namespace App\Console\Commands;

use App\Billing\ShopifyPlanSync;
use App\Models\User;
use App\Support\ShopifyDomain;
use Illuminate\Console\Command;

/**
 * php artisan plan:sync shop-a.myshopify.com
 *
 * Hỏi Shopify gói đang trả tiền của shop và ghi vào shop_plans ngay — kể cả khi đang có gói đặt tay
 * (plan:set), tức là "trả shop về gói thật". Chỉ ĐỌC từ Shopify nên dùng được ở mọi môi trường.
 */
class SyncShopPlan extends Command
{
    protected $signature = 'plan:sync {shop : Domain shop, vd shop-a hoặc shop-a.myshopify.com}';

    protected $description = 'Đồng bộ gói cước của shop từ Shopify (bỏ gói đặt tay nếu có)';

    public function handle(ShopifyPlanSync $sync): int
    {
        $domain = ShopifyDomain::normalize($this->argument('shop'));
        $shop = $domain ? User::where('name', $domain)->first() : null;

        if ($shop === null || blank($shop->password)) {
            $this->error("Không tìm thấy shop đang cài app: {$this->argument('shop')}");

            return self::FAILURE;
        }

        $record = $sync->sync($shop, force: true);

        $this->info("{$shop->name}: {$record->plan->label()} (nguồn: {$record->source->value})");
        $this->line('Subscription: '.($record->shopify_subscription_id ?? '— (không có gói trả phí)'));

        return self::SUCCESS;
    }
}
