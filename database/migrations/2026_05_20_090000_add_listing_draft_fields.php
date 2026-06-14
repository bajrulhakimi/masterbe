<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_product_mappings', function (Blueprint $table): void {
            $table->string('listing_status', 30)->default('draft')->after('platform');
            $table->string('listing_title', 180)->nullable()->after('listing_status');
            $table->string('listing_price', 80)->nullable()->after('listing_title');
            $table->string('failed_reason', 255)->nullable()->after('listing_price');
            $table->timestamp('last_pushed_at')->nullable()->after('failed_reason');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_product_mappings', function (Blueprint $table): void {
            $table->dropColumn([
                'listing_status',
                'listing_title',
                'listing_price',
                'failed_reason',
                'last_pushed_at',
            ]);
        });
    }
};
