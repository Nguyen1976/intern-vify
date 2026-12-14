/**
 * Hàm hiển thị cho lịch sử đơn (US5). KHÔNG khai báo danh sách loại sự kiện / tên loại ở đây:
 * tên loại luôn lấy từ GET /api/order-events/types (enum OrderEventType của backend) → Dashboard,
 * bộ lọc và DB khớp nhau (TC3). Hợp đồng JSON: diagram/us5/04-dashboard-api.
 */

/** Bộ lọc trên URL — dán link là ra đúng màn đang xem. */
export const FILTER_KEYS = ['order', 'customer', 'from', 'to'];

export function readFilters(params) {
    const page = Number(params.get('page'));
    return {
        type: params.getAll('type'),
        order: params.get('order') ?? '',
        customer: params.get('customer') ?? '',
        from: params.get('from') ?? '',
        to: params.get('to') ?? '',
        page: Number.isInteger(page) && page > 1 ? page : 1,
    };
}

/** Bộ lọc → query cho api(): bỏ ô rỗng; type là mảng (type[]=…). */
export function filtersToQuery(filters) {
    const query = { page: filters.page > 1 ? filters.page : null };
    if (filters.type.length) query.type = filters.type;
    FILTER_KEYS.forEach((key) => {
        if (filters[key]) query[key] = filters[key];
    });
    return query;
}

/** Bộ lọc → URLSearchParams (type lặp lại: ?type=a&type=b). */
export function filtersToParams(filters) {
    const params = new URLSearchParams();
    filters.type.forEach((t) => params.append('type', t));
    FILTER_KEYS.forEach((key) => filters[key] && params.set(key, filters[key]));
    if (filters.page > 1) params.set('page', String(filters.page));
    return params;
}

export const hasFilters = (filters) => filters.type.length > 0 || FILTER_KEYS.some((key) => filters[key]);

/** value → label, dựng từ /types. Loại lạ (không nên xảy ra) hiện nguyên value thay vì đoán tên. */
export const labelMap = (types) => Object.fromEntries((types ?? []).map((t) => [t.value, t.label]));

/** Màu badge theo LOẠI (value), không theo tên — tên vẫn lấy từ API. */
const TYPE_TONE = {
    order_cancelled: 'critical',
    refund_created: 'warning',
    fulfillment_held: 'caution',
    fulfillment_released: 'success',
    order_edited: 'info',
};
export const typeTone = (type) => TYPE_TONE[type] ?? 'neutral';

/**
 * Tiền là CHUỖI decimal ("385000.000") — đưa thẳng chuỗi vào Intl.NumberFormat (không qua float),
 * đúng mã tiền tệ của đơn. null → '—'.
 */
export function formatMoney(amount, currency, { signed = false } = {}) {
    if (amount === null || amount === undefined || amount === '') return '—';
    try {
        return new Intl.NumberFormat('vi-VN', {
            style: 'currency',
            currency: currency || 'USD',
            signDisplay: signed ? 'exceptZero' : 'auto',
        }).format(amount);
    } catch {
        return `${amount} ${currency ?? ''}`.trim(); // mã tiền tệ lạ: vẫn hiện số gốc
    }
}

/** 'up' (tăng giá trị đơn) | 'down' (giảm / huỷ / hoàn) | 'zero' | null (sự kiện không có chênh lệch). */
export function deltaDirection(delta) {
    if (delta === null || delta === undefined || delta === '') return null;
    const value = String(delta).trim();
    if (/^[-+]?0*(\.0*)?$/.test(value)) return 'zero';
    return value.startsWith('-') ? 'down' : 'up';
}

export const formatDateTime = (iso) =>
    new Date(iso).toLocaleString('vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

/** "gid://shopify/Order/5550001" → "5550001" */
export const numericId = (gid) => String(gid ?? '').split('/').pop();

/** Mở đơn trong Shopify Admin (App Bridge xử lý giao thức shopify://). */
export const adminOrderUrl = (gid) => `shopify://admin/orders/${numericId(gid)}`;

const ACTOR = {
    staff: 'Nhân viên',
    app: 'Ứng dụng',
    system: 'Shopify (tự động)',
    unknown: 'Không rõ',
};
/** Backend chỉ lưu loại + ID người thao tác (tên nhân viên cần Shopify Plus). */
export function actorLabel(actor) {
    const label = ACTOR[actor?.type] ?? ACTOR.unknown;
    return actor?.type === 'staff' && actor.id ? `${label} #${numericId(actor.id)}` : label;
}

/** Nhãn các khoá trong before/after (OrderFetcher::normalize, OrderDiff, OrderCancelledJob). */
const FIELD_LABELS = {
    title: 'Sản phẩm',
    variant: 'Biến thể',
    quantity: 'Số lượng',
    price: 'Đơn giá',
    email: 'Email',
    note: 'Ghi chú',
    reason: 'Lý do',
    name: 'Người nhận',
    company: 'Công ty',
    address1: 'Địa chỉ',
    address2: 'Địa chỉ 2',
    city: 'Thành phố',
    province: 'Tỉnh / bang',
    zip: 'Mã bưu chính',
    country: 'Quốc gia',
    phone: 'Điện thoại',
};
const HIDDEN_FIELDS = new Set(['variant_id']);
const MONEY_FIELDS = new Set(['price']);

/**
 * before/after của một sự kiện chi tiết → các dòng bảng "Trước → Sau".
 * Thứ tự theo khoá xuất hiện; changed = giá trị khác nhau (để tô đậm).
 */
export function changeRows(before, after, currency) {
    const keys = [...new Set([...Object.keys(before ?? {}), ...Object.keys(after ?? {})])].filter((k) => !HIDDEN_FIELDS.has(k));

    const show = (key, value) => {
        if (value === null || value === undefined || value === '') return '—';
        if (MONEY_FIELDS.has(key)) return formatMoney(value, currency);
        return typeof value === 'object' ? JSON.stringify(value) : String(value);
    };

    return keys.map((key) => {
        const from = before ? show(key, before[key]) : '—';
        const to = after ? show(key, after[key]) : '—';
        return { key, label: FIELD_LABELS[key] ?? key, before: from, after: to, changed: from !== to };
    });
}
