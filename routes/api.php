<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CrawlerController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Health check endpoint (no authentication required)
Route::get('/health', [CrawlerController::class, 'healthCheck']);

// API v1 routes with authentication
Route::prefix('v1')->middleware('api.key')->group(function () {

    // Crawler task dispatch
    Route::post('/crawler/dispatch', [CrawlerController::class, 'dispatchTask']);

    // Get crawler results
    Route::get('/crawler/results', [CrawlerController::class, 'getResults']);

    // Acknowledge processed results
    Route::post('/crawler/acknowledge', [CrawlerController::class, 'acknowledgeResults']);

    // Health check (authenticated version)
    Route::get('/health', [CrawlerController::class, 'healthCheck']);
});
