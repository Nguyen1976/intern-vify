<?php

/*
| GDPR — danh sách MỌI nơi app lưu dữ liệu (xem App\Gdpr\CustomerDataSource).
|
| Bản đồ dữ liệu hiện tại (2026-12):
|   - Dữ liệu CHỦ SHOP: shop_profiles, app_subscriptions, users/charges, sessions, cache, webhook_receipts
|   - Dữ liệu KHÁCH HÀNG của shop: app CHƯA LƯU ở đâu (chỉ xuất hiện tạm trong payload hàng đợi của chính
|     các webhook GDPR). Thêm tính năng lưu dữ liệu khách → thêm nguồn vào đây.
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
        'charges' => 'shop_record',
        'shop_profiles' => 'shop_profiles',
        'app_subscriptions' => 'app_subscriptions',
        'webhook_receipts' => 'webhook_receipts',
        'sessions' => 'sessions',
        'cache' => 'cache',
        'gdpr_requests' => null,          // sổ theo dõi GDPR: chỉ id, cố ý giữ lại làm bằng chứng đã xử lý
        'jobs' => 'queue_payloads',       // payload webhook GDPR chứa email/SĐT khách — xử lý ở bước 11
        'failed_jobs' => 'queue_payloads',
        'job_batches' => null,            // chỉ đếm số job, không có payload
        'cache_locks' => null,            // khoá tạm, không có dữ liệu
        'plans' => null,                  // danh mục gói giá của app, không gắn shop
        'password_reset_tokens' => null,  // app không dùng đăng nhập mật khẩu (bảng luôn rỗng)
        'migrations' => null,
    ],
];
