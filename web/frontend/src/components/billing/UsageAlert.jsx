import { formatDateTime, formatLimit, formatPrice, nextPlan, usageStatus } from '../../lib/billing';

/**
 * Cảnh báo gần ngưỡng (vàng) / thẻ nâng cấp khi hết lượt (đỏ). Bình thường hoặc không giới hạn: không hiện gì.
 * onUpgrade bỏ trống → không hiện nút (đang xác nhận thanh toán).
 */
export default function UsageAlert({ billing, onUpgrade, pendingKey }) {
    const usage = billing.usage.order_edits_per_month;
    const status = usageStatus(usage);
    if (status !== 'warning' && status !== 'exceeded') return null;

    const exceeded = status === 'exceeded';
    const next = nextPlan(billing.plans);

    return (
        <s-banner
            tone={exceeded ? 'critical' : 'warning'}
            heading={exceeded ? 'Bạn đã hết lượt sửa đơn trong kỳ này' : `Đã dùng ${usage.percent}% lượt sửa đơn của kỳ này`}
        >
            <s-paragraph>
                {exceeded
                    ? `Chưa thể sửa thêm đơn cho tới ${formatDateTime(usage.period_end)}.`
                    : `Còn ${usage.remaining} lượt trước khi bị tạm dừng sửa đơn.`}
                {next &&
                    ` Gói ${next.name} (${formatPrice(next.price)}) có số lượt mỗi tháng: ${formatLimit(next.limits.order_edits_per_month)}.`}
            </s-paragraph>
            {next && onUpgrade && (
                <s-button
                    slot="secondary-actions"
                    loading={pendingKey === next.key}
                    disabled={pendingKey !== null}
                    onClick={() => onUpgrade(next)}
                >
                    Nâng lên {next.name}
                </s-button>
            )}
        </s-banner>
    );
}
