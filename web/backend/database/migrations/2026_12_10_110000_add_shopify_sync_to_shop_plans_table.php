<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US2 · BE-5 — đồng bộ gói từ Shopify (Billing API).
 *   shopify_subscription_id  gid của AppSubscription đang ACTIVE (null = Free / chưa có gói trả phí)
 *   synced_at                lần cuối hỏi Shopify — để biết lúc nào cần hỏi lại (plans.sync_max_age)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_plans', function (Blueprint $table) {
            $table->string('shopify_subscription_id')->nullable()->after('source');
            $table->timestamp('synced_at')->nullable()->after('period_end');
        });
    }

    public function down(): void
    {
        Schema::table('shop_plans', function (Blueprint $table) {
            $table->dropColumn(['shopify_subscription_id', 'synced_at']);
        });
    }
};
