import { hasAppBridge } from './shopify';

export class ApiError extends Error {
    constructor(message, status, data = {}) {
        super(message);
        this.status = status;
        this.code = data.code; // vd 'plan_limit_exceeded'
        this.data = data; // toàn bộ body lỗi (limit, max, resets_at, upgrade_url...)
    }
}

/**
 * Gọi API Laravel kèm session token của Shopify (Authorization: Bearer <id_token>).
 * Server trả 401 + header X-Shopify-Retry-Invalid-Session-Request khi token hết hạn/không hợp lệ:
 * lấy token mới và thử lại đúng 1 lần (chuẩn App Bridge).
 */
export async function api(path, { method = 'GET', body, query } = {}, retried = false) {
    if (!hasAppBridge()) {
        throw new ApiError('Ứng dụng phải được mở trong Shopify Admin.', 401);
    }

    const url = new URL(`/api${path}`, window.location.origin);
    // Mảng → khoá lặp kiểu Laravel: { type: ['a', 'b'] } → type[]=a&type[]=b
    Object.entries(query ?? {}).forEach(([k, v]) => {
        if (Array.isArray(v)) {
            v.forEach((item) => url.searchParams.append(`${k}[]`, item));
        } else if (v != null && v !== '') {
            url.searchParams.set(k, v);
        }
    });

    const res = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${await window.shopify.idToken()}`,
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (res.status === 401 && !retried && res.headers.get('X-Shopify-Retry-Invalid-Session-Request') === '1') {
        return api(path, { method, body, query }, true);
    }

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new ApiError(data.message || data.error || `Lỗi ${res.status}`, res.status, data);
    }
    return data;
}

/** Ngữ cảnh shop hợp lệ (server đã kiểm chữ ký session token)? Trả về domain shop hoặc null. */
export async function verifySession(timeoutMs = 8000) {
    if (!hasAppBridge()) return null;

    const timeout = new Promise((resolve) => setTimeout(() => resolve(null), timeoutMs));
    const check = api('/session')
        .then((res) => res.data?.shop ?? null)
        .catch(() => null);

    return Promise.race([check, timeout]);
}
