<?php

use App\Http\Controllers\Webhooks\ShopifyWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Cổng webhook Shopify: POST /webhooks/{topic}, vd /webhooks/app/uninstalled, /webhooks/shop/redact
|
| File này được nạp riêng trong bootstrap/app.php, KHÔNG nằm trong nhóm `web` hay `api`:
|   - không session, không cookie, không CSRF  → Shopify gọi server-to-server, không có token CSRF;
|   - không dùng session-token JWT của /api    → webhook không đi qua App Bridge.
| Thay vào đó, xác thực bằng chữ ký HMAC (middleware `auth.webhook`, sai → 401).
|
| {topic} cho phép chứa đúng 1 dấu "/" để khớp nguyên văn header X-Shopify-Topic.
| Regex chỉ là bộ lọc hình dạng (sai dạng → 404 trước khi tốn công tính HMAC);
| còn topic có được phép hay không do WebhookTopics (allowlist) trong controller quyết định.
*/
Route::post('/webhooks/{topic}', ShopifyWebhookController::class)
    ->where('topic', '[a-z_]+/[a-z_]+')
    ->middleware('auth.webhook')
    ->name('webhooks');
