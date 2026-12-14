import { StrictMode, useState } from 'react';
import { createRoot } from 'react-dom/client';
import BillingView from '../components/billing/BillingView';
import PlanLimitBanner from '../components/billing/PlanLimitBanner';
import SelectionLimitNotice from '../components/billing/SelectionLimitNotice';
import VisibleOrdersNotice from '../components/billing/VisibleOrdersNotice';
import { billing, ITEMS_ERROR, QUOTA_ERROR } from './fixtures';
import OrderHistoryPreview from './OrderHistoryPreview';

const STATES = {
    free: ['Free bình thường', { billing: billing('free', 12) }],
    near: ['Free gần ngưỡng', { billing: billing('free', 42) }],
    exceeded: ['Free hết lượt', { billing: billing('free', 50) }],
    orders: ['Vượt 10 items + 50 đơn', null],
    blocked: ['Server chặn (402)', null],
    starter: ['Trả phí (Starter)', { billing: billing('starter', 90) }],
    pro: ['Pro gần ngưỡng', { billing: billing('pro', 870) }],
    enterprise: ['Enterprise', { billing: billing('enterprise', 3240) }],
    downgraded: ['Vừa hạ về Free', { billing: billing('free', 180, 'shopify') }],
    confirming: ['Đang xác nhận thanh toán', { billing: billing('free', 42), confirm: 'confirming' }],
    timeout: ['Chưa thấy gói mới', { billing: billing('free', 42), confirm: 'timeout' }],
    error: ['Lỗi tải', { billing: null, error: new Error('Lỗi 500') }],
    // US5 · Lịch sử đơn
    history: ['Lịch sử đơn', { history: 'list' }],
    'history-empty': ['Lịch sử: rỗng', { history: 'empty' }],
    'history-loading': ['Lịch sử: đang tải', { history: 'loading' }],
    'history-error': ['Lịch sử: lỗi', { history: 'error' }],
    'history-invalid': ['Lịch sử: lọc sai (422)', { history: 'invalid' }],
    timeline: ['Dòng thời gian 1 đơn', { history: 'timeline' }],
    'timeline-empty': ['Đơn chưa có thay đổi', { history: 'timeline-empty' }],
    customer: ['Lịch sử theo khách', { history: 'customer' }],
};

const noop = () => {};

/** Màn mẫu: chưa có trang đơn hàng thật (US khác), chỉ để xem hai giới hạn của Free đặt ở đâu. */
function OrdersSample() {
    const [selected, setSelected] = useState(12);
    const max = 10;

    return (
        <s-page heading="Đơn hàng (màn mẫu)">
            <VisibleOrdersNotice max={50} planName="Free" onUpgrade={noop} />
            <SelectionLimitNotice selected={selected} max={max} planName="Free" onUpgrade={noop} />
            <s-section heading="Chọn items cần xử lý">
                <s-stack gap="base">
                    <s-stack direction="inline" gap="base" alignItems="center">
                        <s-button onClick={() => setSelected((n) => Math.max(0, n - 1))}>Bỏ bớt 1</s-button>
                        <s-button onClick={() => setSelected((n) => n + 1)}>Chọn thêm 1</s-button>
                        <s-text>Đang chọn: {selected}</s-text>
                    </s-stack>
                    <s-stack direction="inline">
                        <s-button variant="primary" disabled={selected === 0 || selected > max}>
                            Chỉnh sửa {selected} items
                        </s-button>
                    </s-stack>
                </s-stack>
            </s-section>
        </s-page>
    );
}

function Preview() {
    const [key, setKey] = useState(() => {
        const wanted = new URLSearchParams(window.location.search).get('state');
        return STATES[wanted] ? wanted : 'free';
    });
    const [log, setLog] = useState('');

    function show(next) {
        setKey(next);
        setLog('');
        window.history.replaceState(null, '', `?state=${next}`);
    }

    return (
        <>
            <s-box padding="base">
                <s-stack direction="inline" gap="small-200">
                    {Object.entries(STATES).map(([k, [label]]) => (
                        <s-button key={k} variant={k === key ? 'primary' : 'secondary'} onClick={() => show(k)}>
                            {label}
                        </s-button>
                    ))}
                </s-stack>
                {log && <s-paragraph color="subdued">{log}</s-paragraph>}
            </s-box>

            {STATES[key][1]?.history ? (
                <OrderHistoryPreview key={key} mode={STATES[key][1].history} onLog={setLog} />
            ) : key === 'orders' ? (
                <OrdersSample />
            ) : key === 'blocked' ? (
                <s-page heading="Khi server trả 402">
                    <PlanLimitBanner error={QUOTA_ERROR} onUpgrade={() => show('free')} />
                    <PlanLimitBanner error={ITEMS_ERROR} onUpgrade={() => show('free')} />
                </s-page>
            ) : (
                <BillingView
                    key={key}
                    {...STATES[key][1]}
                    onSelect={(plan) => setLog(`(Xem thử) Sẽ gọi POST /api/billing/subscribe {"plan":"${plan.key}"}`)}
                    onRetry={noop}
                />
            )}
        </>
    );
}

createRoot(document.getElementById('root')).render(
    <StrictMode>
        <Preview />
    </StrictMode>,
);
