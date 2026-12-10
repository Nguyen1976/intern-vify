<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gói cước HIỆN TẠI của mỗi shop (US2) — đúng 1 dòng / shop.
 *
 * Chỉ lưu KHOÁ gói ('free', 'starter'...), không lưu hạn mức: hạn mức đọc từ config/plans.php
 * (nguồn sự thật duy nhất), đổi config là mọi shop cùng gói áp dụng ngay.
 *
 * `source` cho biết ai đặt gói này:
 *   default  — chưa ai đặt, shop đang ở gói mặc định (Free)
 *   manual   — đặt tay bằng `php artisan plan:set` (nguồn gói TẠM khi phát triển, US2 chưa xong)
 *   shopify  — đồng bộ từ Shopify App Pricing (US2 làm sau)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_plans', function (Blueprint $table) {
            $table->id();
            // Xoá shop (shop/redact → forceDelete users) thì dòng này tự bị xoá theo
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('plan', 20);
            $table->string('source', 20);

            // Chu kỳ thanh toán của gói trả phí — US2 điền từ Shopify. Nguồn tạm để null (tính theo tháng dương lịch).
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_plans');
    }
};
