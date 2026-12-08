import { useState } from 'react';
import { useApi } from '../lib/useApi';

const STATUS_TONE = { ACTIVE: 'success', DRAFT: 'info', ARCHIVED: 'neutral' };

export default function ProductsPage() {
    // Danh sách cursor đã đi qua để có thể quay lại trang trước
    const [cursors, setCursors] = useState([null]);
    const after = cursors[cursors.length - 1];
    const { data, error, loading } = useApi('/products', { after });

    const products = data?.data ?? [];
    const pageInfo = data?.pageInfo;

    return (
        <s-page heading="Sản phẩm">
            {error && <s-banner tone="critical">{error.message}</s-banner>}

            <s-section padding="none">
                {loading ? (
                    <s-box padding="base">
                        <s-spinner accessibilityLabel="Đang tải" />
                    </s-box>
                ) : products.length === 0 ? (
                    <s-box padding="base">
                        <s-paragraph>Store chưa có sản phẩm nào.</s-paragraph>
                    </s-box>
                ) : (
                    <s-table>
                        <s-table-header-row>
                            <s-table-header>Sản phẩm</s-table-header>
                            <s-table-header>Trạng thái</s-table-header>
                            <s-table-header format="numeric">Tồn kho</s-table-header>
                            <s-table-header format="currency">Giá từ</s-table-header>
                        </s-table-header-row>
                        <s-table-body>
                            {products.map((p) => (
                                <s-table-row key={p.id}>
                                    <s-table-cell>{p.title}</s-table-cell>
                                    <s-table-cell>
                                        <s-badge tone={STATUS_TONE[p.status] ?? 'neutral'}>{p.status}</s-badge>
                                    </s-table-cell>
                                    <s-table-cell>{p.totalInventory ?? '—'}</s-table-cell>
                                    <s-table-cell>
                                        {p.priceRangeV2
                                            ? `${p.priceRangeV2.minVariantPrice.amount} ${p.priceRangeV2.minVariantPrice.currencyCode}`
                                            : '—'}
                                    </s-table-cell>
                                </s-table-row>
                            ))}
                        </s-table-body>
                    </s-table>
                )}
            </s-section>

            <s-stack direction="inline" gap="base">
                <s-button
                    {...(cursors.length <= 1 || loading ? { disabled: '' } : {})}
                    onClick={() => setCursors((c) => c.slice(0, -1))}
                >
                    Trang trước
                </s-button>
                <s-button
                    {...(!pageInfo?.hasNextPage || loading ? { disabled: '' } : {})}
                    onClick={() => setCursors((c) => [...c, pageInfo.endCursor])}
                >
                    Trang sau
                </s-button>
            </s-stack>
        </s-page>
    );
}
