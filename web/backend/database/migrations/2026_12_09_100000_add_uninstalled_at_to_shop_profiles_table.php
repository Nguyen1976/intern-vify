<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đánh dấu hồ sơ shop đã gỡ app.
 *
 *   null      → đang cài app
 *   có giá trị → đã gỡ lúc đó; hồ sơ VẪN GIỮ (để nếu cài lại trong 48h thì dùng tiếp),
 *                tới khi webhook shop/redact (48h sau) yêu cầu xoá hẳn — bước 12.
 * Cài lại app → SyncShopProfileJob đặt lại về null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_profiles', function (Blueprint $table) {
            $table->timestamp('uninstalled_at')->nullable()->after('synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('shop_profiles', function (Blueprint $table) {
            $table->dropColumn('uninstalled_at');
        });
    }
};
