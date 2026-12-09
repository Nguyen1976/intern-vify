# Diagram

Sơ đồ của dự án, chia theo user story (US). Mỗi US có **1 sơ đồ kiến trúc tổng thể** (`00-architecture.html`)
và các **sequence nhỏ** cho từng luồng — đọc từ tổng quát xuống chi tiết.

**Bắt đầu từ `usN/index.html`**: trang gom toàn bộ diagram của US đó vào một chỗ (mục lục bên trái, kiến trúc
trước rồi tới từng sequence). Các file `00–NN` là bản lẻ của từng diagram. Mở bằng trình duyệt;
mỗi trang có thanh điều hướng sang các sơ đồ còn lại, phần "Đọc theo thứ tự" và danh sách file code liên quan.

```
diagram/
└── us3/                              # US3 — webhook vòng đời + GDPR (nhánh feature/webhooks-gdpr)
    ├── index.html                    # ★ gom tất cả diagram US3 vào một trang
    ├── 00-architecture.html          # tổng thể: gateway → queue → worker → DB / mail / Shopify
    ├── 01-webhook-gateway.html       # HMAC, kiểm topic/shop, receipt + job trong 1 transaction
    ├── 02-worker-retry.html          # retry, backoff, THROTTLED, failed_jobs
    ├── 03-app-uninstalled.html       # gỡ app (chặn sự kiện cũ) + cài lại
    ├── 04-shop-update-scopes.html    # shop/update & app/scopes_update
    ├── 05-app-subscriptions.html     # app_subscriptions/update (lock + updated_at)
    ├── 06-customers-data-request.html
    ├── 07-customers-redact.html
    └── 08-shop-redact.html           # shop/redact + purge 30 ngày + check-overdue
```

Mỗi US một thư mục `usN/`, đặt cùng nhánh / PR với code của US đó. Sơ đồ vẽ theo skill `diagram-design`
(HTML + SVG tự chứa, chỉ tải font từ Google Fonts).
