<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US5 · BE-7: Postgres KHÔNG tự tạo index cho khoá ngoại. API Dashboard lấy children của mỗi trang
 * bằng `WHERE parent_id IN (…)`, và xoá sự kiện tổng (cascade) cũng tìm con theo parent_id → cần index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->index('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
        });
    }
};
