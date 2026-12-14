import { Fragment, useState } from 'react';
import { actorLabel, adminOrderUrl, formatDateTime } from '../../lib/orderHistory';
import { Delta, EventChanges, hasDetails, OrderTotal, TypeBadge } from './EventBits';
import './order-history.css';

const COLUMNS = 9;

/**
 * Bảng các ĐỢT thay đổi (sự kiện tổng), mới nhất trước. Bấm một dòng → mở các sự kiện chi tiết (Trước → Sau).
 *   onOpenOrder(event)    xem dòng thời gian của đơn trong app
 *   onCustomer(customer)  lọc theo khách hàng
 *   onOpenCustomer(customer)  xem dòng thời gian các đơn của khách
 */
export default function EventTable({ events, labels, onOpenOrder, onCustomer, onOpenCustomer }) {
    const [open, setOpen] = useState(() => new Set());

    const toggle = (id) =>
        setOpen((current) => {
            const next = new Set(current);
            next.has(id) ? next.delete(id) : next.add(id);
            return next;
        });

    // Bấm link / nút bên trong dòng thì không mở rộng dòng
    const stop = (e) => e.stopPropagation();

    return (
        <div className="oh-table-wrap">
            <table className="oh-table">
                <thead>
                    <tr>
                        <th scope="col" aria-label="Mở rộng" />
                        <th scope="col">Thời gian</th>
                        <th scope="col">Đơn</th>
                        <th scope="col">Loại</th>
                        <th scope="col">Tóm tắt</th>
                        <th scope="col" className="oh-num">
                            Tổng đơn
                        </th>
                        <th scope="col" className="oh-num">
                            Chênh lệch
                        </th>
                        <th scope="col">Người thao tác</th>
                        <th scope="col">Khách hàng</th>
                    </tr>
                </thead>
                <tbody>
                    {events.map((event) => {
                        const expandable = hasDetails(event);
                        const isOpen = expandable && open.has(event.id);
                        const rowClass = [expandable && 'oh-row--expandable', isOpen && 'oh-row--open'].filter(Boolean).join(' ');

                        return (
                            <Fragment key={event.id}>
                                <tr className={rowClass || undefined} onClick={expandable ? () => toggle(event.id) : undefined}>
                                    <td>
                                        {expandable && (
                                            <button
                                                type="button"
                                                className="oh-toggle"
                                                aria-expanded={isOpen}
                                                aria-label={isOpen ? 'Thu gọn chi tiết' : 'Xem chi tiết'}
                                                onClick={(e) => {
                                                    stop(e);
                                                    toggle(event.id);
                                                }}
                                            >
                                                ▶
                                            </button>
                                        )}
                                    </td>
                                    <td className="oh-nowrap">{formatDateTime(event.occurred_at)}</td>
                                    <td className="oh-nowrap" onClick={stop}>
                                        <s-link href={adminOrderUrl(event.order_id)} target="_top">
                                            {event.order_name ?? `#${event.order_id}`}
                                        </s-link>
                                        {onOpenOrder && (
                                            <div>
                                                <button type="button" className="oh-linkish oh-muted" onClick={() => onOpenOrder(event)}>
                                                    Dòng thời gian
                                                </button>
                                            </div>
                                        )}
                                    </td>
                                    <td>
                                        <TypeBadge type={event.type} labels={labels} />
                                    </td>
                                    <td className="oh-summary">{event.summary}</td>
                                    <td className="oh-num">
                                        <OrderTotal event={event} />
                                    </td>
                                    <td className="oh-num">
                                        <Delta delta={event.delta} currency={event.currency} />
                                    </td>
                                    <td className="oh-nowrap">{actorLabel(event.actor)}</td>
                                    <td onClick={stop}>
                                        {event.customer ? (
                                            <>
                                                <button
                                                    type="button"
                                                    className="oh-linkish"
                                                    title="Lọc theo khách hàng này"
                                                    onClick={() => onCustomer?.(event.customer)}
                                                >
                                                    {event.customer.name || event.customer.email || `Khách #${event.customer.id}`}
                                                </button>
                                                {event.customer.name && event.customer.email && (
                                                    <div className="oh-muted">{event.customer.email}</div>
                                                )}
                                                {onOpenCustomer && (
                                                    <div>
                                                        <button
                                                            type="button"
                                                            className="oh-linkish oh-muted"
                                                            onClick={() => onOpenCustomer(event.customer)}
                                                        >
                                                            Lịch sử khách
                                                        </button>
                                                    </div>
                                                )}
                                            </>
                                        ) : (
                                            <span className="oh-muted">—</span>
                                        )}
                                    </td>
                                </tr>
                                {isOpen && (
                                    <tr className="oh-detail">
                                        <td colSpan={COLUMNS}>
                                            <EventChanges event={event} labels={labels} />
                                        </td>
                                    </tr>
                                )}
                            </Fragment>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
