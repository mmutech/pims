<?php

use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\ApprovalController;
use App\Http\Controllers\Api\Mobile\CatalogItemController;
use App\Http\Controllers\Api\Mobile\MaterialRequisitionController;
use App\Http\Controllers\Api\Mobile\MaterialReturnController;
use App\Http\Controllers\Api\Mobile\StockCountController;
use App\Http\Controllers\Api\Mobile\StockIssueController;
use App\Http\Controllers\Api\Mobile\StockTransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::delete('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::prefix('approvals')->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index']);
            Route::get('{approval}', [ApprovalController::class, 'show']);
            Route::post('{approval}/act', [ApprovalController::class, 'act']);
        });

        Route::get('catalog/items', [CatalogItemController::class, 'index']);

        Route::get('stock-counts', [StockCountController::class, 'index']);
        Route::get('stock-counts/{count}', [StockCountController::class, 'show']);
        Route::post('stock-counts/{count}/start', [StockCountController::class, 'start']);
        Route::post('stock-counts/{count}/entries', [StockCountController::class, 'record']);

        Route::prefix('material-requisitions')->group(function (): void {
            Route::get('/', [MaterialRequisitionController::class, 'index']);
            Route::get('options', [MaterialRequisitionController::class, 'options']);
            Route::post('/', [MaterialRequisitionController::class, 'store']);
            Route::get('{requisition}', [MaterialRequisitionController::class, 'show']);
            Route::put('{requisition}', [MaterialRequisitionController::class, 'update']);
            Route::post('{requisition}/submit', [MaterialRequisitionController::class, 'submit']);
            Route::post('{requisition}/assign-warehouse', [MaterialRequisitionController::class, 'assignWarehouse']);
            Route::post('{requisition}/reserve', [MaterialRequisitionController::class, 'reserve']);
            Route::post('{requisition}/cancel', [MaterialRequisitionController::class, 'cancel']);
        });

        Route::prefix('stock-issues')->group(function (): void {
            Route::get('/', [StockIssueController::class, 'index']);
            Route::get('create-options', [StockIssueController::class, 'createOptions']);
            Route::post('/', [StockIssueController::class, 'store']);
            Route::get('{issue}', [StockIssueController::class, 'show']);
            Route::get('{issue}/return-lines', [StockIssueController::class, 'returnLines']);
            Route::post('{issue}/post', [StockIssueController::class, 'post']);
            Route::post('{issue}/reverse', [StockIssueController::class, 'reverse']);
            Route::post('{issue}/cancel', [StockIssueController::class, 'cancel']);
            Route::post('{issue}/acknowledge', [StockIssueController::class, 'acknowledge']);
        });

        Route::prefix('stock-transfers')->group(function (): void {
            Route::get('/', [StockTransferController::class, 'index']);
            Route::get('options', [StockTransferController::class, 'options']);
            Route::post('/', [StockTransferController::class, 'store']);
            Route::get('{transfer}', [StockTransferController::class, 'show']);
            Route::put('{transfer}', [StockTransferController::class, 'update']);
            Route::post('{transfer}/submit', [StockTransferController::class, 'submit']);
            Route::post('{transfer}/cancel', [StockTransferController::class, 'cancel']);
            Route::post('{transfer}/dispatch', [StockTransferController::class, 'dispatch']);
            Route::post('{transfer}/receive', [StockTransferController::class, 'receive']);
            Route::post('{transfer}/discrepancies/{discrepancy}/resolve', [StockTransferController::class, 'resolveDiscrepancy']);
        });

        Route::prefix('material-returns')->group(function (): void {
            Route::get('/', [MaterialReturnController::class, 'index']);
            Route::get('options', [MaterialReturnController::class, 'options']);
            Route::post('/', [MaterialReturnController::class, 'store']);
            Route::get('{return}', [MaterialReturnController::class, 'show']);
            Route::put('{return}', [MaterialReturnController::class, 'update']);
            Route::post('{return}/assess', [MaterialReturnController::class, 'assess']);
            Route::post('{return}/post', [MaterialReturnController::class, 'post']);
            Route::post('{return}/cancel', [MaterialReturnController::class, 'cancel']);
        });
    });
});
