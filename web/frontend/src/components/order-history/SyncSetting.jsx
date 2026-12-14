import { useElementEvent } from '../../lib/useElementEvent';

/**
 * Công tắc "Đồng bộ tóm tắt lên đơn hàng Shopify" (diagram/us5/05-sync-to-shopify).
 *   settings  data của GET /api/settings/order-history (null khi đang tải / lỗi)
 *   saving    đang PUT → khoá công tắc
 *   onToggle(checked)
 */
export default function SyncSetting({ settings, saving, error, onToggle, onRetry }) {
    const ref = useElementEvent('change', (e) => onToggle(Boolean(e.currentTarget.checked)));
    const loading = !settings && !error;

    return (
        <s-section heading="Ghi vết lên Shopify">
            <s-stack gap="small-200">
                {error && (
                    <s-banner tone="critical" heading="Không tải được cài đặt">
                        <s-paragraph>{error.message}</s-paragraph>
                        <s-button slot="secondary-actions" onClick={onRetry}>
                            Thử lại
                        </s-button>
                    </s-banner>
                )}
                <s-switch
                    ref={ref}
                    label="Đồng bộ tóm tắt lên đơn hàng Shopify"
                    details="Tóm tắt các lần thay đổi gần nhất hiện trong mục Metafields của trang đơn hàng (có thể ghim). Shopify không cho ứng dụng ghi vào dòng thời gian của đơn."
                    checked={Boolean(settings?.sync_to_shopify)}
                    disabled={saving || loading || Boolean(error) || undefined}
                />
                {settings && (
                    <s-text color="subdued">
                        Lịch sử thay đổi được giữ {settings.retention_days} ngày; bản ghi cũ hơn tự động bị xoá.
                    </s-text>
                )}
            </s-stack>
        </s-section>
    );
}
