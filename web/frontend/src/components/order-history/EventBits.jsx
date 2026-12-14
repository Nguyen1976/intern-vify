import { changeRows, deltaDirection, formatMoney, typeTone } from '../../lib/orderHistory';
import './order-history.css';

/** Badge loại sự kiện: tên lấy từ /types (labels = value → label), không tự gõ (TC3). */
export function TypeBadge({ type, labels }) {
    return <s-badge tone={typeTone(type)}>{labels[type] ?? type}</s-badge>;
}

/** Chênh lệch tiền: + xanh (tăng giá trị đơn) · − đỏ (giảm / huỷ / hoàn) · rỗng khi null. */
export function Delta({ delta, currency }) {
    const direction = deltaDirection(delta);
    if (direction === null) return <span className="oh-muted">—</span>;

    return <span className={`oh-delta--${direction}`}>{formatMoney(delta, currency, { signed: true })}</span>;
}

/**
 * Tổng đơn theo tiền của shop; nếu khách trả bằng tiền tệ khác thì hiện thêm số tiền khách thấy.
 */
export function OrderTotal({ event }) {
    const other =
        event.presentment_currency && event.presentment_currency !== event.currency && event.presentment_total != null;

    return (
        <>
            <span>{formatMoney(event.order_total, event.currency)}</span>
            {other && (
                <span className="oh-muted oh-block">{formatMoney(event.presentment_total, event.presentment_currency)} (khách trả)</span>
            )}
        </>
    );
}

/** Bảng Trước → Sau của một before/after. */
export function DiffTable({ before, after, currency }) {
    const rows = changeRows(before, after, currency);
    if (rows.length === 0) {
        return <p className="oh-muted">Không còn dữ liệu chi tiết (đã xoá theo yêu cầu bảo mật dữ liệu khách).</p>;
    }

    return (
        <table className="oh-diff">
            <thead>
                <tr>
                    <th scope="col">Trường</th>
                    <th scope="col">Trước</th>
                    <th scope="col" aria-hidden="true" />
                    <th scope="col">Sau</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr key={row.key} className={row.changed ? 'oh-diff--changed' : undefined}>
                        <th scope="row">{row.label}</th>
                        <td className="oh-diff-before">{row.before}</td>
                        <td className="oh-diff-arrow" aria-hidden="true">
                            →
                        </td>
                        <td className="oh-diff-after">{row.after}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** true nếu đợt có gì để mở rộng: sự kiện chi tiết, hoặc chi tiết riêng của sự kiện tổng (vd lý do huỷ). */
export const hasDetails = (event) => event.children.length > 0 || Boolean(event.after && Object.keys(event.after).length);

/** Phần mở rộng của một đợt: chi tiết của sự kiện tổng + từng sự kiện con với bảng Trước → Sau. */
export function EventChanges({ event, labels }) {
    const ownDetails = event.after && Object.keys(event.after).length > 0;

    return (
        <div>
            {ownDetails && (
                <div className="oh-change">
                    <DiffTable before={event.before} after={event.after} currency={event.currency} />
                </div>
            )}
            {event.children.map((child) => (
                <div className="oh-change" key={child.id}>
                    <div className="oh-change-head">
                        <TypeBadge type={child.type} labels={labels} />
                        <span>{child.summary}</span>
                    </div>
                    <DiffTable before={child.before} after={child.after} currency={event.currency} />
                </div>
            ))}
        </div>
    );
}
