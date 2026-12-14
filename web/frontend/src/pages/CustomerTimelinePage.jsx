import { useNavigate, useParams } from 'react-router';
import CustomerTimelineView from '../components/order-history/CustomerTimelineView';
import { numericId } from '../lib/orderHistory';
import { useApi } from '../lib/useApi';
import { useEventPages } from '../lib/useEventPages';

/**
 * US5 · FE-3: dòng thời gian thay đổi các đơn của một khách — /customers/:customerId/history.
 * customerId là id hồ sơ khách trong app; dùng bộ lọc `customer` của GET /api/order-events (không cần API riêng).
 */
export default function CustomerTimelinePage() {
    const navigate = useNavigate();
    const { customerId } = useParams();
    const valid = /^\d+$/.test(customerId ?? '');
    const types = useApi('/order-events/types');
    const events = useEventPages(valid ? '/order-events' : null, { customer: customerId });

    return (
        <CustomerTimelineView
            customerId={customerId}
            types={types.data?.data}
            list={events.list}
            loading={events.loading}
            error={valid ? (events.error ?? types.error) : new Error('Mã khách hàng không hợp lệ.')}
            onBack={() => navigate('/order-history')}
            onRetry={() => {
                if (types.error) types.reload();
                events.retry();
            }}
            onPage={events.setPage}
            onOpenOrder={(event) => navigate(`/orders/${numericId(event.order_id)}/history`)}
        />
    );
}
