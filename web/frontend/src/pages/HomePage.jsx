import { useState } from 'react';
import UsageSummary from '../components/billing/UsageSummary';
import { api } from '../lib/api';
import { useApi } from '../lib/useApi';

export default function HomePage() {
    const { data, error, loading, reload } = useApi('/shop');
    const [syncing, setSyncing] = useState(false);
    const shop = data?.data;

    async function sync() {
        setSyncing(true);
        try {
            await api('/shop/sync', { method: 'POST' });
            await reload();
            window.shopify.toast.show('Đã đồng bộ thông tin shop');
        } catch (e) {
            window.shopify.toast.show(e.message, { isError: true });
        } finally {
            setSyncing(false);
        }
    }

    return (
        <s-page heading="Trang chủ">
            <s-button slot="primary-action" onClick={sync} {...(syncing ? { loading: '' } : {})}>
                Đồng bộ lại
            </s-button>

            {error && <s-banner tone="critical">{error.message}</s-banner>}

            <UsageSummary />

            <s-section heading="Thông tin shop">
                {loading && !shop ? (
                    <s-spinner accessibilityLabel="Đang tải" />
                ) : shop ? (
                    <s-stack gap="small-200">
                        <s-text type="strong">{shop.name}</s-text>
                        <s-paragraph>Domain: {shop.myshopify_domain}</s-paragraph>
                        <s-paragraph>Email: {shop.email ?? '—'}</s-paragraph>
                        <s-paragraph>Tiền tệ: {shop.currency_code} · Múi giờ: {shop.iana_timezone}</s-paragraph>
                        <s-paragraph>
                            Gói Shopify của cửa hàng: {shop.plan_name ?? '—'}{' '}
                            {shop.plan_partner_development && <s-badge tone="info">Dev store</s-badge>}
                        </s-paragraph>
                        <s-paragraph tone="subdued">
                            Đồng bộ lúc: {shop.synced_at ? new Date(shop.synced_at).toLocaleString('vi-VN') : '—'}
                        </s-paragraph>
                    </s-stack>
                ) : null}
            </s-section>
        </s-page>
    );
}
