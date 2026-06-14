<?php

namespace App\Services;

use App\Models\MarketplaceProductMapping;
use App\Models\Product;
use App\Models\StoreApi;
use EcomPHP\TiktokShop\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TikTokShopService
{
    public function authUrl(StoreApi $store): string
    {
        $client = $this->client($store);

        return $client->auth()->createAuthRequest($store->code, true);
    }

    public function exchangeCode(StoreApi $store, string $code): array
    {
        $client = $this->client($store);
        $token = $client->auth()->getToken($code);

        $client->setAccessToken($token['access_token']);
        $shops = $client->Authorization->getAuthorizedShop();
        $shop = Arr::first($shops['data']['shops'] ?? $shops['data']['authorized_shops'] ?? $shops['data'] ?? []);

        $store->update([
            'access_token' => $token['access_token'] ?? null,
            'refresh_token' => $token['refresh_token'] ?? null,
            'token_expires_at' => isset($token['access_token_expire_in'])
                ? now()->addSeconds((int) $token['access_token_expire_in'])
                : null,
            'shop_id' => $shop['id'] ?? $shop['shop_id'] ?? $store->shop_id,
            'shop_cipher' => $shop['cipher'] ?? $shop['shop_cipher'] ?? $store->shop_cipher,
            'connected' => true,
            'sync_status' => 'authorized',
        ]);

        return $token;
    }

    public function importProducts(StoreApi $store): array
    {
        $this->assertReady($store);

        $client = $this->client($store);
        $client->setAccessToken($store->access_token);
        $client->setShopCipher($store->shop_cipher);

        $response = $client->Product->searchProducts(['page_size' => 50], []);
        $items = $response['data']['products']
            ?? $response['data']['list']
            ?? $response['data']['items']
            ?? [];

        $imported = 0;

        DB::transaction(function () use ($items, $store, &$imported): void {
            foreach ($items as $item) {
                $marketplaceProductId = (string) ($item['id'] ?? $item['product_id'] ?? '');

                if ($marketplaceProductId === '') {
                    continue;
                }

                $title = $item['title'] ?? $item['name'] ?? 'Produk TikTok '.$marketplaceProductId;
                $skus = $item['skus'] ?? $item['sku_list'] ?? [];
                $firstSku = $skus[0] ?? [];
                $price = $this->extractPrice($firstSku);

                $mapping = MarketplaceProductMapping::query()
                    ->where('store_api_id', $store->id)
                    ->where('marketplace_product_id', $marketplaceProductId)
                    ->whereNull('product_variant_id')
                    ->first();

                $product = $mapping?->product_id ? Product::query()->find($mapping->product_id) : null;

                if (! $product) {
                    $product = Product::query()->create([
                        'name' => $title,
                        'sku' => $firstSku['seller_sku'] ?? $marketplaceProductId,
                        'harga' => $price,
                        'penjualan' => 0,
                        'platform' => ['tiktok'],
                        'emoji' => 'TIKTOK',
                        'description' => $item['description'] ?? null,
                    ]);
                } else {
                    $product->update([
                        'name' => $title,
                        'harga' => $price,
                    ]);
                }

                MarketplaceProductMapping::query()->updateOrCreate([
                    'store_api_id' => $store->id,
                    'platform' => 'tiktok',
                    'marketplace_product_id' => $marketplaceProductId,
                    'product_variant_id' => null,
                ], [
                    'product_id' => $product->id,
                    'marketplace_sku_id' => null,
                    'marketplace_seller_sku' => $product->sku,
                    'raw_payload' => $item,
                ]);

                if ($skus === []) {
                    $skus = [[
                        'id' => $marketplaceProductId.'-default',
                        'seller_sku' => $product->sku,
                        'inventory' => [['quantity' => 0]],
                        'sales_attributes' => [['value_name' => 'Default']],
                    ]];
                }

                $product->variants()->delete();

                foreach ($skus as $sku) {
                    $variant = $product->variants()->create([
                        'name' => $this->variantName($sku),
                        'stok' => $this->extractStock($sku),
                        'min' => 5,
                        'sku' => $sku['seller_sku'] ?? $sku['seller_sku_id'] ?? null,
                    ]);

                    MarketplaceProductMapping::query()->updateOrCreate([
                        'store_api_id' => $store->id,
                        'platform' => 'tiktok',
                        'marketplace_product_id' => $marketplaceProductId,
                        'marketplace_sku_id' => (string) ($sku['id'] ?? $sku['sku_id'] ?? $variant->id),
                    ], [
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'marketplace_seller_sku' => $variant->sku,
                        'raw_payload' => $sku,
                    ]);
                }

                $imported++;
            }

            $store->update([
                'last_sync_at' => now(),
                'sync_status' => 'imported',
            ]);
        });

        return [
            'imported' => $imported,
            'response' => $response,
        ];
    }

    private function client(StoreApi $store): Client
    {
        if (! $store->app_key || ! $store->app_secret) {
            throw new RuntimeException('App Key dan App Secret TikTok wajib diisi.');
        }

        return new Client($store->app_key, $store->app_secret);
    }

    private function assertReady(StoreApi $store): void
    {
        if ($store->platform !== 'tiktok') {
            throw new RuntimeException('Import ini hanya untuk toko TikTok.');
        }

        if (! $store->access_token || ! $store->shop_cipher) {
            throw new RuntimeException('Toko TikTok belum di-authorize. Klik Hubungkan TikTok dulu.');
        }
    }

    private function variantName(array $sku): string
    {
        $attributes = collect($sku['sales_attributes'] ?? $sku['sales_attributes_list'] ?? [])
            ->map(fn ($attribute) => $attribute['value_name'] ?? $attribute['name'] ?? $attribute['value'] ?? null)
            ->filter()
            ->implode(' / ');

        return $attributes ?: ($sku['seller_sku'] ?? 'Default');
    }

    private function extractStock(array $sku): int
    {
        $inventory = $sku['inventory'] ?? $sku['inventory_list'] ?? [];
        $first = $inventory[0] ?? [];

        return (int) ($first['quantity'] ?? $first['available_stock'] ?? $sku['stock'] ?? 0);
    }

    private function extractPrice(array $sku): string
    {
        $price = $sku['price']['tax_exclusive_price']
            ?? $sku['price']['sale_price']
            ?? $sku['price']['original_price']
            ?? $sku['price']
            ?? null;

        if (is_array($price)) {
            $price = $price['amount'] ?? $price['value'] ?? null;
        }

        return $price ? 'Rp'.number_format((float) $price, 0, ',', '.') : '-';
    }
}
