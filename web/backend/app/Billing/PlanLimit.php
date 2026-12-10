<?php

namespace App\Billing;

/**
 * Các loại hạn mức một gói có thể đặt. Giá trị enum = khoá trong config/plans.php → 'limits'.
 * Dùng enum thay vì chuỗi để gõ sai tên hạn mức là lỗi ngay lúc viết code, không phải lúc chạy.
 */
enum PlanLimit: string
{
    case OrderEditsPerMonth = 'order_edits_per_month';
    case MaxItemsPerAction = 'max_items_per_action';
    case MaxVisibleOrders = 'max_visible_orders';
}
