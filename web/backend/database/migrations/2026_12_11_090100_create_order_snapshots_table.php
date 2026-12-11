<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US5 · BE-1: trạng thái GẦN NHẤT của mỗi đơn mà app đã thấy — mốc để so (BE-3 OrderDiff).
 *
 * Webhook không nói "cái gì đổi", nên mỗi lần có tín hiệu ta hỏi lại Shopify rồi so với snapshot này:
 * khác chỗ nào → sinh sự kiện; xong ghi đè snapshot bằng trạng thái mới.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id'); // id số của Order bên Shopify
            // Chỉ các TRƯỜNG ĐƯỢC THEO DÕI: dòng sản phẩm, địa chỉ giao hàng, email, ghi chú.
            // jsonb trên Postgres, text trên SQLite (test)
            $table->jsonb('state');
            // Tổng hiện tại (currentTotalPriceSet.shopMoney) — để tính delta lần sau (BE-4)
            $table->decimal('order_total', 15, 3)->nullable();
            $table->char('currency', 3)->nullable();
            // updated_at của đơn bên Shopify ở lần chụp này: webhook đến muộn có updated_at cũ hơn → bỏ qua
            $table->timestampTz('source_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'order_id']); // 1 snapshot / đơn
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_snapshots');
    }
};
