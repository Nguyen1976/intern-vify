import { formatPrice, limitRows } from '../../lib/billing';
import './billing.css';

const DOWNGRADE_MODAL = 'downgrade-free-modal';

/** Bảng so sánh gói. canChange = false khi đang chờ Shopify xác nhận thanh toán. */
export default function PlanCards({ plans, onSelect, pendingKey, canChange = true }) {
    const current = plans.find((p) => p.current);
    const free = plans.find((p) => p.price === null);

    return (
        <>
            <div className="plan-grid">
                {plans.map((plan) => (
                    <div key={plan.key} className={`plan-card${plan.current ? ' plan-card--current' : ''}`}>
                        <s-stack gap="small-300">
                            <s-stack direction="inline" gap="small-200" alignItems="center">
                                <s-heading>{plan.name}</s-heading>
                                {plan.current && <s-badge tone="success">Đang dùng</s-badge>}
                            </s-stack>
                            <s-text color="subdued">{formatPrice(plan.price)}</s-text>
                        </s-stack>

                        <dl>
                            {limitRows(plan.limits).map(([label, value]) => (
                                <div key={label}>
                                    <dt>{label}</dt>
                                    <dd>{value}</dd>
                                </div>
                            ))}
                        </dl>

                        {canChange && !plan.current && (
                            <PlanButton plan={plan} current={current} onSelect={onSelect} pendingKey={pendingKey} />
                        )}
                    </div>
                ))}
            </div>

            {free && !free.current && (
                <s-modal id={DOWNGRADE_MODAL} heading={`Huỷ gói ${current?.name}?`}>
                    <s-paragraph>Hạn mức gói {free.name} áp dụng ngay:</s-paragraph>
                    <s-unordered-list>
                        {limitRows(free.limits).map(([label, value]) => (
                            <s-list-item key={label}>
                                {label}: {value}
                            </s-list-item>
                        ))}
                    </s-unordered-list>
                    <s-paragraph>Nếu đã dùng quá số lượt này trong tháng, bạn sẽ không sửa thêm đơn được tới tháng sau.</s-paragraph>
                    <s-button
                        slot="primary-action"
                        variant="primary"
                        tone="critical"
                        commandFor={DOWNGRADE_MODAL}
                        command="--hide"
                        onClick={() => onSelect(free)}
                    >
                        Hạ về {free.name}
                    </s-button>
                    <s-button slot="secondary-actions" commandFor={DOWNGRADE_MODAL} command="--hide">
                        Giữ gói hiện tại
                    </s-button>
                </s-modal>
            )}
        </>
    );
}

function PlanButton({ plan, current, onSelect, pendingKey }) {
    const state = { loading: pendingKey === plan.key, disabled: pendingKey !== null };

    // Hạ về Free mất quyền lợi ngay nên phải xác nhận; gói trả phí đã có trang duyệt của Shopify.
    if (plan.price === null) {
        return (
            <s-button {...state} commandFor={DOWNGRADE_MODAL} command="--show">
                Hạ về {plan.name}
            </s-button>
        );
    }

    const upgrade = plan.price > (current?.price ?? 0);

    return (
        <s-button {...state} variant={upgrade ? 'primary' : 'secondary'} onClick={() => onSelect(plan)}>
            {upgrade ? `Nâng lên ${plan.name}` : `Đổi xuống ${plan.name}`}
        </s-button>
    );
}
