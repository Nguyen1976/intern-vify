import { useEffect, useState } from 'react';
import { Outlet, useNavigate } from 'react-router';
import { verifySession } from '../lib/api';

/**
 * Bảo vệ các trang của app: chỉ hiển thị khi server xác nhận session token hợp lệ.
 * Không có ngữ cảnh shop hợp lệ -> chuyển về màn đăng nhập.
 */
export default function RequireShop() {
    const navigate = useNavigate();
    const [shop, setShop] = useState(null);

    useEffect(() => {
        let active = true;
        verifySession().then((verifiedShop) => {
            if (!active) return;
            if (verifiedShop) {
                setShop(verifiedShop);
            } else {
                navigate('/login', { replace: true });
            }
        });
        return () => {
            active = false;
        };
    }, [navigate]);

    if (!shop) {
        return (
            <s-page>
                <s-spinner accessibilityLabel="Đang xác thực" />
            </s-page>
        );
    }

    return (
        <>
            <ui-nav-menu>
                <a href="/" rel="home">
                    Trang chủ
                </a>
                <a href="/products">Sản phẩm</a>
                <a href="/order-history">Lịch sử đơn</a>
                <a href="/billing">Gói cước</a>
            </ui-nav-menu>
            <Outlet context={{ shop }} />
        </>
    );
}
