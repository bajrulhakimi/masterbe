<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceProductMapping extends Model
{
    protected $fillable = [
        'store_api_id',
        'product_id',
        'product_variant_id',
        'platform',
        'listing_status',
        'listing_title',
        'listing_price',
        'failed_reason',
        'last_pushed_at',
        'marketplace_product_id',
        'marketplace_sku_id',
        'marketplace_seller_sku',
        'raw_payload',
    ];

    protected $casts = [
        'raw_payload' => 'array',
        'last_pushed_at' => 'datetime',
    ];

    public function storeApi(): BelongsTo
    {
        return $this->belongsTo(StoreApi::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
