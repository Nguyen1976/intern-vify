<?php

namespace App\Billing;

/**
 * Các loại hạn mức một gói có thể đặt. Giá trị enum = khoá trong config/plans.php → 'limits'.
 * Dùng enum thay vì chuỗi để gõ sai tên hạn mức là lỗi ngay lúc viết code, không phải lúc chạy.
 *
 * Có 2 kiểu hạn mức, xử lý khác nhau:
 *   - ĐẾM THEO KỲ (metered): cộng dồn trong kỳ, hết kỳ về 0 → Entitlements::consume()/refund()
 *       vd order_edits_per_month: mỗi lượt sửa đơn trừ 1, tháng sau đếm lại.
 *   - THEO TỪNG LẦN (per-action / trần cố định): chỉ so sánh 1 con số, không đếm gì cả
 *       → Entitlements::ensureWithin() hoặc Entitlements::limit()
 *       vd max_items_per_action: chọn 12 items một lần với gói Free (tối đa 10) → chặn.
 */
enum PlanLimit: string
{
    case OrderEditsPerMonth = 'order_edits_per_month';
    case MaxItemsPerAction = 'max_items_per_action';
    case MaxVisibleOrders = 'max_visible_orders';

    /** true = hạn mức đếm theo kỳ (cần bảng plan_usages). */
    public function isMetered(): bool
    {
        return $this === self::OrderEditsPerMonth;
    }

    /** Tên dễ đọc, dùng trong thông báo lỗi trả cho người dùng. */
    public function label(): string
    {
        return match ($this) {
            self::OrderEditsPerMonth => 'lượt chỉnh sửa đơn hàng mỗi tháng',
            self::MaxItemsPerAction => 'items trong một lần thao tác',
            self::MaxVisibleOrders => 'đơn hàng gần nhất được xem',
        };
    }
}
