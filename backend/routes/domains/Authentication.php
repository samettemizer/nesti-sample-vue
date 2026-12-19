<?php

use App\Domains\Authentication\Http\Controllers\AuthenticationController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthenticationController::class, 'login']);
Route::post('/auth/refresh-token', [AuthenticationController::class, 'refreshToken']);
Route::middleware('bearer')->group(function () {
    Route::post('/auth/logout', [AuthenticationController::class, 'logout']);
    Route::get('/auth/me', [AuthenticationController::class, 'getCurrentUser']);
    Route::post('/auth/change-password', [AuthenticationController::class, 'changePassword']);
});
