<?php

use App\Http\Controllers\Api\StockManagerController;
use Illuminate\Support\Facades\Route;

Route::prefix('stock-manager')->group(function (): void {
    Route::get('/', [StockManagerController::class, 'index']);
    Route::post('/products', [StockManagerController::class, 'storeProduct']);
    Route::put('/products/{id}', [StockManagerController::class, 'updateProduct']);
    Route::put('/products/{id}/stock', [StockManagerController::class, 'updateStock']);
    Route::post('/products/{id}/drafts', [StockManagerController::class, 'generateProductDrafts']);
    Route::post('/products/{id}/sync', [StockManagerController::class, 'syncProduct']);
    Route::delete('/products/{id}', [StockManagerController::class, 'destroyProduct']);
    Route::post('/stock/bulk', [StockManagerController::class, 'bulkUpdateStock']);
    Route::post('/listing-drafts/{id}/publish', [StockManagerController::class, 'publishDraft']);
    Route::delete('/history', [StockManagerController::class, 'clearHistory']);
    Route::post('/apis', [StockManagerController::class, 'storeApi']);
    Route::patch('/apis/{id}', [StockManagerController::class, 'toggleApi']);
    Route::put('/apis/{id}', [StockManagerController::class, 'updateApi']);
    Route::delete('/apis/{id}', [StockManagerController::class, 'destroyApi']);
    Route::post('/sync', [StockManagerController::class, 'syncAll']);
    Route::get('/tiktok/auth/{id}', [StockManagerController::class, 'tiktokAuthUrl']);
    Route::post('/tiktok/token/{id}', [StockManagerController::class, 'tiktokExchangeCode']);
    Route::post('/tiktok/import/{id}', [StockManagerController::class, 'tiktokImportProducts']);
});

Route::get('/tiktok/callback', [StockManagerController::class, 'tiktokCallback']);
