<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('shopify_shop_id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('myshopify_domain');
            $table->string('primary_domain')->nullable();
            $table->string('currency_code', 10);
            $table->string('money_format')->nullable();
            $table->string('money_with_currency_format')->nullable();
            $table->string('iana_timezone');
            $table->string('url')->nullable();
            $table->json('billing_address')->nullable();
            $table->string('plan_name')->nullable();
            $table->boolean('plan_partner_development')->default(false);
            $table->boolean('plan_shopify_plus')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_profiles');
    }
};
