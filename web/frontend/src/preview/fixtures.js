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

/* ───────────── US5 · Lịch sử đơn — đúng hình dạng diagram/us5/04-dashboard-api ───────────── */

/** Chép từ enum OrderEventType (backend) — app thật luôn đọc GET /api/order-events/types. */
export const ORDER_EVENT_TYPES = [
    { value: 'order_edited', label: 'Chỉnh sửa đơn' },
    { value: 'order_updated', label: 'Cập nhật đơn' },
    { value: 'order_cancelled', label: 'Huỷ đơn' },
    { value: 'refund_created', label: 'Hoàn tiền' },
    { value: 'fulfillment_held', label: 'Giữ giao hàng' },
    { value: 'fulfillment_released', label: 'Nhả giao hàng' },
    { value: 'line_item_added', label: 'Thêm sản phẩm' },
    { value: 'line_item_removed', label: 'Xoá sản phẩm' },
    { value: 'line_item_changed', label: 'Sửa số lượng / giá' },
    { value: 'variant_changed', label: 'Đổi biến thể' },
    { value: 'shipping_address_changed', label: 'Đổi địa chỉ giao hàng' },
    { value: 'email_changed', label: 'Đổi email' },
    { value: 'note_changed', label: 'Sửa ghi chú' },
];

const CUSTOMER_A = { id: 31, name: 'Nguyễn Văn A', email: 'a@example.com' };
const CUSTOMER_B = { id: 32, name: 'Trần Thị B', email: 'b@example.com' };

const batch = (id, order, type, summary, total, delta, occurredAt, extra = {}) => ({
    id,
    batch_id: `b-${id}`,
    order_id: `gid://shopify/Order/${order.id}`,
    order_name: order.name,
    type,
    summary,
    before: null,
    after: null,
    order_total: total,
    delta,
    currency: 'VND',
    presentment_total: total,
    presentment_currency: 'VND',
    actor: { type: 'staff', id: 'gid://shopify/StaffMember/77' },
    customer: CUSTOMER_A,
    occurred_at: occurredAt,
    children: [],
    ...extra,
});

const O1042 = { id: 5550001, name: '#1042' };
const O1043 = { id: 5550002, name: '#1043' };
const O1050 = { id: 5550010, name: '#1050' };

export const ORDER_EVENTS = [
    batch(901, O1042, 'order_edited', 'Thêm 1 × Áo thun (M), xoá 1 × Mũ', '385000.000', '85000.000', '2026-12-13T03:12:44+00:00', {
        children: [
            {
                id: 902,
                type: 'line_item_added',
                summary: 'Thêm 1 × Áo thun (M)',
                before: null,
                after: { title: 'Áo thun', variant: 'M', variant_id: 1, quantity: 1, price: '150000.000' },
            },
            {
                id: 903,
                type: 'line_item_removed',
                summary: 'Xoá 1 × Mũ',
                before: { title: 'Mũ', variant: null, variant_id: 2, quantity: 1, price: '65000.000' },
                after: null,
            },
        ],
    }),
    batch(904, O1043, 'order_cancelled', 'Huỷ đơn (lý do: customer)', '0.000', '-420000.000', '2026-12-12T09:30:00+00:00', {
        after: { reason: 'customer' },
        customer: CUSTOMER_B,
    }),
    batch(905, O1042, 'order_updated', 'Đổi địa chỉ giao hàng, Đổi email', '300000.000', '0.000', '2026-12-11T07:05:00+00:00', {
        actor: { type: 'unknown', id: null },
        children: [
            {
                id: 906,
                type: 'shipping_address_changed',
                summary: 'Đổi địa chỉ giao hàng',
                before: { name: 'Nguyễn Văn A', address1: '12 Lê Lợi', city: 'Hà Nội', zip: '100000', country: 'VN' },
                after: { name: 'Nguyễn Văn A', address1: '45 Trần Phú', city: 'Đà Nẵng', zip: '550000', country: 'VN' },
            },
            { id: 907, type: 'email_changed', summary: 'Đổi email', before: { email: 'a@old.vn' }, after: { email: 'a@example.com' } },
        ],
    }),
    batch(908, O1050, 'order_edited', 'Áo khoác: số lượng 1 → 3', '74.85', '49.90', '2026-12-10T15:45:00+00:00', {
        currency: 'USD',
        presentment_total: '1850000.00',
        presentment_currency: 'VND',
        actor: { type: 'app', id: 'gid://shopify/App/123' },
        customer: null,
        children: [
            {
                id: 909,
                type: 'line_item_changed',
                summary: 'Áo khoác: số lượng 1 → 3',
                before: { title: 'Áo khoác', variant: 'L', variant_id: 5, quantity: 1, price: '24.95' },
                after: { title: 'Áo khoác', variant: 'L', variant_id: 5, quantity: 3, price: '24.95' },
            },
        ],
    }),
    batch(910, O1043, 'refund_created', 'Hoàn tiền: Quần jean', '250000.000', '-170000.000', '2026-12-09T02:00:00+00:00', {
        customer: CUSTOMER_B,
        actor: { type: 'system', id: null },
    }),
    batch(911, O1042, 'fulfillment_held', 'Giữ giao hàng', '300000.000', '0.000', '2026-12-08T11:20:00+00:00'),
];

export const ORDER_HISTORY_SETTINGS = { sync_to_shopify: false, retention_days: 90 };
