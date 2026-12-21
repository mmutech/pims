<?php

use App\Http\Controllers\Api\Mobile\ApprovalController;
use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\CatalogItemController;
use App\Http\Controllers\Api\Mobile\GoodsReceivedNoteController;
use App\Http\Controllers\Api\Mobile\MaterialRequisitionController;
use App\Http\Controllers\Api\Mobile\MaterialReturnController;
use App\Http\Controllers\Api\Mobile\PushTokenController;
use App\Http\Controllers\Api\Mobile\ReceiptAdviceController;
use App\Http\Controllers\Api\Mobile\StockCountController;
use App\Http\Controllers\Api\Mobile\StockIssueController;
use App\Http\Controllers\Api\Mobile\StockTransferController;
use App\Http\Controllers\Api\Mobile\SupplierReturnController;
use App\Http\Middleware\ExpireIdleSanctumTokens;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware([ExpireIdleSanctumTokens::class, 'auth:sanctum'])->group(function (): void {
        Route::delete('logout', [AuthController::class, 'logout']);
        Route::post('change-password', [AuthController::class, 'changePassword']);
        Route::get('me', [AuthController::class, 'me']);

        Route::post('push-tokens', [PushTokenController::class, 'store']);
        Route::delete('push-tokens', [PushTokenController::class, 'destroy']);

        Route::prefix('approvals')->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index']);
            Route::get('{approval}', [ApprovalController::class, 'show']);
            Route::post('{approval}/act', [ApprovalController::class, 'act']);
        });

        Route::prefix('material-requisitions')->group(function (): void {
            Route::get('/', [MaterialRequisitionController::class, 'index']);
            Route::get('options', [MaterialRequisitionController::class, 'options']);
            Route::post('/', [MaterialRequisitionController::class, 'store']);
            Route::get('{requisition}', [MaterialRequisitionController::class, 'show']);
            Route::match(['put', 'patch'], '{requisition}', [MaterialRequisitionController::class, 'update']);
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
            Route::post('{issue}/post', [StockIssueController::class, 'post']);
            Route::post('{issue}/reverse', [StockIssueController::class, 'reverse']);
            Route::post('{issue}/cancel', [StockIssueController::class, 'cancel']);
            Route::post('{issue}/acknowledge', [StockIssueController::class, 'acknowledge']);
            Route::get('{issue}/return-lines', [StockIssueController::class, 'returnLines']);
        });

        Route::prefix('stock-transfers')->group(function (): void {
            Route::get('/', [StockTransferController::class, 'index']);
            Route::get('options', [StockTransferController::class, 'options']);
            Route::post('/', [StockTransferController::class, 'store']);
            Route::get('{transfer}', [StockTransferController::class, 'show']);
            Route::match(['put', 'patch'], '{transfer}', [StockTransferController::class, 'update']);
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
            Route::match(['put', 'patch'], '{return}', [MaterialReturnController::class, 'update']);
            Route::post('{return}/assess', [MaterialReturnController::class, 'assess']);
            Route::post('{return}/post', [MaterialReturnController::class, 'post']);
            Route::post('{return}/cancel', [MaterialReturnController::class, 'cancel']);
        });

        Route::prefix('receipt-advices')->group(function (): void {
            Route::get('/', [ReceiptAdviceController::class, 'index']);
            Route::get('options', [ReceiptAdviceController::class, 'options']);
            Route::post('/', [ReceiptAdviceController::class, 'store']);
            Route::get('{sra}', [ReceiptAdviceController::class, 'show']);
            Route::post('{sra}/submit', [ReceiptAdviceController::class, 'submit']);
            Route::post('{sra}/verify', [ReceiptAdviceController::class, 'verify']);
            Route::post('{sra}/start-inspection', [ReceiptAdviceController::class, 'startInspection']);
            Route::post('{sra}/record-inspection', [ReceiptAdviceController::class, 'recordInspection']);
            Route::post('{sra}/cancel', [ReceiptAdviceController::class, 'cancel']);
        });

        Route::prefix('goods-received-notes')->group(function (): void {
            Route::get('/', [GoodsReceivedNoteController::class, 'index']);
            Route::get('options', [GoodsReceivedNoteController::class, 'options']);
            Route::post('/', [GoodsReceivedNoteController::class, 'store']);
            Route::get('{grn}', [GoodsReceivedNoteController::class, 'show']);
            Route::post('{grn}/post', [GoodsReceivedNoteController::class, 'post']);
            Route::post('{grn}/cancel', [GoodsReceivedNoteController::class, 'cancel']);
            Route::post('{grn}/reverse', [GoodsReceivedNoteController::class, 'reverse']);
        });

        Route::prefix('supplier-returns')->group(function (): void {
            Route::get('/', [SupplierReturnController::class, 'index']);
            Route::get('options', [SupplierReturnController::class, 'options']);
            Route::post('/', [SupplierReturnController::class, 'store']);
            Route::get('{supplierReturn}', [SupplierReturnController::class, 'show']);
            Route::post('{supplierReturn}/post', [SupplierReturnController::class, 'post']);
            Route::post('{supplierReturn}/cancel', [SupplierReturnController::class, 'cancel']);
        });

        Route::prefix('stock-counts')->group(function (): void {
            Route::get('/', [StockCountController::class, 'index']);
            Route::get('{count}', [StockCountController::class, 'show']);
            Route::post('{count}/start', [StockCountController::class, 'start']);
            Route::post('{count}/entries', [StockCountController::class, 'record']);
        });

        Route::get('catalog/items', [CatalogItemController::class, 'index']);
    });
});
