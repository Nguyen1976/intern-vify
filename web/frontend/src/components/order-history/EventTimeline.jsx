import { actorLabel, adminOrderUrl, formatDateTime } from '../../lib/orderHistory';
import { Delta, EventChanges, hasDetails, OrderTotal, TypeBadge } from './EventBits';
import './order-history.css';

/**
 * Phần thân dòng thời gian dùng chung cho lịch sử theo ĐƠN và theo KHÁCH.
 * Chỉ vẽ theo props. Trạng thái: đang tải · rỗng (emptyText) · danh sách + phân trang.
 *   showOrder    hiện mã đơn ở mỗi mục (trang theo khách: một khách có nhiều đơn)
 *   onOpenOrder  bấm "Dòng thời gian đơn" ở mỗi mục (chỉ khi showOrder)
 */
export default function EventTimeline({ list, loading, error, labels, emptyText, showOrder = false, onOpenOrder, onPage }) {
    const events = list?.data ?? [];
    const meta = list?.meta;
    const pages = meta ? Math.max(1, Math.ceil(meta.total / meta.per_page)) : 1;

    return (
        <s-section heading="Dòng thời gian">
            {loading && !list && !error && <s-spinner accessibilityLabel="Đang tải" />}

            {list && events.length === 0 && (
                <s-box padding="large-200">
                    <s-stack gap="small-200" alignItems="center">
                        <s-text type="strong">Chưa có thay đổi nào</s-text>
                        <s-text color="subdued">{emptyText}</s-text>
                    </s-stack>
                </s-box>
            )}

            {events.length > 0 && (
                <ol className="oh-timeline">
                    {events.map((event) => (
                        <li key={event.id}>
                            <div className="oh-timeline-head">
                                {showOrder && (
                                    <s-link href={adminOrderUrl(event.order_id)} target="_top">
                                        {event.order_name ?? `#${event.order_id}`}
                                    </s-link>
                                )}
                                <TypeBadge type={event.type} labels={labels} />
                                <span className="oh-muted">
                                    {formatDateTime(event.occurred_at)} · {actorLabel(event.actor)}
                                </span>
                                {showOrder && onOpenOrder && (
                                    <button type="button" className="oh-linkish oh-muted" onClick={() => onOpenOrder(event)}>
                                        Dòng thời gian đơn
                                    </button>
                                )}
                            </div>
                            <s-paragraph>{event.summary}</s-paragraph>
                            <div className="oh-timeline-money">
                                <span>
                                    <span className="oh-muted">Tổng đơn: </span>
                                    <OrderTotal event={event} />
                                </span>
                                <span>
                                    <span className="oh-muted">Chênh lệch: </span>
                                    <Delta delta={event.delta} currency={event.currency} />
                                </span>
                            </div>
                            {hasDetails(event) && <EventChanges event={event} labels={labels} />}
                        </li>
                    ))}
                </ol>
            )}

            {meta && pages > 1 && (
                <s-stack direction="inline" gap="small-200" alignItems="center">
                    <s-button disabled={meta.page <= 1 || loading || undefined} onClick={() => onPage(meta.page - 1)}>
                        Mới hơn
                    </s-button>
                    <s-button disabled={meta.page >= pages || loading || undefined} onClick={() => onPage(meta.page + 1)}>
                        Cũ hơn
                    </s-button>
                    <s-text color="subdued">
                        Trang {meta.page} / {pages} · {meta.total.toLocaleString('vi-VN')} lần thay đổi
                    </s-text>
                </s-stack>
            )}
        </s-section>
    );
}
