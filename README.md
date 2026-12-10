# intern-vify

Shopify app nhúng trong Shopify Admin:

- **Frontend**: React 19 + Vite + Polaris web components, chạy trong iframe của Admin, xác thực bằng App Bridge (session token).
- **Backend**: Laravel 13 (package `kyon147/laravel-shopify`), cung cấp API cho React và là nơi duy nhất gọi Shopify Admin API.
- **Shopify CLI** chạy cả hai, dựng tunnel và nối app với dev store.

> **Quy trình nhánh: đọc [CONTRIBUTING.md](CONTRIBUTING.md) trước khi code.**
> Không push trực tiếp lên `main`. Mọi việc tạo nhánh từ `dev` (`feature/…`, `fix/…`) rồi mở PR vào `dev`.

## Cấu trúc thư mục

```
.
├── shopify.app.toml          # cấu hình app (scopes, webhooks, URLs)
├── package.json              # npm workspaces + các lệnh tắt (dev, build, deploy)
├── extensions/               # Shopify extensions (nếu có)
└── web/
    ├── frontend/             # React + Vite          (shopify.web.toml: role frontend)
    │   ├── index.html
    │   ├── vite.config.js    # proxy /api, /authenticate, /webhook sang Laravel
    │   └── src/              # pages/, components/, lib/
    ├── backend/              # Laravel API           (shopify.web.toml: role backend)
    │   ├── app/  routes/  config/  database/  tests/
    │   └── public/spa/       # bản build của frontend (production), không commit
    ├── worker/               # chỉ có shopify.web.toml (role background): chạy queue worker của backend
    └── scheduler/            # chỉ có shopify.web.toml (role background): chạy lệnh định kỳ (schedule:work)
```

Luồng request khi dev:

```
Shopify Admin ─► tunnel ─► proxy của Shopify CLI ─► Vite (React)
                                                      └─ /api, /authenticate, /webhook ─► Laravel ─► Shopify API
```

## Yêu cầu

| Công cụ | Phiên bản |
|---|---|
| PHP | ≥ 8.3 |
| Composer | 2.x |
| Node.js | ≥ 20 (đang dùng 24) |
| PostgreSQL | ≥ 15 |
| Shopify CLI | mới nhất: `npm install -g @shopify/cli@latest` |

Bạn cần có sẵn **app dev riêng** trên Shopify (client id và secret) và một **dev store**. Phần tạo app không nằm trong README này.

## Cài đặt

```sh
git clone https://github.com/Nguyen1976/intern-vify.git
cd intern-vify

# 1. Frontend (npm workspaces: cài từ thư mục gốc)
npm install

# 2. Backend
cd web/backend
composer install
cp .env.example .env
php artisan key:generate
```

### Cấu hình `web/backend/.env`

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=shopify_app
DB_USERNAME=laravel
DB_PASSWORD=secret

SHOPIFY_API_KEY=<client id của app dev>
SHOPIFY_API_SECRET=<client secret của app dev>
```

Không sửa `SHOPIFY_API_VERSION` và `SHOPIFY_API_SCOPES`: chúng phải trùng với `shopify.app.toml` (có test kiểm tra).
Khi chạy qua `shopify app dev`, CLI tự truyền key, secret và scopes vào Laravel, nhưng `.env` vẫn cần cho lúc chạy test hoặc lệnh artisan.

### Tạo database

```sh
createdb shopify_app                 # hoặc tạo bằng công cụ bạn quen dùng
php artisan migrate                  # vẫn ở web/backend
```

### Lưu ý cho Windows

- **PostgreSQL bắt buộc có mật khẩu**: bộ cài trên Windows không cho kết nối local không mật khẩu như Homebrew trên macOS, nên phải điền `DB_PASSWORD`.
- **PHP cần bộ chứng chỉ CA**: PHP cài trên Windows (winget, zip) thường không có, gọi Shopify sẽ lỗi `cURL error 60` và OAuth báo "Không hoàn tất được xác thực".
  Mở file `php.ini` (xem bằng `php --ini`), sửa hai dòng sau trỏ tới một file CA bundle, ví dụ bản đi kèm Git for Windows:

  ```ini
  curl.cainfo = "C:\Program Files\Git\usr\ssl\certs\ca-bundle.crt"
  openssl.cafile = "C:\Program Files\Git\usr\ssl\certs\ca-bundle.crt"
  ```

## Chạy dev

Ở thư mục gốc:

```sh
shopify app config link              # lần đầu: liên kết với app dev của bạn
npm run dev                          # = shopify app dev
```

CLI sẽ hỏi chọn dev store, tự tạo tunnel (Cloudflare, URL đổi mỗi lần chạy), chạy Vite và Laravel.
Bấm `p` để mở app trong Admin, `g` để mở GraphiQL, `q` để thoát.

### Dùng tunnel cố định (tuỳ chọn)

Tunnel mặc định đủ cho việc dev app nhúng trong Admin. Muốn test luồng **`/login` → OAuth** từ bên ngoài Admin
thì cần URL cố định (Tailscale Funnel, ngrok static domain...) và URL đó phải có trong phiên bản app đã release:

```sh
# Funnel/ngrok của bạn phải trỏ vào cổng 8000 trên máy
TUNNEL_URL=https://<domain-cua-ban>:8000 npm run dev:tunnel
```

Trên Windows (PowerShell):

```powershell
$env:TUNNEL_URL="https://<domain-cua-ban>:8000"; npm run dev:tunnel
```

Tham số thêm được chuyển tiếp cho CLI, ví dụ `npm run dev:tunnel -- --config shopify.app.local.toml`.
Với Tailscale Funnel: `tailscale funnel --bg 8000` (mở cổng 443 công khai, chuyển vào `127.0.0.1:8000`).

`dev:tunnel` bật `--dns-result-order=ipv4first` để proxy của CLI nghe trên `127.0.0.1:8000`
(mặc định Node nghe trên `::1`, tunnel trỏ vào IPv4 sẽ báo 502).

Nên để domain cá nhân trong file `shopify.app.local.toml` (đã có trong `.gitignore`) thay vì sửa `shopify.app.toml`.

### Khi sửa code

| Sửa | Thấy thay đổi |
|---|---|
| `web/frontend/src/**` | Tự cập nhật (HMR), không cần reload |
| PHP (controller, route, service) | Reload trang hoặc gọi lại API |
| `.env`, `config/*.php` | Reload; nếu không ăn thì `php artisan config:clear` |
| `shopify.app*.toml` | CLI tự đẩy lại khi đang chạy `dev` |

### Queue

Webhook được nhận ở `POST /webhooks/{topic}`, controller chỉ ghi nhận rồi đẩy job vào queue
(`QUEUE_CONNECTION=database`, bảng `jobs`) và trả 200 ngay; job chạy trong worker.

`npm run dev` **tự chạy worker** (`web/worker/shopify.web.toml`, role `background` → `php artisan queue:listen`),
không cần mở thêm terminal. `queue:listen` nạp lại code cho mỗi job nên sửa job là có hiệu lực ngay.

Job webhook tự thử lại tối đa 5 lần (chờ 10s → 1 phút → 5 phút → 15 phút), xem `app/Jobs/Concerns/RetriesWebhookJob.php`.
Hết lượt vẫn lỗi thì job vào bảng `failed_jobs`:

```sh
cd web/backend
php artisan queue:failed          # xem job lỗi
php artisan queue:retry all       # chạy lại (hoặc queue:retry <id>)
```

> Nếu worker không chạy, Shopify vẫn nhận 200 nên **không gửi lại**: job nằm chờ trong bảng `jobs`
> cho tới khi có worker. Không mất, nhưng chưa được xử lý.

### Lệnh định kỳ (scheduler)

`npm run dev` cũng tự chạy scheduler (`web/scheduler/shopify.web.toml` → `php artisan schedule:work`).
Danh sách lệnh nằm trong `web/backend/routes/console.php`; xem bằng `php artisan schedule:list`:

| Lệnh | Khi nào | Để làm gì |
|---|---|---|
| `gdpr:purge-uninstalled --days=30` | 02:00 hằng ngày | Xoá dữ liệu shop đã gỡ app quá 30 ngày (dự phòng nếu webhook `shop/redact` không tới / lỗi) |
| `gdpr:check-overdue` | 08:00 hằng ngày | Cảnh báo (log ERROR/WARNING) yêu cầu GDPR chưa xong sắp/đã quá hạn 30 ngày |
| `queue:prune-failed --hours=720` | 00:00 hằng ngày | Không giữ job lỗi (và payload của nó) quá 30 ngày |

Chạy tay: `php artisan gdpr:purge-uninstalled --dry-run` (chỉ liệt kê), `php artisan gdpr:check-overdue`.

### Email (Mailpit)

App gửi email (vd file xuất dữ liệu khách cho yêu cầu GDPR `customers/data_request`). Khi dev, mọi email được
**Mailpit** bắt lại ở máy local — không gửi ra ngoài:

```sh
brew install mailpit
brew services start mailpit        # SMTP 127.0.0.1:1025, giao diện http://localhost:8025
```

`.env` (đã có sẵn trong `.env.example`): `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`.
Không muốn cài Mailpit thì đặt `MAIL_MAILER=log` (email ghi vào `storage/logs/laravel.log`).

> Đổi cấu hình mail trong `.env` thì phải **chạy lại `npm run dev`**: worker đã nạp biến môi trường lúc khởi động.

## Test

```sh
cd web/backend
php artisan test
```

Test dùng SQLite in-memory (cấu hình trong `phpunit.xml`), không đụng vào database dev.

## Các lệnh hay dùng

| Lệnh | Chạy ở | Tác dụng |
|---|---|---|
| `npm run dev` | gốc | Chạy app (Shopify CLI + Vite + Laravel) |
| `npm run dev:tunnel` | gốc | Như trên nhưng dùng tunnel cố định `$TUNNEL_URL` |
| `npm run build` | gốc | Build React vào `web/backend/public/spa` |
| `npm run info` | gốc | Xem app, store, các web đang được CLI nhận |
| `php artisan shop:sync [domain]` | `web/backend` | Đồng bộ lại hồ sơ shop từ Shopify |
| `php artisan test` | `web/backend` | Chạy test |

## Xác thực (cần biết trước khi viết API)

- Mọi route trong `routes/api.php` đều đi qua `NormalizeShopifyAuthErrors`, `InstallShopFromSessionToken` và `verify.shopify`:
  request phải có `Authorization: Bearer <session token>`. Ở frontend, luôn gọi API qua `api()` trong `src/lib/api.js`, hàm này tự gắn token.
- Lấy shop hiện tại bằng `$request->user()`. **Không** đọc tên shop từ query, header hay body: request có tên shop
  khác với token sẽ bị từ chối (401).
- Gọi Shopify Admin API bằng `$request->user()->api()->graph(...)`. Không cache hay serialize đối tượng client.
- Phiên bản API dùng chung: `2026-10` (config, `.env`, `shopify.app.toml`). Đổi thì đổi tất cả cùng lúc.

## Webhook & GDPR

Shopify gửi mọi webhook tới **một cổng**: `POST /webhooks/{topic}` (`routes/webhooks.php` →
`ShopifyWebhookController`). Cổng chỉ kiểm tra, ghi nhận rồi đẩy job vào queue và trả 200 ngay (Shopify chờ tối đa 5s):

| Kiểm tra | Sai thì |
|---|---|
| Chữ ký HMAC (`auth.webhook`) | 401 |
| Topic có trong `app/Webhooks/WebhookTopics.php` | 404 |
| Topic trên URL = header `X-Shopify-Topic`; có `X-Shopify-Webhook-Id`; body là JSON | 400 |
| Shop trong body (đã ký) = header `X-Shopify-Shop-Domain` | 200 nhưng **không xử lý** (payload mẫu / header bị đổi) |
| `X-Shopify-Webhook-Id` chưa từng nhận (`webhook_receipts`) | 200, không chạy lại job |

| Topic | Job | Việc |
|---|---|---|
| `app/uninstalled` | `AppUninstalledJob` | Xoá token, session, cache; đánh dấu `shop_profiles.uninstalled_at`; **giữ** dữ liệu. Bỏ qua nếu token vẫn dùng được (sự kiện cũ tới sau khi đã cài lại) |
| `app/scopes_update` | `AppScopesUpdateJob` | Hỏi lại Shopify quyền đang cấp → `shop_profiles.access_scopes`; làm mới cache shop; cảnh báo thiếu quyền |
| `shop/update` | `ShopUpdateJob` | Đồng bộ lại hồ sơ qua GraphQL; làm mới cache shop |
| `app_subscriptions/update` | `AppSubscriptionsUpdateJob` | Lưu trạng thái gói (`app_subscriptions`), bỏ sự kiện cũ theo `updated_at` |
| `customers/data_request` | `CustomersDataRequestJob` | Xuất JSON dữ liệu khách, email cho chủ shop (email liên hệ) |
| `customers/redact` | `CustomersRedactJob` | Xoá dữ liệu của khách đó trong shop đó |
| `shop/redact` | `ShopRedactJob` | Xoá **cứng** toàn bộ dữ liệu shop (không bao giờ xoá shop đang cài) |

Mỗi yêu cầu GDPR ghi một dòng `gdpr_requests` (hạn 30 ngày, trạng thái, số bản ghi đã xoá theo nguồn) làm bằng chứng.

**Thêm topic mới:** khai báo trong `shopify.app.toml` (uri `/webhooks/<topic>`) **và** thêm vào
`WebhookTopics::MAP` + viết job kế thừa `App\Jobs\Webhooks\WebhookJob`. Test `WebhookGatewayTest` bắt lỗi nếu hai nơi lệch nhau
hoặc job chưa tồn tại. Sau đó `npm run deploy`.

**Lưu dữ liệu mới (bảng mới):** test `GdprDataMapTest` sẽ đỏ cho tới khi khai báo bảng trong `config/gdpr.php`
(`tables`). Nếu bảng có dữ liệu cá nhân → viết một nguồn `App\Gdpr\CustomerDataSource` (xuất / xoá theo khách / xoá theo shop)
và đăng ký trong `sources`. Các job GDPR tự áp dụng cho nguồn mới.

**Thử webhook khi dev** (app đang chạy với tunnel):

```sh
shopify app webhook trigger --topic shop/update --api-version 2026-10 \
  --delivery-method http --address "$TUNNEL_URL/webhooks/shop/update"
```

Payload mẫu của CLI dùng shop giả (`shop.myshopify.com`, `{shop}.myshopify.com`) nên job sẽ *bỏ qua* — dùng để kiểm
tra đường đi và chữ ký. Muốn thấy xử lý thật: thao tác trên store dev (gỡ/cài lại app, đổi tên shop) rồi xem
`storage/logs/laravel.log` (`grep shopify.`).

## Production (tóm tắt)

```sh
npm run build                                  # React -> web/backend/public/spa
cd web/backend && composer install --no-dev && php artisan migrate --force
```

Laravel phục vụ luôn bản build React tại `/`, nên chỉ cần một server. Trỏ `application_url` cùng `redirect_urls`
trong file toml về domain thật, sau đó chạy `shopify app deploy`.

**Bắt buộc chạy queue worker** (webhook, GDPR đều xử lý trong worker). Dùng `queue:work` (nhanh hơn `listen`),
giữ sống bằng supervisor, ví dụ `/etc/supervisor/conf.d/app-worker.conf`:

```ini
[program:app-worker]
command=php /path/to/web/backend/artisan queue:work --sleep=3 --max-time=3600
autostart=true
autorestart=true
numprocs=1
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/path/to/web/backend/storage/logs/worker.log
```

- `queue:work` nạp code một lần → **sau mỗi lần deploy phải chạy `php artisan queue:restart`**, nếu không worker chạy code cũ.
- `stopwaitsecs` lớn hơn `$timeout` của job (60s) để job đang chạy được làm xong trước khi worker tắt.
- Theo dõi tồn đọng: `php artisan queue:monitor database:default --max=100` (cảnh báo khi hàng đợi > 100 job).

**Bắt buộc chạy scheduler** (lưới an toàn GDPR, canh hạn 30 ngày, dọn `failed_jobs`) — thêm cron mỗi phút:

```cron
* * * * * cd /path/to/web/backend && php artisan schedule:run >> /dev/null 2>&1
```

**Không đổi `APP_KEY`** khi đã chạy production: payload job webhook được mã hoá bằng khoá này
(`ShouldBeEncrypted`); đổi khoá thì các job đang chờ / job lỗi không giải mã được nữa.

**Email thật:** đổi `MAIL_MAILER` sang SMTP hoặc dịch vụ email giao dịch (Amazon SES, Postmark, Resend, Mailgun…)
và đặt `MAIL_FROM_ADDRESS` là địa chỉ thuộc domain của app (đã cấu hình SPF/DKIM), nếu không email dễ vào spam.
Gmail SMTP (app password) chỉ dùng để thử, không dùng cho production.
