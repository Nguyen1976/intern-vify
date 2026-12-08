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
const backend = {
    target: `http://127.0.0.1:${process.env.BACKEND_PORT || 8000}`,
    changeOrigin: false, // giữ Host của tunnel để Laravel sinh URL đúng
    xfwd: true,
};

const host = (process.env.HOST || 'localhost').replace(/^https?:\/\//, '').replace(/\/$/, '');
const hmr =
    host === 'localhost'
        ? { protocol: 'ws', host: 'localhost', port: 64999, clientPort: 64999 }
        : {
              protocol: 'wss',
              host,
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
            '^/login': backend,
            '^/billing': backend,
        },
    },
}));
