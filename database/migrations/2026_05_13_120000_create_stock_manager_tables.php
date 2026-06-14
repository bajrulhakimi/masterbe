<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('sku', 80)->nullable();
            $table->string('harga', 80)->default('-');
            $table->unsignedInteger('penjualan')->default(0);
            $table->json('platform');
            $table->string('emoji', 40)->default('PROD');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('stok')->default(0);
            $table->unsignedInteger('min')->default(5);
            $table->string('sku', 80)->nullable();
            $table->longText('foto')->nullable();
            $table->timestamps();
        });

        Schema::create('store_apis', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('platform', 30);
            $table->string('name', 100);
            $table->string('detail', 120)->nullable();
            $table->boolean('connected')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_histories', function (Blueprint $table): void {
            $table->id();
            $table->string('dir', 10);
            $table->string('name', 80);
            $table->string('detail', 255);
            $table->string('time', 10);
            $table->string('date', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_histories');
        Schema::dropIfExists('store_apis');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
