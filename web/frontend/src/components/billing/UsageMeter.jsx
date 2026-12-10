import { formatDate, formatDateTime, formatNumber, usageStatus } from '../../lib/billing';
import './billing.css';

const BADGE = {
    unlimited: { tone: 'info', text: 'Không giới hạn' },
    exceeded: { tone: 'critical', text: 'Hết lượt' },
    warning: { tone: 'warning', text: 'Sắp hết lượt' },
};

/** Thanh "đã dùng / hạn mức" của kỳ hiện tại. usage = data.usage.order_edits_per_month */
export default function UsageMeter({ usage }) {
    const status = usageStatus(usage);
    const badge = BADGE[status];
    const unlimited = status === 'unlimited';

    return (
        <s-stack gap="small-200">
            <s-stack direction="inline" gap="small-200" alignItems="center">
                <s-text type="strong">
                    {unlimited
                        ? `Đã dùng ${formatNumber(usage.used)} lượt`
                        : `${formatNumber(usage.used)} / ${formatNumber(usage.limit)} lượt`}
                </s-text>
                {badge && <s-badge tone={badge.tone}>{badge.text}</s-badge>}
            </s-stack>

            {!unlimited && (
                <div
                    className={`usage-bar usage-bar--${status}`}
                    role="progressbar"
                    aria-label="Lượt sửa đơn đã dùng"
                    aria-valuemin={0}
                    aria-valuemax={usage.limit}
                    aria-valuenow={Math.min(usage.used, usage.limit)}
                    aria-valuetext={`${usage.used} trên ${usage.limit} lượt`}
                >
                    <div style={{ width: `${Math.min(usage.percent, 100)}%` }} />
                </div>
            )}

            <s-paragraph color="subdued">
                {!unlimited && `Còn ${formatNumber(usage.remaining)} lượt · `}
                Kỳ {formatDate(usage.period_start)} – {formatDate(usage.period_end)} · Làm mới lúc{' '}
                {formatDateTime(usage.period_end)}
            </s-paragraph>
        </s-stack>
    );
}
