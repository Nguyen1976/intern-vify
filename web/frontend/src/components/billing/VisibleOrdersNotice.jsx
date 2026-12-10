/**
 * Chú thích trên danh sách đơn. BE tự cắt danh sách (không trả 402).
 * max = billing.plan.limits.max_visible_orders (null → không hiện gì).
 */
export default function VisibleOrdersNotice({ max, planName, onUpgrade }) {
    if (max === null) return null;

    return (
        <s-banner tone="info">
            <s-paragraph>
                Gói {planName} chỉ xem được {max} đơn hàng gần nhất. Đơn cũ hơn vẫn còn trên Shopify.
            </s-paragraph>
            <s-button slot="secondary-actions" onClick={onUpgrade}>
                Nâng gói để xem tất cả
            </s-button>
        </s-banner>
    );
}
