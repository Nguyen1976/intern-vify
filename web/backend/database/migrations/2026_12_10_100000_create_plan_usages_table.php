<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bộ đếm lượt dùng của các hạn mức ĐẾM THEO KỲ (US2), vd số lượt chỉnh sửa đơn trong tháng.
 *
 * Mỗi (shop, hạn mức, kỳ) là MỘT dòng. Sang kỳ mới thì dòng mới bắt đầu từ 0 — không cần cron "reset"
 * cuối tháng, và dòng của các tháng cũ vẫn còn để tra cứu lịch sử dùng.
 *
 * Kỳ hiện tại = tháng dương lịch (UTC), khoá bằng ngày đầu kỳ `period_start`.
 * US2 có thể đổi sang chu kỳ thanh toán Shopify chỉ bằng cách đổi cách tính period_start (UsageMeter::period()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_usages', function (Blueprint $table) {
            $table->id();
            // Xoá shop (shop/redact → forceDelete users) thì bộ đếm bị xoá theo
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('metric', 50);            // App\Billing\PlanLimit->value, vd 'order_edits_per_month'
            $table->date('period_start');             // ngày đầu kỳ, vd 2026-12-01
            $table->unsignedInteger('used')->default(0);
            $table->timestamps();

            // Bảo đảm 1 dòng / (shop, hạn mức, kỳ) — điều kiện để cộng lượt an toàn khi nhiều request cùng lúc
            $table->unique(['user_id', 'metric', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_usages');
    }
};
