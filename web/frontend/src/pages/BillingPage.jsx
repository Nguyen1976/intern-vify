import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import BillingView from '../components/billing/BillingView';
import { api } from '../lib/api';
import { PENDING_PLAN_KEY } from '../lib/billing';
import { navigateTop } from '../lib/shopify';

const MAX_ATTEMPTS = 5;
const RETRY_MS = 2000;

const toast = (message, options) => window.shopify.toast.show(message, options);

export default function BillingPage() {
    const navigate = useNavigate();
    const [params] = useSearchParams();
    // Chỉ đọc lúc mở trang: sau đó charge_id được xoá khỏi URL.
    const [returned] = useState(() => params.has('charge_id'));
    const [billing, setBilling] = useState(null);
    const [error, setError] = useState(null);
    const [confirm, setConfirm] = useState(returned ? 'confirming' : null);
    const [pendingKey, setPendingKey] = useState(null);

    const load = useCallback(async (query) => {
        setError(null);
        try {
            const { data } = await api('/billing', { query });
            setBilling(data);
            return data;
        } catch (e) {
            setError(e);
            return null;
        }
    }, []);

    useEffect(() => {
        if (!returned) {
            load();
            return undefined;
        }

        // Webhook có thể tới sau khi chủ shop đã quay về → hỏi lại vài lần (diagram us2/09).
        let active = true;
        let timer;
        const expected = sessionStorage.getItem(PENDING_PLAN_KEY);

        const check = async (attempt) => {
            const data = await load({ refresh: 1 });
            if (!active) return;

            const matched = Boolean(expected) && data?.plan.key === expected;
            if (expected && !matched && attempt < MAX_ATTEMPTS) {
                timer = setTimeout(() => check(attempt + 1), RETRY_MS);
                return;
            }

            if (matched) toast(`Đã chuyển sang gói ${data.plan.name}`);
            sessionStorage.removeItem(PENDING_PLAN_KEY);
            setConfirm(expected && !matched ? 'timeout' : null);
            navigate('/billing', { replace: true });
        };
        check(1);

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [returned, load, navigate]);

    async function select(plan) {
        setPendingKey(plan.key);
        setConfirm(null);
        try {
            const { data } = await api('/billing/subscribe', { method: 'POST', body: { plan: plan.key } });

            if (data.confirmation_url) {
                sessionStorage.setItem(PENDING_PLAN_KEY, plan.key);
                navigateTop(data.confirmation_url); // trang duyệt của Shopify; giữ nút khoá trong lúc rời trang
                return;
            }

            toast(`Đã chuyển về gói ${plan.name}`);
            await load();
        } catch (e) {
            toast(e.message, { isError: true });
        }
        setPendingKey(null);
    }

    return (
        <BillingView
            billing={billing}
            error={error}
            confirm={confirm}
            pendingKey={pendingKey}
            onSelect={select}
            onRetry={() => load()}
        />
    );
}
