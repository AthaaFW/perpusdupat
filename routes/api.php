<?php

use App\Http\Controllers\Api\V1\BookApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/categories', [BookApiController::class, 'categories']);
    Route::get('/books/check-isbn/{isbn}', [BookApiController::class, 'checkIsbn']);
    Route::post('/books/isbn-scan', [BookApiController::class, 'scanIsbn']);
});
