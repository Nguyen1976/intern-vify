<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quyền (scopes) merchant ĐANG cấp cho app, vd ["read_orders","read_products",...].
 * Lấy từ Shopify (currentAppInstallation.accessScopes) mỗi lần đồng bộ hồ sơ:
 * khi cài app, khi webhook app/scopes_update, khi shop/update.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_profiles', function (Blueprint $table) {
            $table->json('access_scopes')->nullable()->after('plan_shopify_plus');
        });
    }

    public function down(): void
    {
        Schema::table('shop_profiles', function (Blueprint $table) {
            $table->dropColumn('access_scopes');
        });
    }
};
