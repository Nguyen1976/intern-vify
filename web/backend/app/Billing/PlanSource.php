<?php

namespace App\Billing;

/** Ai đã đặt gói hiện tại của shop (cột shop_plans.source). */
enum PlanSource: string
{
    /** Chưa ai đặt — shop đang ở gói mặc định. */
    case Default = 'default';

    /** Đặt tay bằng `php artisan plan:set` — nguồn gói TẠM khi phát triển. */
    case Manual = 'manual';

    /** Đồng bộ từ Shopify App Pricing (US2). */
    case Shopify = 'shopify';
}
