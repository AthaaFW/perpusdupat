<?php

use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\BookApiController;
use App\Http\Controllers\Api\V1\DashboardApiController;
use App\Http\Controllers\Api\V1\LoanReceiptApiController;
use App\Http\Controllers\Api\V1\VisitApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    // Public media proxy with CORS headers (useful for Flutter Web during local dev)
    Route::get('/storage/{path}', function (string $path) {
        $baseDir = realpath(storage_path('app/public'));
        $fullPath = $baseDir ? realpath($baseDir.DIRECTORY_SEPARATOR.$path) : false;

        abort_unless(
            $baseDir && $fullPath && str_starts_with($fullPath, $baseDir.DIRECTORY_SEPARATOR) && is_file($fullPath),
            404
        );

        return response()->file($fullPath, [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    })->where('path', '.*');

    // Public Student Auth
    Route::post('/auth/login', [AuthApiController::class, 'login']);
    Route::post('/auth/register', [AuthApiController::class, 'register']);

    // Authenticated Endpoints
    Route::middleware('auth:sanctum')->group(function () {
        // Auth session
        Route::get('/auth/me', [AuthApiController::class, 'me']);
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);

        // Student dashboard
        Route::get('/dashboard', [DashboardApiController::class, 'index']);

        // Catalog & Scanner
        Route::get('/categories', [BookApiController::class, 'categories']);
        Route::get('/books', [BookApiController::class, 'index']);
        Route::get('/books/check-isbn/{isbn}', [BookApiController::class, 'checkIsbn']);
        Route::get('/books/{book}', [BookApiController::class, 'show']);
        Route::post('/books/isbn-scan', [BookApiController::class, 'scanIsbn']);

        // Loan receipts (checkout, list, detail, cancel, extension)
        Route::get('/loan-receipts', [LoanReceiptApiController::class, 'index']);
        Route::post('/loan-receipts', [LoanReceiptApiController::class, 'store']);
        Route::get('/loan-receipts/{receipt}', [LoanReceiptApiController::class, 'show']);
        Route::post('/loan-receipts/{receipt}/cancel', [LoanReceiptApiController::class, 'cancel']);
        Route::post('/loan-receipts/{receipt}/extend', [LoanReceiptApiController::class, 'requestExtension']);

        // Visit history
        Route::get('/visits', [VisitApiController::class, 'index']);
    });
});
