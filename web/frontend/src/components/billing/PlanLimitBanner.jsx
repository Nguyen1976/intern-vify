import { formatDateTime } from '../../lib/billing';

/**
 * Banner dùng chung cho lỗi 402 plan_limit_exceeded của mọi thao tác.
 *
 *   catch (e) {
 *       if (e.code === 'plan_limit_exceeded') setLimitError(e.data);
 *       else window.shopify.toast.show(e.message, { isError: true });
 *   }
 *   <PlanLimitBanner error={limitError} onUpgrade={() => navigate(limitError.upgrade_url)} />
 */
export default function PlanLimitBanner({ error, onUpgrade }) {
    if (!error) return null;

    const outOfQuota = error.used !== undefined; // lỗi trần items mỗi lần không có used / resets_at

    return (
        <s-banner tone="critical" heading={outOfQuota ? 'Đã hết lượt trong kỳ' : 'Vượt giới hạn của gói'}>
            <s-paragraph>{error.message}</s-paragraph>
            {error.resets_at && <s-paragraph>Lượt sẽ được làm mới lúc {formatDateTime(error.resets_at)}.</s-paragraph>}
            <s-button slot="secondary-actions" onClick={onUpgrade}>
                Nâng gói
            </s-button>
        </s-banner>
    );
}
