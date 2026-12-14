import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import OrderHistoryView from '../components/order-history/OrderHistoryView';
import { api } from '../lib/api';
import { filtersToParams, filtersToQuery, numericId, readFilters } from '../lib/orderHistory';
import { useApi } from '../lib/useApi';

const toast = (message, options) => window.shopify.toast.show(message, options);

/**
 * US5 · FE-1/2/4: lịch sử thay đổi đơn của shop. Bộ lọc nằm trên URL (?type=…&order=…&from=…&to=…&customer=…&page=…)
 * để dán link chia sẻ được; đổi bộ lọc → về trang 1.
 */
export default function OrderHistoryPage() {
    const navigate = useNavigate();
    const [params, setParams] = useSearchParams();
    const filters = readFilters(params);
    const queryKey = params.toString();

    const types = useApi('/order-events/types');

    // Danh sách: giữ trang cũ trong lúc tải trang mới (đỡ nhảy), bỏ đi khi lỗi để không hiện dữ liệu sai bộ lọc.
    const [list, setList] = useState(null);
    const [listError, setListError] = useState(null);
    const [loading, setLoading] = useState(true);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        let active = true;
        setLoading(true);
        setListError(null);
        api('/order-events', { query: filtersToQuery(readFilters(new URLSearchParams(queryKey))) })
            .then((res) => active && setList(res))
            .catch((e) => {
                if (!active) return;
                setList(null);
                setListError(e);
            })
            .finally(() => active && setLoading(false));
        return () => {
            active = false;
        };
    }, [queryKey, attempt]);

    // Cài đặt ghi vết
    const [settings, setSettings] = useState(null);
    const [settingsError, setSettingsError] = useState(null);
    const [saving, setSaving] = useState(false);

    const loadSettings = useCallback(async () => {
        setSettingsError(null);
        try {
            setSettings((await api('/settings/order-history')).data);
        } catch (e) {
            setSettingsError(e);
        }
    }, []);

    useEffect(() => {
        loadSettings();
    }, [loadSettings]);

    async function toggleSync(checked) {
        const previous = settings;
        setSettings({ ...settings, sync_to_shopify: checked }); // phản hồi ngay; lỗi thì trả lại
        setSaving(true);
        try {
            const { data } = await api('/settings/order-history', { method: 'PUT', body: { sync_to_shopify: checked } });
            setSettings(data);
            toast(data.sync_to_shopify ? 'Đã bật đồng bộ tóm tắt lên Shopify' : 'Đã tắt đồng bộ tóm tắt lên Shopify');
        } catch (e) {
            setSettings(previous);
            toast(e.message, { isError: true });
        } finally {
            setSaving(false);
        }
    }

    const applyFilters = (next) => setParams(filtersToParams(next));
    const customerName = list?.data?.find((e) => String(e.customer?.id) === filters.customer)?.customer;

    return (
        <OrderHistoryView
            types={types.data?.data}
            list={list}
            loading={loading}
            error={listError ?? types.error}
            filters={filters}
            customerName={customerName ? customerName.name || customerName.email : undefined}
            sync={{ settings, saving, error: settingsError }}
            onFilterChange={(patch) => applyFilters({ ...filters, ...patch, page: 1 })}
            onClearFilters={() => applyFilters(readFilters(new URLSearchParams()))}
            onPage={(page) => applyFilters({ ...filters, page })}
            onRetry={() => {
                if (types.error) types.reload();
                setAttempt((n) => n + 1);
            }}
            onOpenOrder={(event) => navigate(`/orders/${numericId(event.order_id)}/history`)}
            onOpenCustomer={(customer) => navigate(`/customers/${customer.id}/history`)}
            onToggleSync={toggleSync}
            onRetrySync={loadSettings}
        />
    );
}
