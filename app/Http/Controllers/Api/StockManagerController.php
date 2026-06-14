<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceProductMapping;
use App\Models\Product;
use App\Models\StockHistory;
use App\Models\StoreApi;
use App\Models\SyncLog;
use App\Services\TikTokShopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockManagerController extends Controller
{
    private const PLATFORMS = ['shopee', 'tiktok', 'lazada', 'tokopedia', 'manual'];

    public function __construct(private readonly TikTokShopService $tikTokShop)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:80'],
            'harga' => ['nullable', 'string', 'max:80'],
            'emoji' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string'],
            'platform' => ['required', 'array', 'min:1'],
            'platform.*' => ['in:'.implode(',', self::PLATFORMS)],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.stok' => ['required', 'integer', 'min:0'],
            'variants.*.min' => ['required', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.foto' => ['nullable', 'string'],
        ]);

        $product = DB::transaction(function () use ($data): Product {
            $variants = $data['variants'];
            unset($data['variants']);

            $product = Product::query()->create([
                'name' => $data['name'],
                'sku' => $data['sku'] ?: 'SKU-'.now()->getTimestampMs(),
                'harga' => $data['harga'] ?: '-',
                'emoji' => $data['emoji'] ?: 'PROD',
                'description' => $data['description'] ?? null,
                'platform' => $data['platform'],
                'penjualan' => 0,
            ]);

            $product->variants()->createMany($variants);
            $product->load('variants');
            $this->createDraftListingsForProduct($product);

            return $product;
        });

        return response()->json($this->state(), 201);
    }

    public function updateStock(Request $request, int|string $id): JsonResponse
    {
        $payload = $request->validate([
            'variants' => ['required', 'array'],
            'variants.*.name' => ['required', 'string'],
            'variants.*.stok' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:180'],
        ]);

        $product = Product::query()->with('variants')->find($id);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        $note = trim($payload['note'] ?? '') ?: 'update manual';
        $incoming = collect($payload['variants'])->keyBy('name');

        DB::transaction(function () use ($product, $incoming, $note): void {
            foreach ($product->variants as $variant) {
                $updated = $incoming->get($variant->name);

                if (! $updated) {
                    continue;
                }

                $oldStock = (int) $variant->stok;
                $newStock = (int) $updated['stok'];

                if ($oldStock !== $newStock) {
                    StockHistory::query()->create([
                        'dir' => $newStock > $oldStock ? 'up' : 'down',
                        'name' => Str::limit($product->name, 40, ''),
                        'detail' => $variant->name.': '.($newStock > $oldStock ? '+' : '-').abs($newStock - $oldStock).' unit - '.$note,
                        'time' => now()->timezone('Asia/Jakarta')->format('H:i'),
                        'date' => now()->timezone('Asia/Jakarta')->translatedFormat('j M'),
                    ]);
                }

                $variant->update(['stok' => $newStock]);
            }

            $extraHistoryIds = StockHistory::query()
                ->latest()
                ->skip(150)
                ->take(PHP_INT_MAX)
                ->pluck('id');

            StockHistory::query()->whereIn('id', $extraHistoryIds)->delete();
        });

        return response()->json($this->state());
    }

    public function updateProduct(Request $request, int|string $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:80'],
            'harga' => ['nullable', 'string', 'max:80'],
            'emoji' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string'],
            'platform' => ['required', 'array', 'min:1'],
            'platform.*' => ['in:'.implode(',', self::PLATFORMS)],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.stok' => ['required', 'integer', 'min:0'],
            'variants.*.min' => ['required', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.foto' => ['nullable', 'string'],
        ]);

        $product = Product::query()->find($id);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        DB::transaction(function () use ($product, $data): void {
            $variants = $data['variants'];
            unset($data['variants']);

            $product->update([
                'name' => $data['name'],
                'sku' => $data['sku'] ?: $product->sku,
                'harga' => $data['harga'] ?: '-',
                'emoji' => $data['emoji'] ?: 'PROD',
                'description' => $data['description'] ?? null,
                'platform' => $data['platform'],
            ]);

            $product->variants()->delete();
            $product->variants()->createMany($variants);
            $product->load('variants');
            $this->refreshDraftListingsForProduct($product);
        });

        return response()->json($this->state());
    }

    public function destroyProduct(int|string $id): JsonResponse
    {
        Product::query()->whereKey($id)->delete();

        return response()->json($this->state());
    }

    public function clearHistory(): JsonResponse
    {
        StockHistory::query()->delete();

        return response()->json($this->state());
    }

    public function toggleApi(int|string $id): JsonResponse
    {
        $api = StoreApi::query()
            ->where('code', $id)
            ->orWhere('id', $id)
            ->first();

        if ($api) {
            $api->update(['connected' => ! $api->connected]);
        }

        return response()->json($this->state());
    }

    public function storeApi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'in:'.implode(',', self::PLATFORMS)],
            'name' => ['required', 'string', 'max:100'],
            'detail' => ['nullable', 'string', 'max:120'],
            'shop_id' => ['nullable', 'string', 'max:120'],
            'app_key' => ['nullable', 'string', 'max:160'],
            'app_secret' => ['nullable', 'string', 'max:200'],
            'access_token' => ['nullable', 'string'],
            'shop_cipher' => ['nullable', 'string', 'max:255'],
            'connected' => ['boolean'],
        ]);

        StoreApi::query()->create([
            ...$data,
            'code' => $data['platform'].'-'.Str::lower(Str::random(8)),
            'connected' => (bool) ($data['connected'] ?? false),
            'sync_status' => 'idle',
        ]);

        return response()->json($this->state(), 201);
    }

    public function updateApi(Request $request, int|string $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'detail' => ['nullable', 'string', 'max:120'],
            'shop_id' => ['nullable', 'string', 'max:120'],
            'app_key' => ['nullable', 'string', 'max:160'],
            'app_secret' => ['nullable', 'string', 'max:200'],
            'access_token' => ['nullable', 'string'],
            'shop_cipher' => ['nullable', 'string', 'max:255'],
            'connected' => ['boolean'],
        ]);

        $api = StoreApi::query()
            ->where('code', $id)
            ->orWhere('id', $id)
            ->first();

        if (! $api) {
            return response()->json(['message' => 'Toko tidak ditemukan.'], 404);
        }

        if (($data['app_secret'] ?? '') === '') {
            unset($data['app_secret']);
        }

        if (($data['access_token'] ?? '') === '') {
            unset($data['access_token']);
        }

        $api->update($data);

        return response()->json($this->state());
    }

    public function tiktokAuthUrl(int|string $id): JsonResponse
    {
        $api = $this->findApi($id);

        if (! $api || $api->platform !== 'tiktok') {
            return response()->json(['message' => 'Koneksi TikTok tidak ditemukan.'], 404);
        }

        try {
            return response()->json(['auth_url' => $this->tikTokShop->authUrl($api)]);
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function tiktokExchangeCode(Request $request, int|string $id): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $api = $this->findApi($id);

        if (! $api || $api->platform !== 'tiktok') {
            return response()->json(['message' => 'Koneksi TikTok tidak ditemukan.'], 404);
        }

        try {
            $this->tikTokShop->exchangeCode($api, $data['code']);

            return response()->json($this->state());
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function tiktokImportProducts(int|string $id): JsonResponse
    {
        $api = $this->findApi($id);

        if (! $api || $api->platform !== 'tiktok') {
            return response()->json(['message' => 'Koneksi TikTok tidak ditemukan.'], 404);
        }

        try {
            $result = $this->tikTokShop->importProducts($api);

            SyncLog::query()->create([
                'store_api_id' => $api->id,
                'platform' => 'tiktok',
                'store_name' => $api->name,
                'action' => 'import_products',
                'status' => 'imported',
                'message' => $result['imported'].' produk TikTok berhasil diimpor.',
                'payload' => ['imported' => $result['imported']],
            ]);

            return response()->json($this->state());
        } catch (\Throwable $exception) {
            SyncLog::query()->create([
                'store_api_id' => $api->id,
                'platform' => 'tiktok',
                'store_name' => $api->name,
                'action' => 'import_products',
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function tiktokCallback(Request $request): JsonResponse
    {
        $code = $request->query('code');
        $state = $request->query('state');
        $api = $state ? StoreApi::query()->where('code', $state)->first() : null;

        if (! $code || ! $api) {
            return response()->json(['message' => 'Callback TikTok tidak valid.'], 422);
        }

        try {
            $this->tikTokShop->exchangeCode($api, $code);

            return response()->json(['message' => 'TikTok berhasil terhubung. Silakan kembali ke aplikasi dan klik Import Produk TikTok.']);
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function destroyApi(int|string $id): JsonResponse
    {
        $api = StoreApi::query()
            ->where('code', $id)
            ->orWhere('id', $id)
            ->first();

        if ($api) {
            $api->delete();
        }

        return response()->json($this->state());
    }

    public function syncProduct(int|string $id): JsonResponse
    {
        $product = Product::query()->with('variants')->find($id);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        $this->runSync(Product::query()->whereKey($product->id));

        return response()->json($this->state());
    }

    public function syncAll(): JsonResponse
    {
        $this->runSync(Product::query());

        return response()->json($this->state());
    }

    public function bulkUpdateStock(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'mode' => ['required', 'in:set,add,subtract'],
            'value' => ['required', 'integer', 'min:0'],
            'platform' => ['nullable', 'in:'.implode(',', self::PLATFORMS)],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:180'],
        ]);

        $value = (int) $payload['value'];
        $note = trim($payload['note'] ?? '') ?: 'bulk stok';
        $productIds = collect($payload['product_ids'] ?? [])->filter()->values();

        $query = Product::query()->with('variants');

        if (($payload['platform'] ?? null) !== null) {
            $query->whereJsonContains('platform', $payload['platform']);
        }

        if ($productIds->isNotEmpty()) {
            $query->whereKey($productIds);
        }

        $products = $query->get();
        $changedProducts = 0;
        $changedVariants = 0;

        DB::transaction(function () use ($products, $payload, $value, $note, &$changedProducts, &$changedVariants): void {
            foreach ($products as $product) {
                $productChanges = 0;

                foreach ($product->variants as $variant) {
                    if ($variant->stok === 999 && $payload['mode'] !== 'set') {
                        continue;
                    }

                    $oldStock = (int) $variant->stok;
                    $newStock = match ($payload['mode']) {
                        'add' => $oldStock + $value,
                        'subtract' => max(0, $oldStock - $value),
                        default => $value,
                    };

                    if ($oldStock === $newStock) {
                        continue;
                    }

                    $variant->update(['stok' => $newStock]);
                    $productChanges++;
                    $changedVariants++;
                }

                if ($productChanges > 0) {
                    $changedProducts++;
                    StockHistory::query()->create([
                        'dir' => $payload['mode'] === 'subtract' ? 'down' : 'up',
                        'name' => Str::limit($product->name, 40, ''),
                        'detail' => $productChanges.' SKU diupdate massal - '.$note,
                        'time' => now()->timezone('Asia/Jakarta')->format('H:i'),
                        'date' => now()->timezone('Asia/Jakarta')->translatedFormat('j M'),
                    ]);
                }
            }

            SyncLog::query()->create([
                'platform' => $payload['platform'] ?? 'all',
                'store_name' => 'Master Stok Lokal',
                'action' => 'bulk_stock',
                'status' => 'updated',
                'message' => $changedProducts.' produk / '.$changedVariants.' SKU berhasil diupdate massal.',
                'payload' => [
                    'mode' => $payload['mode'],
                    'value' => $value,
                    'products' => $changedProducts,
                    'variants' => $changedVariants,
                ],
            ]);
        });

        return response()->json($this->state());
    }

    public function generateProductDrafts(int|string $id): JsonResponse
    {
        $product = Product::query()->with('variants')->find($id);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        $this->createDraftListingsForProduct($product);

        return response()->json($this->state());
    }

    public function publishDraft(int|string $id): JsonResponse
    {
        $draft = MarketplaceProductMapping::query()
            ->with(['storeApi', 'product'])
            ->whereKey($id)
            ->whereNull('product_variant_id')
            ->first();

        if (! $draft || ! $draft->storeApi || ! $draft->product) {
            return response()->json(['message' => 'Draft listing tidak ditemukan.'], 404);
        }

        $store = $draft->storeApi;
        $credentialReady = filled($store->app_key) && (filled($store->access_token) || filled($store->shop_id));
        $status = $credentialReady ? 'publishing' : 'failed';
        $message = $credentialReady
            ? 'Draft '.$draft->product->name.' siap dipublish ke '.$store->name.'.'
            : 'Credential '.$store->name.' belum lengkap. Draft tetap tersimpan di master lokal.';

        $draft->update([
            'listing_status' => $status,
            'failed_reason' => $credentialReady ? null : 'Credential toko belum lengkap',
            'last_pushed_at' => now(),
        ]);

        SyncLog::query()->create([
            'store_api_id' => $store->id,
            'product_id' => $draft->product->id,
            'platform' => $store->platform,
            'store_name' => $store->name,
            'action' => 'publish_draft',
            'status' => $status,
            'message' => $message,
            'payload' => [
                'draft_id' => $draft->id,
                'credential_ready' => $credentialReady,
            ],
        ]);

        return response()->json($this->state());
    }

    private function runSync($productQuery): void
    {
        $products = $productQuery->with('variants')->get();
        $connectedStores = StoreApi::query()->where('connected', true)->get();

        foreach ($connectedStores as $store) {
            $storeProductCount = $products->filter(fn (Product $product) => in_array($store->platform, $product->platform ?? [], true))->count();
            $storeVariantCount = $products
                ->filter(fn (Product $product) => in_array($store->platform, $product->platform ?? [], true))
                ->flatMap(fn (Product $product) => $product->variants)
                ->count();

            $status = $store->app_key && $store->shop_id ? 'ready' : 'pending_credentials';
            $message = $status === 'ready'
                ? $storeProductCount.' produk / '.$storeVariantCount.' SKU siap dikirim ke '.$store->platform
                : 'Credential '.$store->platform.' belum lengkap. Data sudah dicatat, belum dikirim ke marketplace.';

            $store->update([
                'last_sync_at' => now(),
                'sync_status' => $status,
            ]);

            SyncLog::query()->create([
                'store_api_id' => $store->id,
                'platform' => $store->platform,
                'store_name' => $store->name,
                'action' => 'sync_inventory',
                'status' => $status,
                'message' => $message,
                'payload' => [
                    'products' => $storeProductCount,
                    'variants' => $storeVariantCount,
                    'credential_ready' => $status === 'ready',
                ],
            ]);

            StockHistory::query()->create([
                'dir' => $status === 'ready' ? 'up' : 'down',
                'name' => 'Sinkronisasi '.$store->name,
                'detail' => $message,
                'time' => now()->timezone('Asia/Jakarta')->format('H:i'),
                'date' => now()->timezone('Asia/Jakarta')->translatedFormat('j M'),
            ]);
        }
    }

    private function state(): array
    {
        return [
            'products' => Product::query()
                ->with('variants')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Product $product) => $this->productPayload($product))
                ->values(),
            'history' => StockHistory::query()
                ->latest()
                ->limit(150)
                ->get()
                ->map(fn (StockHistory $history) => [
                    'id' => $history->id,
                    'dir' => $history->dir,
                    'name' => $history->name,
                    'detail' => $history->detail,
                    'time' => $history->time,
                    'date' => $history->date,
                ])
                ->values(),
            'apis' => StoreApi::query()
                ->orderBy('id')
                ->get()
                ->map(fn (StoreApi $api) => [
                    'id' => $api->code,
                    'platform' => $api->platform,
                    'name' => $api->name,
                    'detail' => $api->detail,
                    'connected' => $api->connected,
                    'shop_id' => $api->shop_id,
                    'shop_cipher' => $api->shop_cipher,
                    'app_key' => $api->app_key,
                    'has_app_secret' => filled($api->app_secret),
                    'has_access_token' => filled($api->access_token),
                    'has_refresh_token' => filled($api->refresh_token),
                    'token_expires_at' => $api->token_expires_at?->toDateTimeString(),
                    'last_sync_at' => $api->last_sync_at?->toDateTimeString(),
                    'sync_status' => $api->sync_status,
                ])
                ->values(),
            'sync_logs' => SyncLog::query()
                ->latest()
                ->limit(50)
                ->get()
                ->map(fn (SyncLog $log) => [
                    'id' => $log->id,
                    'platform' => $log->platform,
                    'store_name' => $log->store_name,
                    'action' => $log->action,
                    'status' => $log->status,
                    'message' => $log->message,
                    'created_at' => $log->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                ])
                ->values(),
            'listing_drafts' => MarketplaceProductMapping::query()
                ->with(['storeApi', 'product.variants'])
                ->whereNull('product_variant_id')
                ->where('marketplace_product_id', 'like', 'draft-%')
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (MarketplaceProductMapping $draft) => [
                    'id' => $draft->id,
                    'status' => $draft->listing_status,
                    'title' => $draft->listing_title,
                    'price' => $draft->listing_price,
                    'platform' => $draft->platform,
                    'store_id' => $draft->storeApi?->code,
                    'store_name' => $draft->storeApi?->name,
                    'product_id' => $draft->product_id,
                    'product_name' => $draft->product?->name,
                    'sku' => $draft->product?->sku,
                    'variant_count' => $draft->product?->variants?->count() ?? 0,
                    'failed_reason' => $draft->failed_reason,
                    'last_pushed_at' => $draft->last_pushed_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                    'created_at' => $draft->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                ])
                ->values(),
        ];
    }

    private function createDraftListingsForProduct(Product $product): void
    {
        $platforms = $product->platform ?? [];

        StoreApi::query()
            ->where('connected', true)
            ->whereIn('platform', $platforms)
            ->get()
            ->each(function (StoreApi $store) use ($product): void {
                MarketplaceProductMapping::query()->updateOrCreate([
                    'store_api_id' => $store->id,
                    'product_id' => $product->id,
                    'product_variant_id' => null,
                    'platform' => $store->platform,
                    'marketplace_product_id' => 'draft-'.$store->id.'-'.$product->id,
                ], [
                    'listing_status' => 'draft',
                    'listing_title' => $product->name,
                    'listing_price' => $product->harga,
                    'failed_reason' => null,
                    'marketplace_sku_id' => null,
                    'marketplace_seller_sku' => $product->sku,
                    'raw_payload' => $this->productPayload($product),
                ]);
            });
    }

    private function refreshDraftListingsForProduct(Product $product): void
    {
        MarketplaceProductMapping::query()
            ->where('product_id', $product->id)
            ->whereNull('product_variant_id')
            ->where('marketplace_product_id', 'like', 'draft-%')
            ->whereNotIn('platform', $product->platform ?? [])
            ->delete();

        $this->createDraftListingsForProduct($product);

        MarketplaceProductMapping::query()
            ->where('product_id', $product->id)
            ->whereNull('product_variant_id')
            ->where('marketplace_product_id', 'like', 'draft-%')
            ->update([
                'listing_title' => $product->name,
                'listing_price' => $product->harga,
                'marketplace_seller_sku' => $product->sku,
                'raw_payload' => $this->productPayload($product),
            ]);
    }

    private function findApi(int|string $id): ?StoreApi
    {
        return StoreApi::query()
            ->where('code', $id)
            ->orWhere('id', $id)
            ->first();
    }

    private function productPayload(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'harga' => $product->harga,
            'penjualan' => $product->penjualan,
            'platform' => $product->platform,
            'emoji' => $product->emoji,
            'description' => $product->description,
            'variants' => $product->variants->map(fn ($variant) => [
                'name' => $variant->name,
                'stok' => $variant->stok,
                'min' => $variant->min,
                'sku' => $variant->sku,
                'foto' => $variant->foto,
            ])->values(),
        ];
    }
}
