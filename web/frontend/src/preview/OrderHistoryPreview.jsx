import { useState } from 'react';
import CustomerTimelineView from '../components/order-history/CustomerTimelineView';
import OrderHistoryView from '../components/order-history/OrderHistoryView';
import OrderTimelineView from '../components/order-history/OrderTimelineView';
import { numericId, readFilters } from '../lib/orderHistory';
import { ORDER_EVENT_TYPES, ORDER_EVENTS, ORDER_HISTORY_SETTINGS } from './fixtures';

const EMPTY_FILTERS = readFilters(new URLSearchParams());
const PER_PAGE = 50;

/** Mô phỏng bộ lọc của OrderEventController trên dữ liệu giả (đợt khớp nếu chính nó hoặc một con đúng loại). */
function applyFilters(events, f) {
    return events.filter((e) => {
        if (f.type.length && !f.type.includes(e.type) && !e.children.some((c) => f.type.includes(c.type))) return false;
        if (f.order) {
            const q = f.order.trim();
            const digits = q.replace(/^#/, '');
            if (e.order_name !== q && e.order_name !== `#${digits}` && numericId(e.order_id) !== digits) return false;
        }
        if (f.customer && String(e.customer?.id) !== f.customer) return false;
        const day = e.occurred_at.slice(0, 10);
        if (f.from && day < f.from) return false;
        if (f.to && day > f.to) return false;
        return true;
    });
}

const page = (data) => ({ data, meta: { page: 1, per_page: PER_PAGE, total: data.length } });

/**
 * mode: 'list' | 'empty' | 'error' | 'invalid' | 'loading' | 'timeline' | 'timeline-empty' | 'customer'
 */
export default function OrderHistoryPreview({ mode, onLog }) {
    const [filters, setFilters] = useState(EMPTY_FILTERS);
    const [settings, setSettings] = useState(ORDER_HISTORY_SETTINGS);
    const [order, setOrder] = useState(mode === 'timeline' ? ORDER_EVENTS[0] : null);
    const [customer, setCustomer] = useState(mode === 'customer' ? ORDER_EVENTS[1].customer : null);

    if (customer && !order) {
        return (
            <CustomerTimelineView
                customerId={String(customer.id)}
                types={ORDER_EVENT_TYPES}
                list={page(ORDER_EVENTS.filter((e) => e.customer?.id === customer.id))}
                loading={false}
                onBack={() => setCustomer(null)}
                onRetry={() => {}}
                onPage={() => {}}
                onOpenOrder={setOrder}
            />
        );
    }

    if (order || mode === 'timeline-empty') {
        const events = order ? ORDER_EVENTS.filter((e) => e.order_id === order.order_id) : [];
        return (
            <OrderTimelineView
                orderId={order ? numericId(order.order_id) : '5550099'}
                types={ORDER_EVENT_TYPES}
                list={page(events)}
                loading={false}
                onBack={() => setOrder(null)}
                onRetry={() => {}}
                onPage={() => {}}
            />
        );
    }

    const source = mode === 'empty' ? [] : ORDER_EVENTS;
    const list = ['list', 'empty', 'timeline', 'customer'].includes(mode) ? page(applyFilters(source, filters)) : null;
    const error =
        mode === 'error'
            ? Object.assign(new Error('Lỗi 500'), { status: 500 })
            : mode === 'invalid'
              ? Object.assign(new Error('Loại sự kiện không hợp lệ.'), {
                    status: 422,
                    data: { errors: { type: ['Loại sự kiện không hợp lệ.'] } },
                })
              : null;
    const filterCustomer = ORDER_EVENTS.find((e) => String(e.customer?.id) === filters.customer)?.customer;

    return (
        <OrderHistoryView
            types={ORDER_EVENT_TYPES}
            list={list}
            loading={mode === 'loading'}
            error={error}
            filters={filters}
            customerName={filterCustomer?.name}
            sync={{ settings, saving: false, error: null }}
            onFilterChange={(patch) => setFilters((f) => ({ ...f, ...patch, page: 1 }))}
            onClearFilters={() => setFilters(EMPTY_FILTERS)}
            onPage={() => {}}
            onRetry={() => onLog('(Xem thử) Sẽ gọi lại GET /api/order-events')}
            onOpenOrder={setOrder}
            onOpenCustomer={setCustomer}
            onToggleSync={(checked) => {
                setSettings((s) => ({ ...s, sync_to_shopify: checked }));
                onLog(`(Xem thử) Sẽ gọi PUT /api/settings/order-history {"sync_to_shopify":${checked}}`);
            }}
            onRetrySync={() => {}}
        />
    );
}
