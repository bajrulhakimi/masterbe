<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\StoreApi;
use Illuminate\Database\Seeder;

class StockManagerSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::query()->exists()) {
            return;
        }

        $products = [
            [
                'name' => 'PASHMINA INNER JERSEY NUTUP LEHER PREMIUM',
                'sku' => 'PSH Inner',
                'harga' => 'Rp34.999',
                'penjualan' => 2,
                'platform' => ['shopee', 'tiktok', 'lazada'],
                'emoji' => 'HIJAB',
                'variants' => [
                    ['name' => 'Dusty Pink', 'stok' => 0, 'min' => 5],
                    ['name' => 'Cream', 'stok' => 0, 'min' => 5],
                    ['name' => 'Soft Dusty', 'stok' => 0, 'min' => 5],
                    ['name' => 'Olive', 'stok' => 8, 'min' => 5],
                    ['name' => 'Maroon', 'stok' => 12, 'min' => 5],
                    ['name' => 'Navy', 'stok' => 4, 'min' => 5],
                    ['name' => 'Sand', 'stok' => 6, 'min' => 5],
                ],
            ],
            [
                'name' => 'HIJAB BERGO INSTAN INNER JERSEY 2IN1',
                'sku' => 'Huma',
                'harga' => 'Rp29.999',
                'penjualan' => 0,
                'platform' => ['shopee', 'tiktok'],
                'emoji' => 'BERGO',
                'variants' => [
                    ['name' => 'Lavender Muda', 'stok' => 0, 'min' => 5],
                    ['name' => 'Expresso', 'stok' => 999, 'min' => 10],
                    ['name' => 'Abu Muda', 'stok' => 999, 'min' => 10],
                    ['name' => 'Putih', 'stok' => 15, 'min' => 10],
                    ['name' => 'Hitam', 'stok' => 22, 'min' => 10],
                    ['name' => 'Sage', 'stok' => 7, 'min' => 10],
                ],
            ],
            [
                'name' => 'PASHMINA VISCOSE TENCEL Muslim Kerundung Hijab',
                'sku' => 'PSHMINA TENCEL',
                'harga' => 'Rp45.000',
                'penjualan' => 0,
                'platform' => ['shopee'],
                'emoji' => 'PASHMINA',
                'variants' => [
                    ['name' => 'Navy', 'stok' => 0, 'min' => 5],
                    ['name' => 'Sand', 'stok' => 0, 'min' => 5],
                    ['name' => 'Dark Choco', 'stok' => 0, 'min' => 5],
                    ['name' => 'Terracotta', 'stok' => 8, 'min' => 5],
                    ['name' => 'Grey', 'stok' => 11, 'min' => 5],
                    ['name' => 'Cream', 'stok' => 3, 'min' => 5],
                ],
            ],
        ];

        foreach ($products as $data) {
            $variants = $data['variants'];
            unset($data['variants']);

            $product = Product::query()->create($data);
            $product->variants()->createMany($variants);
        }

        StoreApi::query()->upsert([
            ['code' => 'sp1', 'platform' => 'shopee', 'name' => 'Shopee Toko 1', 'detail' => 'Fashion ID', 'connected' => true],
            ['code' => 'sp2', 'platform' => 'shopee', 'name' => 'Shopee Toko 2', 'detail' => 'Aksesoris', 'connected' => true],
            ['code' => 'sp3', 'platform' => 'shopee', 'name' => 'Shopee Toko 3', 'detail' => 'Rumah', 'connected' => false],
            ['code' => 'tt1', 'platform' => 'tiktok', 'name' => 'TikTok Shop 1', 'detail' => 'Fashion ID', 'connected' => true],
            ['code' => 'tt2', 'platform' => 'tiktok', 'name' => 'TikTok Shop 2', 'detail' => 'Aksesoris', 'connected' => false],
            ['code' => 'tt3', 'platform' => 'tiktok', 'name' => 'TikTok Shop 3', 'detail' => 'Rumah', 'connected' => false],
            ['code' => 'lz1', 'platform' => 'lazada', 'name' => 'Lazada Toko 1', 'detail' => 'Fashion ID', 'connected' => false],
            ['code' => 'tp1', 'platform' => 'tokopedia', 'name' => 'Tokopedia Toko 1', 'detail' => 'Fashion ID', 'connected' => false],
        ], ['code'], ['platform', 'name', 'detail', 'connected']);
    }
}
