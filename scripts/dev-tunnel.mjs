// `npm run dev:tunnel`: chạy `shopify app dev` với tunnel cố định, trên cả macOS/Linux lẫn Windows.
// Viết bằng Node vì cú pháp `VAR=giá-trị lệnh` và `$VAR` trong package.json không chạy được trên cmd của Windows.
import { spawn } from 'node:child_process';

const tunnelUrl = process.env.TUNNEL_URL;
if (!tunnelUrl) {
    console.error('Thiếu TUNNEL_URL, ví dụ: TUNNEL_URL=https://<domain-cua-ban>:8000 npm run dev:tunnel');
    process.exit(1);
}

// Proxy của CLI nghe trên 127.0.0.1 thay vì ::1, để tunnel trỏ vào IPv4 không bị 502.
const nodeOptions = [process.env.NODE_OPTIONS, '--dns-result-order=ipv4first'].filter(Boolean).join(' ');

const args = ['app', 'dev', `--tunnel-url=${tunnelUrl}`, ...process.argv.slice(2)];
const options = { stdio: 'inherit', env: { ...process.env, NODE_OPTIONS: nodeOptions } };

// Trên Windows `shopify` là shopify.cmd nên phải chạy qua shell, với một chuỗi lệnh có tham số đặt trong ngoặc kép.
const child = process.platform === 'win32'
    ? spawn(['shopify', ...args.map((a) => `"${a.replaceAll('"', '\\"')}"`)].join(' '), { ...options, shell: true })
    : spawn('shopify', args, options);

child.on('exit', (code, signal) => process.exit(signal ? 1 : (code ?? 0)));
