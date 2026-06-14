<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_apis', function (Blueprint $table): void {
            $table->text('refresh_token')->nullable()->after('access_token');
            $table->string('shop_cipher')->nullable()->after('shop_id');
            $table->timestamp('token_expires_at')->nullable()->after('refresh_token');
        });

        Schema::create('marketplace_product_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_api_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('platform', 30);
            $table->string('marketplace_product_id', 120);
            $table->string('marketplace_sku_id', 120)->nullable();
            $table->string('marketplace_seller_sku', 160)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['store_api_id', 'marketplace_product_id'], 'mpm_store_product_idx');
            $table->index(['store_api_id', 'marketplace_sku_id'], 'mpm_store_sku_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_product_mappings');

        Schema::table('store_apis', function (Blueprint $table): void {
            $table->dropColumn(['refresh_token', 'shop_cipher', 'token_expires_at']);
        });
    }
};
