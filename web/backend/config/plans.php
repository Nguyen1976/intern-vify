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
| shopify_plan_names: tên gói đặt trên Partner Dashboard (Managed Pricing). Khi US2 nối với Shopify,
| tên gói Shopify báo về được ánh xạ sang gói ở đây. Hiện chưa dùng (đang dùng nguồn gói tạm).
*/

return [

    // Shop mới cài, hoặc không xác định được gói → gói này (US2: "mặc định ở gói Free")
    'default' => 'free',

    // Cảnh báo "sắp chạm ngưỡng" khi đã dùng từ chừng này % hạn mức
    'warn_at_percent' => 80,

    // Cho phép đặt gói bằng tay (`php artisan plan:set`) — nguồn gói TẠM khi US2 chưa nối Shopify.
    // Mặc định chỉ bật ở local. Production phải để false: gói chỉ đổi qua Shopify App Pricing.
    // Link "Nâng cấp gói" trả kèm lỗi plan_limit_exceeded. Tạm null: trang chọn gói Shopify
    // (admin.shopify.com/store/{store}/charges/{app}/pricing_plans) chỉ có khi US2 bật Managed Pricing.
    'upgrade_url' => null,

    // Có tính charge thử (`test: true`) là gói thật không. Dev store chỉ tạo được charge thử → bật ở dev.
    // Production phải false: một charge thử (do bug/nhầm cấu hình) không được mở khoá gói trả phí.
    'accept_test_charges' => (bool) env('PLANS_ACCEPT_TEST_CHARGES', env('APP_ENV') !== 'production'),

    // Bao lâu thì đồng bộ lại gói từ Shopify khi chủ shop mở trang billing (giây). Webhook vẫn sync ngay.
    'sync_max_age' => 600,

    'allow_manual_override' => (bool) env('PLANS_ALLOW_MANUAL_OVERRIDE', env('APP_ENV') === 'local'),

    'plans' => [

        'free' => [
            'name' => 'Free',
            'shopify_plan_names' => ['Free'],
            'limits' => [
                'order_edits_per_month' => 50,
                'max_items_per_action' => 10,
                'max_visible_orders' => 50,
            ],
        ],

        'starter' => [
            'name' => 'Starter',
            'shopify_plan_names' => ['Starter'],
            'limits' => [
                'order_edits_per_month' => 250,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

        'pro' => [
            'name' => 'Pro',
            'shopify_plan_names' => ['Pro'],
            'limits' => [
                'order_edits_per_month' => 1000,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

        'enterprise' => [
            'name' => 'Enterprise',
            'shopify_plan_names' => ['Enterprise'],
            'limits' => [
                'order_edits_per_month' => null,
                'max_items_per_action' => null,
                'max_visible_orders' => null,
            ],
        ],

    ],

];
