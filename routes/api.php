<?php

use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MaintenanceRecordController;
use App\Http\Controllers\Api\SyncSnapshotController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'active.user'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', DashboardController::class);
    Route::get('/sync/snapshot', SyncSnapshotController::class);
    Route::apiResource('assets', AssetController::class);
    Route::apiResource('transactions', TransactionController::class)->only(['index', 'store']);
    Route::get('/damaged-items', [TransactionController::class, 'damagedItems']);
    Route::apiResource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('/assets/{asset}/maintenance', [MaintenanceRecordController::class, 'store']);
    Route::get('/scan/{token}', [AssetController::class, 'scan']);
    Route::get('/sync-events', [AssetController::class, 'syncStatus']);
    Route::get('/sync-events/failed', [AssetController::class, 'failedSyncs']);
    Route::post('/sync-events/{syncEvent}/retry', [AssetController::class, 'retrySync']);
    Route::post('/sync-events/retry-all', [AssetController::class, 'retryAllSyncs']);
    Route::post('/sync-events/resync-assets', [AssetController::class, 'resyncAll']);
    Route::apiResource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('/me', fn (Request $request) => $request->user());
});
