<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sổ theo dõi yêu cầu GDPR (customers/data_request, customers/redact, shop/redact).
 *
 * Vì sao cần: luật yêu cầu xử lý trong 30 ngày và CHỨNG MINH được đã xử lý.
 * Mỗi webhook GDPR tạo 1 dòng: nhận lúc nào, hạn chót, trạng thái, kết quả.
 *
 * KHÔNG lưu email/số điện thoại của khách ở đây: sổ theo dõi việc xoá dữ liệu
 * mà lại giữ dữ liệu cá nhân thì tự mâu thuẫn. Chỉ lưu id Shopify của khách (đủ để đối chiếu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gdpr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('webhook_id')->unique(); // 1 webhook = 1 yêu cầu (gửi lại không tạo dòng mới)
            $table->string('topic', 50);             // customers/data_request | customers/redact | shop/redact
            $table->string('shop_domain')->index();
            $table->string('shopify_shop_id')->nullable();
            $table->string('shopify_customer_id')->nullable(); // null với shop/redact
            $table->string('data_request_id')->nullable();     // chỉ customers/data_request

            // received → processing → completed | failed
            $table->string('status', 20)->default('received')->index();
            $table->timestamp('received_at');
            $table->timestamp('due_at');            // received_at + 30 ngày
            $table->timestamp('completed_at')->nullable();

            // Tóm tắt kết quả theo từng nguồn dữ liệu, vd {"shop_profiles": 1, "cache": 1}
            $table->json('result')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gdpr_requests');
    }
};
