<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sổ ghi nhận webhook đã nhận, dùng để chống xử lý trùng (idempotency).
 *
 * Vì sao cần: Shopify có thể gửi lại CÙNG một webhook nhiều lần
 * (retry tối đa 8 lần trong 4 giờ nếu mình trả lỗi/chậm quá 5s, hoặc gửi trùng
 * do mạng). Mỗi lần gửi đều mang cùng header X-Shopify-Webhook-Id.
 *
 * Cách dùng ở controller: insertOrIgnore một dòng với webhook_id.
 *   - Chèn được (1 dòng)  → lần đầu thấy → dispatch job.
 *   - Bị bỏ qua (0 dòng)  → đã xử lý rồi → trả 200 luôn, không dispatch lại.
 * Ràng buộc UNIQUE do DB đảm bảo, nên 2 request trùng tới cùng lúc
 * cũng chỉ có 1 cái chèn được (không bị race condition như kiểu "SELECT rồi INSERT").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_receipts', function (Blueprint $table) {
            $table->id();

            // Giá trị header X-Shopify-Webhook-Id — khóa chống trùng.
            $table->string('webhook_id')->unique();

            // Header X-Shopify-Topic, vd "app/uninstalled" — để tra cứu/debug.
            $table->string('topic', 100);

            // Header X-Shopify-Shop-Domain, vd "abc.myshopify.com".
            // Có index vì shop/redact sẽ cần xoá mọi dòng của 1 shop.
            $table->string('shop_domain')->index();

            // Thời điểm server mình nhận được webhook.
            $table->timestamp('received_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_receipts');
    }
};
