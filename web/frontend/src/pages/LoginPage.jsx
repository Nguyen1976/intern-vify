import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import { verifySession } from '../lib/api';
import { navigateTop, normalizeShopDomain } from '../lib/shopify';

const SERVER_ERRORS = {
    invalid_shop: 'Tên miền không hợp lệ. Hãy nhập dạng ten-cua-hang.myshopify.com.',
    oauth_failed: 'Không hoàn tất được xác thực với Shopify. Vui lòng thử lại.',
};

/**
 * Màn đăng nhập:
 *  - Đã có ngữ cảnh shop hợp lệ từ Shopify (đang nhúng trong Admin, session token đúng) -> vào thẳng trang chủ.
 *  - Chưa có -> hiển thị ô nhập tên miền .myshopify.com để bắt đầu OAuth.
 */
export default function LoginPage() {
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const [checking, setChecking] = useState(true);
    const [shop, setShop] = useState('');
    const [error, setError] = useState(SERVER_ERRORS[params.get('error')] ?? '');

    useEffect(() => {
        let active = true;
        verifySession().then((verifiedShop) => {
            if (!active) return;
            if (verifiedShop) {
                navigate('/', { replace: true });
            } else {
                setChecking(false);
            }
        });
        return () => {
            active = false;
        };
    }, [navigate]);

    function submit(event) {
        event.preventDefault();
        const domain = normalizeShopDomain(shop);
        if (!domain) {
            setError(SERVER_ERRORS.invalid_shop);
            return;
        }
        setError('');
        navigateTop(`/authenticate?shop=${encodeURIComponent(domain)}`);
    }

    if (checking) {
        return (
            <main style={styles.wrapper}>
                <p style={styles.muted}>Đang kiểm tra phiên làm việc…</p>
            </main>
        );
    }

    return (
        <main style={styles.wrapper}>
            <form onSubmit={submit} style={styles.card} noValidate>
                <h1 style={styles.title}>Đăng nhập ứng dụng</h1>
                <p style={styles.muted}>Nhập tên miền cửa hàng Shopify của bạn để cài đặt hoặc đăng nhập.</p>

                <label htmlFor="shop" style={styles.label}>
                    Tên miền cửa hàng
                </label>
                <input
                    id="shop"
                    name="shop"
                    type="text"
                    inputMode="url"
                    autoComplete="off"
                    autoFocus
                    placeholder="ten-cua-hang.myshopify.com"
                    value={shop}
                    onChange={(e) => setShop(e.target.value)}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? 'shop-error' : undefined}
                    style={{ ...styles.input, ...(error ? styles.inputError : null) }}
                />
                {error && (
                    <p id="shop-error" role="alert" style={styles.error}>
                        {error}
                    </p>
                )}

                <button type="submit" style={styles.button}>
                    Đăng nhập với Shopify
                </button>
            </form>
        </main>
    );
}

const styles = {
    wrapper: {
        minHeight: '100vh',
        display: 'grid',
        placeItems: 'center',
        background: '#f1f1f1',
        fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
        padding: 16,
    },
    card: {
        width: '100%',
        maxWidth: 420,
        background: '#fff',
        borderRadius: 12,
        padding: 24,
        boxShadow: '0 1px 3px rgba(0,0,0,.12)',
        display: 'flex',
        flexDirection: 'column',
        gap: 8,
    },
    title: { fontSize: 20, margin: 0 },
    muted: { color: '#616161', margin: '0 0 8px' },
    label: { fontWeight: 600, fontSize: 14 },
    input: { padding: '10px 12px', fontSize: 14, borderRadius: 8, border: '1px solid #8a8a8a' },
    inputError: { borderColor: '#d72c0d' },
    error: { color: '#d72c0d', fontSize: 13, margin: 0 },
    button: {
        marginTop: 8,
        padding: '10px 12px',
        fontSize: 14,
        fontWeight: 600,
        borderRadius: 8,
        border: 'none',
        background: '#303030',
        color: '#fff',
        cursor: 'pointer',
    },
};
