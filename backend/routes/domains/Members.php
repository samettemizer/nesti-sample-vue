<?php

use App\Domains\Members\Http\Controllers\MembersController;
use Illuminate\Support\Facades\Route;

Route::middleware('bearer')->prefix('members')->group(function () {
    Route::middleware('roles:Admin,AssistantAdmin,Auditor,Treasurer')->group(function () {
        Route::get('export', [MembersController::class, 'exportMembers'])->name('ExportMembers');
        Route::get('/', [MembersController::class, 'listMembers'])->name('ListMembers');
        Route::get('{memberId}', [MembersController::class, 'getMember'])->whereUuid('memberId')->name('GetMember');
    });
    Route::middleware('roles:Admin,AssistantAdmin')->group(function () {
        Route::post('/', [MembersController::class, 'createMember'])->name('CreateMember');
        Route::put('{memberId}', [MembersController::class, 'updateMember'])->whereUuid('memberId')->name('UpdateMember');
        Route::delete('{memberId}', [MembersController::class, 'deactivateMember'])->whereUuid('memberId')->name('DeactivateMember');
    });
});
