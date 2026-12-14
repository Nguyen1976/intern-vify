import { useNavigate, useParams } from 'react-router';
import OrderTimelineView from '../components/order-history/OrderTimelineView';
import { useApi } from '../lib/useApi';
import { useEventPages } from '../lib/useEventPages';

/** US5 · FE-3: dòng thời gian thay đổi của một đơn — /orders/:orderId/history (id số của Shopify). */
export default function OrderTimelinePage() {
    const navigate = useNavigate();
    const { orderId } = useParams();
    const types = useApi('/order-events/types');
    const events = useEventPages(`/orders/${encodeURIComponent(orderId)}/events`, {}, 'Không tìm thấy đơn hàng này.');

    return (
        <OrderTimelineView
            orderId={orderId}
            types={types.data?.data}
            list={events.list}
            loading={events.loading}
            error={events.error ?? types.error}
            onBack={() => navigate('/order-history')}
            onRetry={() => {
                if (types.error) types.reload();
                events.retry();
            }}
            onPage={events.setPage}
        />
    );
}
