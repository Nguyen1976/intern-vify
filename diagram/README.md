# Diagram

Sơ đồ của dự án, chia theo user story (US). Mỗi US có **1 sơ đồ kiến trúc tổng thể** (`00-architecture.html`)
và các **sequence nhỏ** cho từng luồng — đọc từ tổng quát xuống chi tiết.

## Xem online (GitHub Pages)

Thư mục này được tự đăng lên GitHub Pages mỗi khi `dev` thay đổi (workflow `.github/workflows/diagram-pages.yml`):

| | Link |
|---|---|
| Trang chủ | https://nguyen1976.github.io/intern-vify/ |
| US2 · Gói cước & hạn mức | https://nguyen1976.github.io/intern-vify/us2/ |
| US3 · Webhook vòng đời & GDPR | https://nguyen1976.github.io/intern-vify/us3/ |
| US5 · Lịch sử sửa đơn | https://nguyen1976.github.io/intern-vify/us5/ |

Link tới một diagram cụ thể: thêm tên file, vd `…/us5/02-order-edited.html`, hoặc nhảy tới phần trong trang gom:
`…/us5/#02-order-edited`. Diagram chỉ lên link sau khi PR chứa nó đã merge vào `dev`.

## Cấu trúc

**Bắt đầu từ `usN/index.html`**: trang gom toàn bộ diagram của US đó (mục lục bên trái, kiến trúc trước rồi tới
từng sequence). Các file `00–NN` là bản lẻ. Mỗi trang có phần "Đọc theo thứ tự", file code liên quan, thẻ
**FE làm / BE làm** và hợp đồng API (JSON mẫu) để chia subtask.

```
diagram/
├── index.html                        # trang chủ: danh sách các US
├── us2/                              # US2 — gói cước & hạn mức (Billing API, lệch đặc tả: xem docs/decisions/0001)
│   ├── index.html                    # ★ gom tất cả diagram US2
│   ├── 00-architecture.html          # tổng thể
│   ├── 01 … 04                       # gói của shop, trừ/hoàn lượt, tranh lượt cuối → 402, trần items
│   ├── 05-billing-endpoint.html      # GET /api/billing — trang gói cước đọc gì, hiện gì
│   ├── 06-upgrade.html               # nâng gói: charge → duyệt → webhook
│   ├── 07-plan-sync.html             # đồng bộ gói từ Shopify
│   ├── 08-billing-cycle.html         # đếm lượt theo chu kỳ thanh toán
│   ├── 09-return-after-approval.html # quay về sau khi duyệt: charge_id → làm mới → thử lại
│   ├── 10-downgrade-free.html        # hạ về Free
│   └── 11-fe-plan-limit.html         # FE xử lý lỗi 402
├── us3/                              # US3 — webhook vòng đời + GDPR
│   ├── index.html                    # ★ gom tất cả diagram US3
│   ├── 00-architecture.html          # gateway → queue → worker → DB / mail / Shopify
│   └── 01 … 08                       # gateway, retry, gỡ app, shop/update, subscriptions, 3 luồng GDPR
└── us5/                              # US5 — lịch sử sửa đơn (vẽ trước khi code)
    ├── index.html                    # ★ gom tất cả diagram US5
    ├── 00-architecture.html          # webhook → bộ ghi sự kiện → order_events; Dashboard; metafield
    ├── 01-order-updated.html         # thay đổi đơn → so snapshot → sự kiện
    ├── 02-order-edited.html          # sửa đơn → tổng tiền & chênh lệch
    ├── 03-cancel-refund-hold.html    # huỷ, hoàn tiền, giữ/nhả giao hàng
    ├── 04-dashboard-api.html         # API & bộ lọc cho Dashboard
    ├── 05-sync-to-shopify.html       # ghi tóm tắt lên đơn (metafield)
    └── 06-retention-gdpr.html        # dọn 90 ngày & GDPR
```

Mỗi US một thư mục `usN/`. Sơ đồ vẽ theo skill `diagram-design` (HTML + SVG tự chứa, chỉ tải font từ Google Fonts).
Repo public: không đưa tên store, hostname tunnel, email hay token vào diagram.
