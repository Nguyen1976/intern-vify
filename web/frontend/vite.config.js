import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';

/*
 * `shopify app dev` chạy Vite với role "frontend" và truyền vào:
 *   FRONTEND_PORT  cổng Vite phải nghe (proxy của CLI chuyển mọi request tới đây)
 *   BACKEND_PORT   cổng Laravel  -> Vite proxy /api, /authenticate, /webhook sang đó
 *   HMR_SERVER_PORT cổng websocket HMR (khai trong [hmr_server] của shopify.web.toml)
 *   HOST           URL tunnel công khai, SHOPIFY_API_KEY
 */
const host = (process.env.HOST || 'localhost').replace(/^https?:\/\//, '').replace(/\/$/, '');

/*
 * Laravel sinh URL tuyệt đối (vd. redirect_uri của OAuth) từ Host + X-Forwarded-*.
 * KHÔNG dùng `xfwd`: chặng CLI -> Vite là http nên nó gửi X-Forwarded-Port: 80 / Proto: http,
 * làm redirect_uri thành https://<tunnel>:80/authenticate và Shopify từ chối (not whitelisted).
 * Request đi qua tunnel luôn là https cổng 443, nên khai báo thẳng.
 */
const backend = {
    target: `http://127.0.0.1:${process.env.BACKEND_PORT || 8000}`,
    changeOrigin: false, // giữ Host của tunnel
    headers:
        host === 'localhost'
            ? {}
            : { 'X-Forwarded-Proto': 'https', 'X-Forwarded-Port': '443', 'X-Forwarded-Host': host },
};
/*
 * HMR qua tunnel: websocket server nghe trên localhost:HMR_SERVER_PORT (proxy của CLI chuyển
 * mọi websocket tới đó). KHÔNG đặt `host`: Vite sẽ bind websocket vào host đó (IP tunnel)
 * và proxy của CLI không kết nối được. Trình duyệt tự nối wss://<domain tunnel>:443.
 */
const hmr =
    host === 'localhost'
        ? { protocol: 'ws', host: 'localhost', port: 64999, clientPort: 64999 }
        : {
              protocol: 'wss',
              port: Number(process.env.HMR_SERVER_PORT || process.env.FRONTEND_PORT),
              clientPort: 443,
          };

/** Khi dev: thay %SHOPIFY_API_KEY% trong index.html. Khi build: giữ nguyên để Laravel thay lúc phục vụ. */
const injectApiKey = {
    name: 'inject-shopify-api-key',
    apply: 'serve',
    transformIndexHtml: (html) => html.replaceAll('%SHOPIFY_API_KEY%', process.env.SHOPIFY_API_KEY ?? ''),
};

export default defineConfig(({ command }) => ({
    root: fileURLToPath(new URL('.', import.meta.url)),
    // Build ra public/spa của Laravel -> production chỉ cần 1 server
    base: command === 'build' ? '/spa/' : '/',
    plugins: [react(), injectApiKey],
    build: {
        outDir: '../backend/public/spa',
        emptyOutDir: true,
    },
    server: {
        host: 'localhost',
        port: Number(process.env.FRONTEND_PORT || 5173),
        strictPort: true,
        allowedHosts: true, // request đi qua tunnel mang Host của tunnel
        hmr,
        headers: {
            'Content-Security-Policy': 'frame-ancestors https://admin.shopify.com https://*.myshopify.com;',
        },
        proxy: {
            '^/api(/|$)': backend,
            '^/authenticate': backend,
            '^/webhook': backend,
            '^/billing': backend,
        },
    },
}));
