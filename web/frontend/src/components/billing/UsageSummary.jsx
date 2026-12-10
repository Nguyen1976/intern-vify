import { useNavigate } from 'react-router';
import { useApi } from '../../lib/useApi';
import UsageMeter from './UsageMeter';

/** Tóm tắt lượt dùng trên trang chủ. Lỗi tải thì ẩn đi: trang Gói cước mới là nơi báo lỗi. */
export default function UsageSummary() {
    const navigate = useNavigate();
    const { data } = useApi('/billing');
    const billing = data?.data;
    if (!billing) return null;

    return (
        <s-section heading={`Gói ứng dụng: ${billing.plan.name}`}>
            <s-stack gap="base">
                <UsageMeter usage={billing.usage.order_edits_per_month} />
                <s-stack direction="inline">
                    <s-button onClick={() => navigate('/billing')}>Xem gói cước</s-button>
                </s-stack>
            </s-stack>
        </s-section>
    );
}
