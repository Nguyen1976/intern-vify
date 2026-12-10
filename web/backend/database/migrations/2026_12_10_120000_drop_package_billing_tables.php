<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US2 · BE-8 — bỏ hệ thống gói CŨ của package laravel-shopify:
 *   plans          bảng định nghĩa gói thứ hai (trùng / mâu thuẫn với config/plans.php)
 *   charges        lịch sử charge kiểu cũ (thay bằng app_subscriptions + shop_plans)
 *   users.plan_id  gói của shop kiểu cũ (thay bằng shop_plans)
 * Tiêu chí US2: "Loại bỏ hoàn toàn các bảng định nghĩa tên gói trùng lặp hoặc mâu thuẫn nhau trong hệ thống."
 *
 * Code package còn đụng tới plan_id đã được thay: App\Shopify\ShopCommand. Route billing của package đã tắt
 * (config/shopify-app.php → manual_routes).
 */
return new class extends Migration
{
    private const PACKAGE_MIGRATIONS = __DIR__.'/../../vendor/kyon147/laravel-shopify/src/resources/database/migrations/';

    public function up(): void
    {
        if (Schema::hasColumn('users', 'plan_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['plan_id']);   // users_plan_id_foreign → plans.id
                $table->dropColumn('plan_id');
            });
        }

        Schema::dropIfExists('charges');   // có khoá ngoại tới plans → xoá trước
        Schema::dropIfExists('plans');
    }

    /** Dựng lại đúng như migration gốc của package (để rollback được). */
    public function down(): void
    {
        foreach ([
            '2020_01_29_010501_create_plans_table.php' => 'CreatePlansTable',
            '2020_07_03_211854_add_interval_column_to_plans_table.php' => 'AddIntervalColumnToPlansTable',
            '2020_01_29_231006_create_charges_table.php' => 'CreateChargesTable',
            '2020_07_03_211514_add_interval_column_to_charges_table.php' => 'AddIntervalColumnToChargesTable',
        ] as $file => $class) {
            require_once self::PACKAGE_MIGRATIONS.$file;
            (new $class)->up();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->integer('plan_id')->unsigned()->nullable();
            $table->foreign('plan_id')->references('id')->on('plans');
        });
    }
};
