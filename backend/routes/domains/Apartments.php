<?php

use App\Domains\Apartments\Http\Controllers\ApartmentsController;
use Illuminate\Support\Facades\Route;

Route::prefix('apartments')->middleware('bearer')->group(function () {
    Route::middleware('roles:Admin,AssistantAdmin,Auditor,Treasurer')->group(function () {
        Route::get('/', [ApartmentsController::class, 'listApartments'])->name('ListApartments');
        Route::get('/{apartmentId}', [ApartmentsController::class, 'getApartment'])->whereUuid('apartmentId')->name('GetApartment');
        Route::get('/{apartmentId}/expense-settings', [ApartmentsController::class, 'getExpenseSettings'])->whereUuid('apartmentId')->name('GetExpenseSettings');
    });
    Route::middleware('roles:Admin')->group(function () {
        Route::post('/', [ApartmentsController::class, 'createApartment'])->name('CreateApartment');
        Route::put('/{apartmentId}', [ApartmentsController::class, 'updateApartment'])->whereUuid('apartmentId')->name('UpdateApartment');
        Route::put('/{apartmentId}/expense-settings', [ApartmentsController::class, 'updateExpenseSettings'])->whereUuid('apartmentId')->name('UpdateExpenseSettings');
    });
});
