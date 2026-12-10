<?php

namespace App\Console\Commands;

use App\Billing\Plan;
use App\Billing\PlanSource;
use App\Billing\ShopPlans;
use App\Models\User;
use App\Support\ShopifyDomain;
use Illuminate\Console\Command;

/**
 * Đặt gói TAY để thử khi phát triển (production lấy gói từ Shopify — ShopifyPlanSync):
 *   php artisan plan:set shop-a.myshopify.com pro
 *   php artisan plan:set shop-a              (không nhập gói → chỉ xem gói hiện tại)
 *
 * Chỉ chạy khi config('plans.allow_manual_override') = true (mặc định: chỉ môi trường local).
 * Cố ý KHÔNG có API/HTTP tương đương: nếu có, chủ shop có thể tự nâng gói miễn phí.
 */
class SetShopPlan extends Command
{
    protected $signature = 'plan:set
        {shop : Tên miền shop (vd my-store.myshopify.com hoặc my-store)}
        {plan? : free | starter | pro | enterprise (bỏ trống để chỉ xem)}';

    protected $description = '[Chỉ dùng khi phát triển] Xem hoặc đặt tay gói cước cho một shop';

    public function handle(ShopPlans $plans): int
    {
        $domain = ShopifyDomain::normalize($this->argument('shop'));
        $shop = $domain ? User::where('name', $domain)->first() : null;

        if ($shop === null) {
            $this->error("Không tìm thấy shop đang cài app: {$this->argument('shop')}");

            return self::FAILURE;
        }

        $planArg = $this->argument('plan');

        if ($planArg === null) {
            $this->showCurrent($shop, $plans);

            return self::SUCCESS;
        }

        if (! config('plans.allow_manual_override')) {
            $this->error('Đặt gói bằng tay bị tắt ở môi trường này (PLANS_ALLOW_MANUAL_OVERRIDE=false).');
            $this->line('Ở production, gói chỉ được đổi qua Shopify (chủ shop duyệt charge).');

            return self::FAILURE;
        }

        $plan = Plan::tryFrom(strtolower(trim((string) $planArg)));
        if ($plan === null) {
            $this->error("Gói không hợp lệ: {$planArg}. Chọn một trong: ".implode(', ', array_map(fn (Plan $p) => $p->value, Plan::cases())));

            return self::FAILURE;
        }

        $before = $plans->current($shop);
        $plans->set($shop, $plan, PlanSource::Manual);

        $this->info("{$shop->name}: {$before->label()} → {$plan->label()}");
        $this->showCurrent($shop, $plans);
        $this->line('Gói đặt tay được giữ (đồng bộ Shopify bỏ qua) cho tới khi chạy: php artisan plan:sync '.$shop->name);

        return self::SUCCESS;
    }

    private function showCurrent(User $shop, ShopPlans $plans): void
    {
        $record = $plans->record($shop);
        $plan = $record->plan;

        $this->table(['Shop', 'Gói', 'Nguồn', 'Lượt sửa/tháng', 'Items/lần', 'Đơn được xem'], [[
            $shop->name,
            $plan->label(),
            $record->source->value,
            ...array_map(fn ($v) => $v ?? 'không giới hạn', array_values($plan->toArray()['limits'])),
        ]]);
    }
}
