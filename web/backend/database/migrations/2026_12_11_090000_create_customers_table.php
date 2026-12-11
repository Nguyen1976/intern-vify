<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US5 · BE-1: hồ sơ khách hàng THEO SHOP (BE-5 ghi vào).
 *
 * Cùng một người mua ở 2 shop là 2 dòng — dữ liệu của shop nào thuộc shop đó (GDPR redact theo shop).
 * Chỉ lưu tên + email (đúng phạm vi Protected customer data đã khai báo), không lưu số điện thoại.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            // Shop = bảng users. shop/redact xoá shop → hồ sơ khách bị xoá theo
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('shopify_customer_id'); // id số của Customer bên Shopify
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();

            // 1 hồ sơ / (shop, khách) — BE-5 dùng updateOrCreate trên cặp này, không sinh hồ sơ trùng
            $table->unique(['user_id', 'shopify_customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
