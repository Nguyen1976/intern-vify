import { adminOrderUrl, labelMap } from '../../lib/orderHistory';
import EventTimeline from './EventTimeline';

/**
 * Lịch sử của MỘT đơn dạng dòng thời gian (GET /api/orders/{id}/events), mới nhất trên cùng.
 * Chỉ vẽ theo props. Trạng thái: đang tải · rỗng · lỗi (banner + thử lại).
 */
export default function OrderTimelineView({ orderId, types, list, loading, error, onBack, onRetry, onPage }) {
    const name = list?.data?.[0]?.order_name ?? `#${orderId}`;

    return (
        <s-page heading={`Lịch sử đơn ${name}`}>
            <s-link slot="breadcrumb-actions" onClick={onBack}>
                Lịch sử đơn
            </s-link>
            <s-button slot="secondary-actions" href={adminOrderUrl(orderId)} target="_top">
                Mở đơn trong Shopify
            </s-button>

            {error && (
                <s-banner tone="critical" heading="Không tải được lịch sử của đơn">
                    <s-paragraph>{error.message}</s-paragraph>
                    <s-button slot="secondary-actions" onClick={onRetry}>
                        Thử lại
                    </s-button>
                </s-banner>
            )}

            <EventTimeline
                list={list}
                loading={loading}
                error={error}
                labels={labelMap(types)}
                emptyText="Đơn này chưa được sửa, huỷ, hoàn tiền hay giữ giao hàng kể từ khi cài ứng dụng."
                onPage={onPage}
            />
        </s-page>
    );
}
