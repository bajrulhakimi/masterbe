<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_apis', function (Blueprint $table): void {
            $table->string('shop_id')->nullable()->after('detail');
            $table->string('app_key')->nullable()->after('shop_id');
            $table->string('app_secret')->nullable()->after('app_key');
            $table->text('access_token')->nullable()->after('app_secret');
            $table->timestamp('last_sync_at')->nullable()->after('connected');
            $table->string('sync_status', 30)->default('idle')->after('last_sync_at');
        });

        Schema::create('sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_api_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 30);
            $table->string('store_name', 100);
            $table->string('action', 40);
            $table->string('status', 30);
            $table->string('message', 255);
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_logs');

        Schema::table('store_apis', function (Blueprint $table): void {
            $table->dropColumn([
                'shop_id',
                'app_key',
                'app_secret',
                'access_token',
                'last_sync_at',
                'sync_status',
            ]);
        });
    }
};
