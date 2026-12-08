import { StrictMode, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Route, Routes, useNavigate } from 'react-router';
import HomePage from './pages/HomePage';
import ProductsPage from './pages/ProductsPage';

/** Khi bấm menu bên trái của Admin (ui-nav-menu), App Bridge phát sự kiện này để SPA tự điều hướng. */
function NavigationBridge() {
    const navigate = useNavigate();

    useEffect(() => {
        const onNavigate = (event) => {
            const href = event.target?.getAttribute?.('href');
            if (href) navigate(href);
        };
        document.addEventListener('shopify:navigate', onNavigate);
        return () => document.removeEventListener('shopify:navigate', onNavigate);
    }, [navigate]);

    return null;
}

function App() {
    return (
        <BrowserRouter>
            <NavigationBridge />
            <ui-nav-menu>
                <a href="/" rel="home">Trang chủ</a>
                <a href="/products">Sản phẩm</a>
            </ui-nav-menu>
            <Routes>
                <Route path="/" element={<HomePage />} />
                <Route path="/products" element={<ProductsPage />} />
                <Route path="*" element={<HomePage />} />
            </Routes>
        </BrowserRouter>
    );
}

createRoot(document.getElementById('root')).render(
    <StrictMode>
        <App />
    </StrictMode>,
);
