<?php

/*
| GDPR — danh sách MỌI nơi app lưu dữ liệu (xem App\Gdpr\CustomerDataSource).
|
| Bản đồ dữ liệu hiện tại (2026-12):
|   - Dữ liệu CHỦ SHOP: shop_profiles, app_subscriptions, users, sessions, cache, webhook_receipts
|   - Dữ liệu KHÁCH HÀNG của shop:
|       · lịch sử đơn (US5): customers, order_events (before/after), order_snapshots → nguồn order_history
|       · payload webhook (tạm trong `jobs`, có thể nằm lại trong `failed_jobs`) → nguồn queue_payloads
|     Thêm tính năng lưu dữ liệu khách → thêm nguồn vào đây.
|
| Thứ tự có ý nghĩa: shop_record (xoá bản ghi shop) phải ĐỨNG CUỐI.
*/

return [
    'sources' => [
        App\Gdpr\Sources\ShopProfileSource::class,
        App\Gdpr\Sources\AppSubscriptionSource::class,
        App\Gdpr\Sources\WebhookReceiptSource::class,
        App\Gdpr\Sources\SessionSource::class,
        App\Gdpr\Sources\ShopCacheSource::class,
        App\Gdpr\Sources\QueuePayloadSource::class,
        App\Gdpr\Sources\OrderHistorySource::class, // US5 lịch sử đơn
        App\Gdpr\Sources\ShopRecordSource::class,
    ],

    /*
    | Bản đồ dữ liệu: MỌI bảng trong DB phải có mặt ở đây (test GdprDataMapTest kiểm tra).
    | Tạo bảng mới mà quên khai báo → test đỏ → buộc phải trả lời "bảng này có dữ liệu cá nhân không,
    | nguồn nào xuất/xoá nó?".
    |   'tên bảng' => 'tên nguồn xử lý (name())'  hoặc  null = không chứa dữ liệu cá nhân (ghi lý do)
    */
    'tables' => [
        'users' => 'shop_record',
        'shop_plans' => 'shop_record',
        'plan_usages' => 'shop_record',   // bộ đếm lượt dùng theo tháng: xoá theo users (cascadeOnDelete)    // gói hiện tại của shop: xoá theo users (cascadeOnDelete)
        // US5 lịch sử đơn — CÓ dữ liệu khách (tên, email, địa chỉ trong before/after / state)
        'customers' => 'order_history',
        'order_events' => 'order_history',
        'order_snapshots' => 'order_history',
        'order_history_settings' => 'order_history', // cài đặt theo shop, không có dữ liệu cá nhân
        'shop_profiles' => 'shop_profiles',
        'app_subscriptions' => 'app_subscriptions',
        'webhook_receipts' => 'webhook_receipts',
        'sessions' => 'sessions',
        'cache' => 'cache',
        'gdpr_requests' => null,          // sổ theo dõi GDPR: chỉ id, cố ý giữ lại làm bằng chứng đã xử lý
        'jobs' => null,                   // job đang chờ/chạy: tự bị xoá khi chạy xong (payload chỉ tồn tại tạm thời)
        'failed_jobs' => 'queue_payloads', // job lỗi nằm lại vĩnh viễn cùng payload (có email/SĐT khách) → phải xoá
        'job_batches' => null,            // chỉ đếm số job, không có payload
        'cache_locks' => null,            // khoá tạm, không có dữ liệu
        'plans' => null,                  // danh mục gói giá của app, không gắn shop
        'password_reset_tokens' => null,  // app không dùng đăng nhập mật khẩu (bảng luôn rỗng)
        'migrations' => null,
    ],
];
