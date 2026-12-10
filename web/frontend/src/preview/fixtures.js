/**
 * Dữ liệu GIẢ cho trang xem thử, đúng hình dạng GET /api/billing và lỗi 402.
 * Số hạn mức/giá chép từ web/backend/config/plans.php tại thời điểm viết; app thật KHÔNG dùng file này.
 */
const limits = (edits, items, orders) => ({
    order_edits_per_month: edits,
    max_items_per_action: items,
    max_visible_orders: orders,
});

const PLANS = [
    { key: 'free', name: 'Free', price: null, limits: limits(50, 10, 50) },
    { key: 'starter', name: 'Starter', price: 9.99, limits: limits(250, null, null) },
    { key: 'pro', name: 'Pro', price: 29.99, limits: limits(1000, null, null) },
    { key: 'enterprise', name: 'Enterprise', price: 99.99, limits: limits(null, null, null) },
];

export function billing(key, used, source = key === 'free' ? 'default' : 'shopify') {
    const plan = PLANS.find((p) => p.key === key);
    const max = plan.limits.order_edits_per_month;
    const percent = max === null ? null : Math.floor((used * 100) / max);

    return {
        plan: { ...plan, source, synced_at: '2026-12-10T08:00:00+00:00' },
        usage: {
            order_edits_per_month: {
                used,
                limit: max,
                remaining: max === null ? null : Math.max(0, max - used),
                percent,
                warning: percent !== null && percent >= 80,
                exceeded: max !== null && used >= max,
                period_start: '2026-12-01T00:00:00+00:00',
                period_end: '2027-01-01T00:00:00+00:00',
            },
        },
        warn_at_percent: 80,
        upgrade_url: '/billing',
        plans: PLANS.map((p) => ({ ...p, current: p.key === key })),
    };
}

export const QUOTA_ERROR = {
    message:
        'Gói Free chỉ cho phép tối đa 50 lượt chỉnh sửa đơn hàng mỗi tháng. Bạn đã dùng 50/50. Nâng cấp gói để tiếp tục hoặc chờ sang kỳ mới.',
    code: 'plan_limit_exceeded',
    limit: 'order_edits_per_month',
    plan: { key: 'free', name: 'Free' },
    max: 50,
    requested: 1,
    used: 50,
    resets_at: '2027-01-01T00:00:00+00:00',
    upgrade_url: '/billing',
};

export const ITEMS_ERROR = {
    message:
        'Gói Free chỉ cho phép tối đa 10 items trong một lần thao tác, bạn đang yêu cầu 12. Hãy giảm số lượng hoặc nâng cấp gói.',
    code: 'plan_limit_exceeded',
    limit: 'max_items_per_action',
    plan: { key: 'free', name: 'Free' },
    max: 10,
    requested: 12,
    upgrade_url: '/billing',
};
