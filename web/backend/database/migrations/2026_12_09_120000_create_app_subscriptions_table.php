<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gói đăng ký (thu phí định kỳ) của app trên từng shop — cập nhật từ webhook app_subscriptions/update.
 * Một shop có thể có nhiều dòng theo thời gian (gói cũ CANCELLED, gói mới ACTIVE...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // gid://shopify/AppSubscription/123 — định danh do Shopify cấp, duy nhất
            $table->string('shopify_subscription_id')->unique();
            $table->string('name');
            // PENDING | ACCEPTED | ACTIVE | DECLINED | EXPIRED | FROZEN | CANCELLED
            $table->string('status', 20)->index();
            $table->string('currency', 10)->nullable();
            $table->decimal('capped_amount', 12, 2)->nullable();

            // Thời điểm phía Shopify — dùng để bỏ qua webhook tới trễ / sai thứ tự
            $table->timestamp('shopify_created_at')->nullable();
            $table->timestamp('shopify_updated_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_subscriptions');
    }
};
