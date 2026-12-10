/**
 * Hàm hiển thị cho gói cước. KHÔNG khai báo tên gói / hạn mức / giá ở đây:
 * mọi con số lấy từ GET /api/billing (nguồn duy nhất: web/backend/config/plans.php).
 */

export const PENDING_PLAN_KEY = 'billing.pending_plan';

export const formatNumber = (n) => Number(n).toLocaleString('vi-VN');

/** Hạn mức null = không giới hạn. */
export const formatLimit = (n) => (n === null ? 'Không giới hạn' : formatNumber(n));

export const formatPrice = (price) => (price === null ? 'Miễn phí' : `$${price.toFixed(2)} / 30 ngày`);

export const formatDate = (iso) => new Date(iso).toLocaleDateString('vi-VN');

export const formatDateTime = (iso) =>
    new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' });

export const limitRows = (limits) => [
    ['Lượt sửa đơn / tháng', formatLimit(limits.order_edits_per_month)],
    ['Items mỗi lần thao tác', formatLimit(limits.max_items_per_action)],
    ['Đơn hàng gần nhất được xem', formatLimit(limits.max_visible_orders)],
];

/** 'unlimited' | 'exceeded' | 'warning' | 'normal' */
export function usageStatus(usage) {
    if (usage.limit === null) return 'unlimited';
    if (usage.exceeded) return 'exceeded';
    return usage.warning ? 'warning' : 'normal';
}

/** Gói gần nhất phía trên có nhiều lượt hơn gói hiện tại (plans[] đã xếp từ thấp lên cao). */
export function nextPlan(plans) {
    const index = plans.findIndex((p) => p.current);
    const max = plans[index]?.limits.order_edits_per_month;
    if (max === null || max === undefined) return null;

    return (
        plans.slice(index + 1).find((p) => p.limits.order_edits_per_month === null || p.limits.order_edits_per_month > max) ?? null
    );
}
