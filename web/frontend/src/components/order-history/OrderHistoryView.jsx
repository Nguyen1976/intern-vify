import { hasFilters, labelMap } from '../../lib/orderHistory';
import EventFilters from './EventFilters';
import EventTable from './EventTable';
import SyncSetting from './SyncSetting';

/** Lỗi 422 của Laravel → một câu (vd "Loại sự kiện không hợp lệ."). */
const errorText = (error) => Object.values(error?.data?.errors ?? {}).flat()[0] ?? error?.message;

/**
 * Trang "Lịch sử đơn", chỉ vẽ theo dữ liệu (không gọi API) để trang thật và trang xem thử dùng chung.
 *   types    data của GET /api/order-events/types
 *   list     { data, meta } của GET /api/order-events (null khi đang tải lần đầu)
 *   sync     { settings, saving, error } cho công tắc ghi vết
 */
export default function OrderHistoryView({
    types,
    list,
    loading,
    error,
    filters,
    customerName,
    sync,
    onFilterChange,
    onClearFilters,
    onPage,
    onRetry,
    onOpenOrder,
    onOpenCustomer,
    onToggleSync,
    onRetrySync,
}) {
    const labels = labelMap(types);
    const events = list?.data ?? [];
    const meta = list?.meta;
    const pages = meta ? Math.max(1, Math.ceil(meta.total / meta.per_page)) : 1;
    const filtered = hasFilters(filters);

    return (
        <s-page heading="Lịch sử đơn" inlineSize="large">
            {error && (
                <s-banner tone="critical" heading={error.status === 422 ? 'Bộ lọc không hợp lệ' : 'Không tải được lịch sử đơn'}>
                    <s-paragraph>{errorText(error)}</s-paragraph>
                    <s-button slot="secondary-actions" onClick={error.status === 422 ? onClearFilters : onRetry}>
                        {error.status === 422 ? 'Xoá bộ lọc' : 'Thử lại'}
                    </s-button>
                </s-banner>
            )}

            <s-section heading="Các lần thay đổi">
                <s-stack gap="base">
                    <s-paragraph color="subdued">
                        Mỗi dòng là một lần đơn được sửa sản phẩm, đổi thông tin, huỷ, hoàn tiền hoặc giữ / nhả giao hàng. Chênh
                        lệch dương là giá trị đơn tăng, âm là giảm hoặc huỷ.
                    </s-paragraph>

                    <EventFilters
                        filters={filters}
                        types={types}
                        customerName={customerName}
                        onChange={onFilterChange}
                        onClear={onClearFilters}
                    />

                    {loading && !list && !error && <s-spinner accessibilityLabel="Đang tải lịch sử đơn" />}

                    {list && events.length === 0 && (
                        <s-box padding="large-200">
                            <s-stack gap="small-200" alignItems="center">
                                <s-text type="strong">{filtered ? 'Không có thay đổi nào khớp bộ lọc' : 'Chưa có thay đổi nào'}</s-text>
                                <s-text color="subdued">
                                    {filtered
                                        ? 'Thử bỏ bớt điều kiện lọc hoặc mở rộng khoảng ngày.'
                                        : 'Lịch sử xuất hiện khi đơn hàng được sửa, cập nhật, huỷ, hoàn tiền hoặc giữ giao hàng.'}
                                </s-text>
                                {filtered && <s-button onClick={onClearFilters}>Xoá bộ lọc</s-button>}
                            </s-stack>
                        </s-box>
                    )}

                    {events.length > 0 && (
                        <EventTable
                            events={events}
                            labels={labels}
                            onOpenOrder={onOpenOrder}
                            onOpenCustomer={onOpenCustomer}
                            onCustomer={(customer) => onFilterChange({ customer: String(customer.id) })}
                        />
                    )}

                    {meta && meta.total > 0 && (
                        <s-stack direction="inline" gap="small-200" alignItems="center" justifyContent="space-between">
                            <s-text color="subdued">
                                Trang {meta.page} / {pages} · {meta.total.toLocaleString('vi-VN')} lần thay đổi
                                {loading ? ' · đang tải…' : ''}
                            </s-text>
                            <s-stack direction="inline" gap="small-200">
                                <s-button disabled={meta.page <= 1 || loading || undefined} onClick={() => onPage(meta.page - 1)}>
                                    Trang trước
                                </s-button>
                                <s-button disabled={meta.page >= pages || loading || undefined} onClick={() => onPage(meta.page + 1)}>
                                    Trang sau
                                </s-button>
                            </s-stack>
                        </s-stack>
                    )}
                </s-stack>
            </s-section>

            <SyncSetting
                settings={sync.settings}
                saving={sync.saving}
                error={sync.error}
                onToggle={onToggleSync}
                onRetry={onRetrySync}
            />
        </s-page>
    );
}
