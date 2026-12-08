/**
 * Gọi API Laravel kèm session token của Shopify.
 * `shopify` là global do App Bridge (app-bridge.js) tạo ra; idToken() luôn trả token còn hạn.
 */
export async function api(path, { method = 'GET', body, query } = {}) {
    const url = new URL(`/api${path}`, window.location.origin);
    Object.entries(query ?? {}).forEach(([k, v]) => v != null && url.searchParams.set(k, v));

    const res = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${await window.shopify.idToken()}`,
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(data.message || `Lỗi ${res.status}`);
    }
    return data;
}
