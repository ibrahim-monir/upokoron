<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Supply\SupplySyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Supply Sync API (/api/v1/supply)
|--------------------------------------------------------------------------
|
| Shared stock with the Upokoron Supply System (wholesale). Authenticated by
| the dedicated X-Supply-Sync-Token header; disabled (503) until
| SUPPLY_SYNC_TOKEN is configured on the server. Never an admin session.
|
*/

Route::middleware(['supply.sync', 'throttle:supply-sync'])->group(function (): void {
    Route::get('products', [SupplySyncController::class, 'index'])->name('products.index');
    Route::get('products/{product}', [SupplySyncController::class, 'show'])->name('products.show');
    Route::post('products', [SupplySyncController::class, 'upsertProduct'])->name('products.upsert');

    Route::post('stock/reserve', [SupplySyncController::class, 'reserve'])->name('stock.reserve');
    Route::post('stock/release', [SupplySyncController::class, 'release'])->name('stock.release');
    Route::post('stock/deduct', [SupplySyncController::class, 'deduct'])->name('stock.deduct');
    Route::post('stock/adjust', [SupplySyncController::class, 'adjust'])->name('stock.adjust');
});
