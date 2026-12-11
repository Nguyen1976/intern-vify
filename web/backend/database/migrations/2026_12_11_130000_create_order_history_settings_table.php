<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US5 · BE-8: cài đặt lịch sử đơn theo shop. Không chứa dữ liệu cá nhân; xoá theo shop (cascade).
 * Không có dòng = cài đặt mặc định (tắt ghi lên Shopify).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_history_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('sync_to_shopify')->default(false); // ghi tóm tắt vào metafield của đơn
            // Đã tạo metafield definition cho Order trên Shopify chưa (để chủ shop ghim / thấy trên trang đơn)
            $table->timestampTz('metafield_definition_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_history_settings');
    }
};
