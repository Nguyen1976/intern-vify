import { StrictMode, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Route, Routes, useNavigate } from 'react-router';
import RequireShop from './components/RequireShop';
import BillingPage from './pages/BillingPage';
import CustomerTimelinePage from './pages/CustomerTimelinePage';
import HomePage from './pages/HomePage';
import LoginPage from './pages/LoginPage';
import OrderHistoryPage from './pages/OrderHistoryPage';
import OrderTimelinePage from './pages/OrderTimelinePage';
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
            <Routes>
                <Route path="/login" element={<LoginPage />} />
                <Route element={<RequireShop />}>
                    <Route path="/" element={<HomePage />} />
                    <Route path="/products" element={<ProductsPage />} />
                    <Route path="/billing" element={<BillingPage />} />
                    <Route path="/order-history" element={<OrderHistoryPage />} />
                    <Route path="/orders/:orderId/history" element={<OrderTimelinePage />} />
                    <Route path="/customers/:customerId/history" element={<CustomerTimelinePage />} />
                    <Route path="*" element={<HomePage />} />
                </Route>
            </Routes>
        </BrowserRouter>
    );
}

createRoot(document.getElementById('root')).render(
    <StrictMode>
        <App />
    </StrictMode>,
);
