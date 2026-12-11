<?php

use App\OrderHistory\ActorType;
use App\OrderHistory\OrderEventType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US5 · BE-1: lịch sử thay đổi đơn hàng.
 *
 * Một lần thay đổi = một ĐỢT (cùng batch_id):
 *   - 1 sự kiện TỔNG (parent_id = null): loại order_edited/order_updated/order_cancelled…,
 *     mang order_total + delta (chênh lệch so với trước).
 *   - n sự kiện CHI TIẾT (parent_id = id sự kiện tổng): before/after của từng trường, delta = null.
 *
 * Tiền (TC2): order_total/delta theo tiền tệ CỦA SHOP (shopMoney) + `currency`;
 * presentment_* là số khách thấy lúc thanh toán, chỉ để tham khảo.
 * decimal(15,3): đủ cho tiền tệ 3 chữ số lẻ (BHD, KWD…); không dùng float để khỏi sai số.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('batch_id');
            // Xoá sự kiện tổng (vd dọn 90 ngày) thì con đi theo
            $table->foreignId('parent_id')->nullable()->constrained('order_events')->cascadeOnDelete();

            $table->unsignedBigInteger('order_id');
            $table->string('order_name', 50)->nullable(); // vd "#1001" — để hiển thị, khỏi hỏi lại Shopify

            // enum() tạo cột chuỗi + CHECK (type IN (...)) trên cả Postgres lẫn SQLite
            // → ghi một loại ngoài danh sách là DB từ chối, không chỉ code (TC3)
            $table->enum('type', OrderEventType::values());
            $table->string('summary')->nullable(); // câu tóm tắt dễ đọc, vd "Số lượng Áo thun: 1 → 3"

            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();

            $table->decimal('order_total', 15, 3)->nullable();
            $table->decimal('delta', 15, 3)->nullable(); // chỉ sự kiện tổng có; chi tiết = null
            $table->char('currency', 3)->nullable();
            $table->decimal('presentment_total', 15, 3)->nullable();
            $table->char('presentment_currency', 3)->nullable();

            $table->enum('actor_type', ActorType::values())->default(ActorType::Unknown->value);
            $table->string('actor_id')->nullable(); // GID của StaffMember / App, không lưu tên

            // Xoá hồ sơ khách (customers/redact) thì giữ sự kiện nhưng bỏ liên kết
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();

            $table->timestampTz('occurred_at'); // lúc thay đổi xảy ra bên Shopify (không phải lúc app nhận)
            $table->timestamps();

            // Dashboard lọc theo khoảng thời gian / loại, và xem theo đơn (BE-7)
            $table->index(['user_id', 'occurred_at']);
            $table->index(['user_id', 'type']);
            $table->index(['user_id', 'order_id']);
            $table->index('batch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }
};
