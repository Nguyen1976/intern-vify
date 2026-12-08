/** Tiện ích về ngữ cảnh Shopify Admin (App Bridge). */

const SHOP_PATTERN = /^[a-z0-9][a-z0-9-]*\.myshopify\.com$/;

/** App đang chạy trong iframe của Shopify Admin? */
export function isEmbedded() {
    try {
        return window.top !== window.self;
    } catch {
        return true; // khác origin -> chắc chắn đang bị nhúng
    }
}

/** Có App Bridge để lấy session token hay không (chỉ khi nhúng trong Admin). */
export function hasAppBridge() {
    return isEmbedded() && typeof window.shopify?.idToken === 'function';
}

/** Chuẩn hoá tên miền người dùng nhập; trả về null nếu không hợp lệ. Server kiểm tra lại lần nữa. */
export function normalizeShopDomain(input) {
    let shop = String(input ?? '').trim().toLowerCase();
    shop = shop.replace(/^https?:\/\//, '').replace(/\/+$/, '');
    if (/^[a-z0-9][a-z0-9-]*$/.test(shop)) shop += '.myshopify.com';
    return SHOP_PATTERN.test(shop) ? shop : null;
}

/** Điều hướng cửa sổ cấp cao nhất (OAuth không chạy được bên trong iframe). */
export function navigateTop(url) {
    if (isEmbedded()) {
        window.open(url, '_top');
    } else {
        window.location.assign(url);
    }
}
