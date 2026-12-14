import { useElementEvent } from '../../lib/useElementEvent';
import { hasFilters } from '../../lib/orderHistory';
import './order-history.css';

/** Chip bộ lọc đang áp dụng: bấm chip hoặc dấu × đều bỏ lọc đó. */
function FilterChip({ label, onRemove }) {
    const ref = useElementEvent('remove', onRemove);
    return (
        <s-clickable-chip ref={ref} removable accessibilityLabel={`Bỏ lọc ${label}`} onClick={onRemove}>
            {label}
        </s-clickable-chip>
    );
}

/**
 * Bộ lọc của trang lịch sử. Chỉ vẽ theo props; onChange(patch) để trang cập nhật URL và về trang 1.
 *   types         data của GET /api/order-events/types — danh sách loại dựng HOÀN TOÀN từ đây (TC3)
 *   customerName  tên hiển thị của khách đang lọc (nếu biết)
 */
export default function EventFilters({ filters, types, customerName, onChange, onClear }) {
    const typeRef = useElementEvent('change', (e) => onChange({ type: [...(e.currentTarget.values ?? [])] }));
    const orderRef = useElementEvent('change', (e) => onChange({ order: e.currentTarget.value.trim() }));
    const fromRef = useElementEvent('change', (e) => onChange({ from: e.currentTarget.value }));
    const toRef = useElementEvent('change', (e) => onChange({ to: e.currentTarget.value }));

    const labels = Object.fromEntries((types ?? []).map((t) => [t.value, t.label]));
    const selected = new Set(filters.type);
    const typeButton = filters.type.length ? `Loại sự kiện (${filters.type.length})` : 'Tất cả loại sự kiện';

    return (
        <s-stack gap="base">
            <div className="oh-filters">
                <s-search-field
                    ref={orderRef}
                    label="Mã đơn"
                    labelAccessibilityVisibility="exclusive"
                    placeholder="Mã đơn, vd #1042"
                    value={filters.order}
                />
                <s-date-field ref={fromRef} label="Từ ngày" labelAccessibilityVisibility="exclusive" placeholder="Từ ngày" value={filters.from} />
                <s-date-field ref={toRef} label="Đến ngày" labelAccessibilityVisibility="exclusive" placeholder="Đến ngày" value={filters.to} />
                <s-button commandFor="order-event-types" disabled={!types?.length || undefined}>
                    {typeButton}
                </s-button>
            </div>

            <s-popover id="order-event-types">
                <s-box padding="base">
                    <s-choice-list ref={typeRef} label="Loại sự kiện" multiple>
                        {(types ?? []).map((t) => (
                            <s-choice key={t.value} value={t.value} selected={selected.has(t.value)}>
                                {t.label}
                            </s-choice>
                        ))}
                    </s-choice-list>
                </s-box>
            </s-popover>

            {hasFilters(filters) && (
                <s-stack direction="inline" gap="small-200" alignItems="center">
                    {filters.type.map((value) => (
                        <FilterChip
                            key={value}
                            label={labels[value] ?? value}
                            onRemove={() => onChange({ type: filters.type.filter((t) => t !== value) })}
                        />
                    ))}
                    {filters.customer && (
                        <FilterChip label={`Khách: ${customerName ?? `#${filters.customer}`}`} onRemove={() => onChange({ customer: '' })} />
                    )}
                    <s-button variant="tertiary" onClick={onClear}>
                        Xoá bộ lọc
                    </s-button>
                </s-stack>
            )}
        </s-stack>
    );
}
