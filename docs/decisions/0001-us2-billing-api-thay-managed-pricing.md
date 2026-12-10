# 0001 · US2 tạm dùng Billing API thay Managed Pricing

| | |
|---|---|
| **Trạng thái** | Đang áp dụng (tạm thời) — chờ mentor/tổ chức quyết việc đăng ký App Store |
| **Ngày** | 2026-12-10 |
| **Phạm vi** | US2 · gói cước & hạn mức — subtask **BE-5**, **BE-6** (và FE-4, FE-5 phía giao diện) |
| **PR** | #9 (BE-5 → BE-8), #10 (diagram), BE-9 |

## 1. Vấn đề

Đặc tả US2 yêu cầu thu tiền bằng **Shopify Managed Pricing**: các gói được khai báo trên Partner Dashboard, chủ shop chọn gói ở trang chọn gói do **Shopify** dựng sẵn.

Muốn cấu hình Managed Pricing, app phải có listing trên Shopify App Store. Muốn tạo listing, tài khoản Partner phải **đăng ký App Store, phí $19 một lần**. Tài khoản Partner là của tổ chức, nên khoản phí này do mentor/công ty quyết định; lúc làm US2 chưa có quyết định đó.

## 2. Quyết định

Tạm dùng **Shopify Billing API** (GraphQL `appSubscriptionCreate` / `appSubscriptionCancel`). API này không cần đăng ký App Store. Trên dev store, charge thử (`test: true`) miễn phí.

Mọi thứ khác của US2 vẫn làm **đúng đặc tả**. Shopify vẫn thu tiền và quản lý subscription; app không giữ thông tin thanh toán.

## 3. Khác nhau giữa hai cách

| | Managed Pricing (đặc tả) | Billing API (đang dùng) |
|---|---|---|
| Khai báo gói | Trên Partner Dashboard | Trong `config/plans.php` (`price`, `shopify_plan_names`) |
| Trang chọn gói | Shopify dựng sẵn: `admin.shopify.com/store/{store}/charges/{app_handle}/pricing_plans` | App tự dựng (trang `/billing`, FE-3) |
| Nâng/hạ gói | Chuyển chủ shop tới trang của Shopify | `POST /api/billing/subscribe` → `confirmation_url` → chủ shop duyệt |
| Biết shop đang ở gói nào | Webhook `app_subscriptions/update` + truy vấn subscription, gói nhận diện bằng **handle** | Webhook `app_subscriptions/update` + `currentAppInstallation.activeSubscriptions`, gói nhận diện bằng **name** |
| Dùng thử miễn phí | Có, cần đăng ký $19 | Có, không cần đăng ký |

## 4. Phần nào bị ảnh hưởng

**Phải viết lại nếu chuyển sang Managed Pricing:**

| Subtask | File | Đổi thành |
|---|---|---|
| BE-5 · đồng bộ gói | `app/Billing/ShopifyPlanSync.php` | Nhận diện gói theo handle (thêm `shopify_plan_handles` vào `config/plans.php`) thay cho theo tên. Luồng webhook → hỏi lại → `ShopPlans::set(…, PlanSource::Shopify)` giữ nguyên. |
| BE-6 · đổi gói | `app/Billing/ShopifyBilling.php`, `BillingController::subscribe` | Bỏ phần tạo/huỷ charge. `subscribe` chỉ trả URL trang chọn gói của Shopify. |
| BE-9 · trang quay về | `config/plans.php` (`billing.return_path`) | Cấu hình URL quay về trong Partner Dashboard thay cho trong code. |
| FE-4, FE-5 | trang `/billing` | Nút "Đổi gói" mở trang chọn gói của Shopify. Không cần xử lý `charge_id`. |

**Không đổi:** bảng gói (BE-1), `shop_plans` (BE-2), Entitlements + middleware `plan.quota` / `plan.items` + lỗi 402 (BE-3), `GET /api/billing` (BE-4), đếm lượt theo chu kỳ (BE-7, vẫn dùng `currentPeriodEnd`), bỏ bảng của package (BE-8), FE-1, FE-2, FE-3 (chỉ đổi nút bấm), FE-6.

Lý do phạm vi nhỏ: mọi code khác chỉ hỏi `Entitlements` / `ShopPlans`, không biết gói đến từ đâu. Billing API chỉ nằm trong hai lớp `ShopifyBilling` và `ShopifyPlanSync`.

## 5. Các bước khi chuyển

1. Mentor/tổ chức đăng ký App Store ($19) và tạo listing.
2. Partner Dashboard → app → **Distribution / Pricing** → bật Managed Pricing, khai báo 4 gói có **giá thật**, đặt handle cho từng gói.
3. Thêm handle vào `config/plans.php`, sửa `ShopifyPlanSync` (BE-5) và `ShopifyBilling` / `subscribe` (BE-6).
4. **Sau khi bật Managed Pricing, Billing API không tạo charge được nữa**, nên phải deploy code mới cùng lúc bật.
5. Shop đang có subscription tạo bằng Billing API: chạy `php artisan plan:sync {shop}` để kiểm tra gói sau khi chuyển. Subscription cũ vẫn tồn tại cho tới khi chủ shop đổi gói.
6. Đổi trạng thái tài liệu này thành "Đã thay thế".

## 6. Tìm nhanh trong code

Các chỗ liên quan đều có ghi chú `Lệch đặc tả US2`:

```sh
grep -rn "Lệch đặc tả US2" web/backend
```
