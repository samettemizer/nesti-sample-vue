<?php

use App\Domains\PanelUsers\Http\Controllers\PanelUsersController;
use Illuminate\Support\Facades\Route;

Route::middleware(['bearer', 'roles:Admin'])->group(function () {
    Route::post('/panel-users', [PanelUsersController::class, 'createUser']);
    Route::get('/panel-users', [PanelUsersController::class, 'listUsers']);
    Route::put('/panel-users/{userId}', [PanelUsersController::class, 'updateUser'])->whereUuid('userId');
    Route::post('/panel-users/{userId}/reset-password', [PanelUsersController::class, 'resetPassword'])->whereUuid('userId');
    Route::delete('/panel-users/{userId}', [PanelUsersController::class, 'deactivateUser'])->whereUuid('userId');
    Route::get('/roles', [PanelUsersController::class, 'listRoles']);
});
