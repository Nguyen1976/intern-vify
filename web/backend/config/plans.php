<?php

/*
|--------------------------------------------------------------------------
| Bảng gói cước — NGUỒN SỰ THẬT DUY NHẤT (US2)
|--------------------------------------------------------------------------
|
| Mọi nơi cần biết "gói X được làm gì" (API Admin, API Storefront, cài đặt, FE qua /api/billing)
| đều đọc từ đây thông qua enum App\Billing\Plan — KHÔNG khai báo tên gói / hạn mức ở chỗ nào khác.
|
| Hạn mức: số nguyên = tối đa; null = không giới hạn.
|   order_edits_per_month  số lượt chỉnh sửa đơn hàng mỗi kỳ (tháng)
|   max_items_per_action   số items tối đa chọn/xử lý trong MỘT lần thao tác
|   max_visible_orders     số đơn hàng gần nhất (đồng bộ từ Shopify) được nhìn thấy
|
| price: giá USD mỗi kỳ khi tạo charge (Billing API); null = gói miễn phí, không tạo charge.
| shopify_plan_names: tên subscription trên Shopify ứng với gói này. Phần tử ĐẦU là tên dùng khi tạo charge;
| khi đồng bộ, tên Shopify báo về được ánh xạ ngược sang gói ở đây (không phân biệt hoa thường).
*/

return [

    // Shop mới cài, hoặc không xác định được gói → gói này (US2: "mặc định ở gói Free")
    'default' => 'free',

    // Cảnh báo "sắp chạm ngưỡng" khi đã dùng từ chừng này % hạn mức
    'warn_at_percent' => 80,

    // Link "Nâng cấp gói" trả kèm lỗi plan_limit_exceeded và trong GET /api/billing: trang chọn gói
    // TRONG app (FE). Billing API không có trang chọn gói của Shopify như Managed Pricing.
    'upgrade_url' => '/billing',

    // Thanh toán qua Billing API (US2 · BE-6). ⚠ Lệch đặc tả US2: đặc tả ghi Managed Pricing, tạm dùng Billing API
    // vì Managed Pricing cần phí đăng ký App Store $19. Chi tiết: docs/decisions/0001-us2-billing-api-thay-managed-pricing.md
    'billing' => [
        'currency' => 'USD',
        'interval' => 'EVERY_30_DAYS',   // AppPricingInterval: EVERY_30_DAYS | ANNUAL
        // Kỳ ĐẾM LƯỢT của gói trả phí: cửa sổ chừng này ngày, neo theo ngày gia hạn (currentPeriodEnd) của
        // subscription. Gói tính tiền theo năm vẫn đếm lượt theo cửa sổ 30 ngày (hạn mức là "mỗi tháng").
        'usage_cycle_days' => 30,
        // Sau khi chủ shop duyệt (hoặc từ chối) charge, Shopify đưa về:
        //   admin.shopify.com/store/{store}/apps/{app_handle}{return_path}?charge_id=...
        // → Admin mở app trong iframe đúng trang /billing; FE thấy charge_id thì gọi GET /api/billing?refresh=1.
        'app_handle' => env('SHOPIFY_APP_HANDLE'),   // để trống → hỏi GraphQL một lần rồi cache
        'return_path' => '/billing',
    ],

    // Charge THỬ (`test: true`): tạo charge thử khi nâng gói VÀ coi charge thử là gói thật khi đồng bộ.
    // Dev store chỉ duyệt được charge thử → bật ở dev. Production phải false: không thu tiền thật,
    // và một charge thử (do bug/nhầm cấu hình) không được mở khoá gói trả phí.
    'test_charges' => (bool) env('PLANS_TEST_CHARGES', env('APP_ENV') !== 'production'),

    // Bao lâu thì đồng bộ lại gói từ Shopify khi chủ shop mở trang billing (giây). Webhook vẫn sync ngay.
    'sync_max_age' => 600,

    // Cho phép đặt gói bằng tay (`php artisan plan:set`) để dev thử hạn mức.
    // Mặc định chỉ bật ở local. Production phải để false: gói chỉ đổi khi chủ shop duyệt charge trên Shopify.
    'allow_manual_override' => (bool) env('PLANS_ALLOW_MANUAL_OVERRIDE', env('APP_ENV') === 'local'),

    'plans' => [

        'free' => [
            'name' => 'Free',
            'price' => null,   // không tạo charge
            'shopify_plan_names' => ['Free'],
            'limits' => [
                'order_edits_per_month' => 50,
                'max_items_per_action' => 10,
                'max_visible_orders' => 50,
            ],
        ],

        'starter' => [
            'name' => 'Starter',
            'price' => 9.99,   // USD / 30 ngày — giá TẠM, chờ chốt giá thật
            'shopify_plan_names' => ['Starter'],
            'limits' => [
                'order_edits_per_month' => 250,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

        'pro' => [
            'name' => 'Pro',
            'price' => 29.99,   // USD / 30 ngày — giá TẠM, chờ chốt giá thật
            'shopify_plan_names' => ['Pro'],
            'limits' => [
                'order_edits_per_month' => 1000,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

        'enterprise' => [
            'name' => 'Enterprise',
            'price' => 99.99,   // USD / 30 ngày — giá TẠM, chờ chốt giá thật
            'shopify_plan_names' => ['Enterprise'],
            'limits' => [
                'order_edits_per_month' => null,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

    ],

];
