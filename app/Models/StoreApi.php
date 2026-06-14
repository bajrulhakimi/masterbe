<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreApi extends Model
{
    protected $fillable = [
        'code',
        'platform',
        'name',
        'detail',
        'connected',
        'shop_id',
        'app_key',
        'app_secret',
        'access_token',
        'refresh_token',
        'shop_cipher',
        'token_expires_at',
        'last_sync_at',
        'sync_status',
    ];

    protected $casts = [
        'connected' => 'boolean',
        'last_sync_at' => 'datetime',
        'token_expires_at' => 'datetime',
    ];
}
