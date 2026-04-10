<?php

use App\Http\Controllers\Analytics\DashboardController;
use App\Http\Middleware\AnalyticsAccess;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Analytics Web Routes
|--------------------------------------------------------------------------
*/

// Public test route (no auth required)
Route::get('/analytics/test', function () {
    return ['status' => 'ok', 'message' => 'Analytics routes are working'];
});

// Protected analytics routes
Route::middleware(['web', 'auth', AnalyticsAccess::class])->prefix('analytics')->group(function () {
    
    // Main dashboard view
    Route::get('/', [DashboardController::class, 'index'])->name('analytics.dashboard');
    
    // Data endpoints for AJAX calls
    Route::get('/data/summary', [DashboardController::class, 'getDashboardSummary'])->name('analytics.data.summary');
    Route::get('/data/revenue', [DashboardController::class, 'getRevenueMetrics'])->name('analytics.data.revenue');
    Route::get('/data/customers', [DashboardController::class, 'getCustomerAnalytics'])->name('analytics.data.customers');
    Route::get('/data/products', [DashboardController::class, 'getProductAnalytics'])->name('analytics.data.products');
    
    // Export endpoints
    Route::get('/export', [DashboardController::class, 'exportReport'])->name('analytics.export');
});
