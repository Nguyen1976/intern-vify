/**
 * Báo ngay lúc chọn, trước khi gửi request (server vẫn là nơi chặn thật bằng 402).
 * max = billing.plan.limits.max_items_per_action (null = không giới hạn → không hiện gì).
 * Màn chọn items nên khoá nút thực hiện khi selected > max.
 */
export default function SelectionLimitNotice({ selected, max, planName, onUpgrade }) {
    if (max === null || selected === 0) return null;

    if (selected <= max) {
        return (
            <s-paragraph color="subdued">
                Đã chọn {selected}/{max} items (giới hạn mỗi lần của gói {planName}).
            </s-paragraph>
        );
    }

    return (
        <s-banner tone="critical" heading={`Bạn đã chọn ${selected} items, gói ${planName} tối đa ${max} mỗi lần`}>
            <s-paragraph>Bỏ chọn {selected - max} items để tiếp tục, hoặc nâng gói để không bị giới hạn.</s-paragraph>
            <s-button slot="secondary-actions" onClick={onUpgrade}>
                Nâng gói
            </s-button>
        </s-banner>
    );
}
