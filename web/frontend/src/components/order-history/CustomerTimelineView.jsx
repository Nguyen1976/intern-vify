import { labelMap } from '../../lib/orderHistory';
import EventTimeline from './EventTimeline';

/**
 * Lịch sử thay đổi các đơn của MỘT khách (GET /api/order-events?customer={id}), mới nhất trên cùng.
 * customer.id là id hồ sơ khách trong app (BE-5), không phải id khách của Shopify.
 * Tên khách lấy từ chính các sự kiện; chưa có sự kiện nào thì chỉ hiện "Khách #id".
 */
export default function CustomerTimelineView({ customerId, types, list, loading, error, onBack, onRetry, onPage, onOpenOrder }) {
    const customer = list?.data?.find((e) => e.customer)?.customer;
    const name = customer?.name || customer?.email || `Khách #${customerId}`;

    return (
        <s-page heading={`Lịch sử của ${name}`}>
            <s-link slot="breadcrumb-actions" onClick={onBack}>
                Lịch sử đơn
            </s-link>

            {error && (
                <s-banner tone="critical" heading="Không tải được lịch sử của khách">
                    <s-paragraph>{error.message}</s-paragraph>
                    <s-button slot="secondary-actions" onClick={onRetry}>
                        Thử lại
                    </s-button>
                </s-banner>
            )}

            {customer && (
                <s-section heading="Khách hàng">
                    <s-stack gap="small-100">
                        {customer.name && <s-text type="strong">{customer.name}</s-text>}
                        {customer.email && <s-text color="subdued">{customer.email}</s-text>}
                    </s-stack>
                </s-section>
            )}

            <EventTimeline
                list={list}
                loading={loading}
                error={error}
                labels={labelMap(types)}
                emptyText="Các đơn của khách này chưa có thay đổi nào được ghi nhận (lịch sử chỉ giữ trong thời hạn lưu trữ)."
                showOrder
                onOpenOrder={onOpenOrder}
                onPage={onPage}
            />
        </s-page>
    );
}
