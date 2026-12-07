<?php

use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\StockCountController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::delete('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::get('stock-counts', [StockCountController::class, 'index']);
        Route::get('stock-counts/{count}', [StockCountController::class, 'show']);
        Route::post('stock-counts/{count}/start', [StockCountController::class, 'start']);
        Route::post('stock-counts/{count}/entries', [StockCountController::class, 'record']);
    });
});
