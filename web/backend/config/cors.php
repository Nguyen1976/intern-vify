<?php

/*
| CORS — ai được gọi API từ trình duyệt ở domain KHÁC.
|
| - API Admin (/api/*): React chạy cùng domain với backend → không cần CORS, nên KHÔNG mở.
| - API Storefront (/api/storefront/*): gọi từ UI extension của Shopify (customer account / checkout),
|   chạy trong sandbox của Shopify ở origin khác → phải cho phép. Mở '*' là an toàn vì:
|     • xác thực bằng header Authorization (session token JWT), KHÔNG dùng cookie
|       → supports_credentials = false, trình duyệt không tự gửi kèm phiên đăng nhập nào;
|     • mọi request vẫn phải qua middleware verify.storefront.
*/
return [

    'paths' => ['api/storefront/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept'],

    'exposed_headers' => [],

    // Cho trình duyệt nhớ kết quả preflight 10 phút, đỡ một request OPTIONS mỗi lần gọi
    'max_age' => 600,

    'supports_credentials' => false,

];
