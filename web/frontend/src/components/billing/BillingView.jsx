import { formatPrice, limitRows } from '../../lib/billing';
import PlanCards from './PlanCards';
import UsageAlert from './UsageAlert';
import UsageMeter from './UsageMeter';

/**
 * Giao diện trang Gói cước, chỉ vẽ theo dữ liệu (không gọi API) để trang thật và trang xem thử dùng chung.
 *   billing = data của GET /api/billing (null khi chưa có)
 *   confirm = null | 'confirming' | 'timeout'  (quay về sau khi duyệt charge)
 */
export default function BillingView({ billing, error, confirm = null, pendingKey = null, onSelect, onRetry }) {
    const confirming = confirm === 'confirming';

    return (
        <s-page heading="Gói cước">
            {confirming && (
                <s-banner tone="info" heading="Đang xác nhận thanh toán với Shopify…">
                    <s-paragraph>Việc này thường mất vài giây.</s-paragraph>
                </s-banner>
            )}
            {confirm === 'timeout' && (
                <s-banner tone="info" heading="Chưa thấy gói mới">
                    <s-paragraph>Nếu bạn đã duyệt thanh toán, hãy tải lại trang sau ít phút.</s-paragraph>
                </s-banner>
            )}
            {error && (
                <s-banner tone="critical" heading="Không tải được thông tin gói">
                    <s-paragraph>{error.message}</s-paragraph>
                    <s-button slot="secondary-actions" onClick={onRetry}>
                        Thử lại
                    </s-button>
                </s-banner>
            )}

            {!billing && !error && <s-spinner accessibilityLabel="Đang tải" />}

            {billing && (
                <>
                    <UsageAlert billing={billing} pendingKey={pendingKey} onUpgrade={confirming ? null : onSelect} />

                    <s-section heading="Lượt sửa đơn trong kỳ">
                        <UsageMeter usage={billing.usage.order_edits_per_month} />
                    </s-section>

                    <s-section heading="Gói hiện tại">
                        <s-stack gap="small-200">
                            <s-stack direction="inline" gap="small-200" alignItems="center">
                                <s-text type="strong">{billing.plan.name}</s-text>
                                <s-text color="subdued">{formatPrice(billing.plan.price)}</s-text>
                                {billing.plan.source === 'manual' && <s-badge tone="info">Đặt tay (dev)</s-badge>}
                            </s-stack>
                            {limitRows(billing.plan.limits).map(([label, value]) => (
                                <s-paragraph key={label}>
                                    {label}: {value}
                                </s-paragraph>
                            ))}
                        </s-stack>
                    </s-section>

                    <s-section heading="So sánh gói">
                        <PlanCards plans={billing.plans} pendingKey={pendingKey} onSelect={onSelect} canChange={!confirming} />
                    </s-section>
                </>
            )}
        </s-page>
    );
}
