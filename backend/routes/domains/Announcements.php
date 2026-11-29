<?php

use App\Domains\Announcements\Http\Controllers\AnnouncementsController;
use Illuminate\Support\Facades\Route;

Route::prefix('announcements')->middleware('bearer')->group(function (): void {
    Route::get('/', [AnnouncementsController::class, 'listAnnouncements'])
        ->middleware('roles:Admin,AssistantAdmin,Auditor,Treasurer')->name('ListAnnouncements');
    Route::middleware('roles:Admin,AssistantAdmin')->group(function (): void {
        Route::post('/', [AnnouncementsController::class, 'createAnnouncement'])->name('CreateAnnouncement');
        Route::put('/{announcementId}', [AnnouncementsController::class, 'updateAnnouncement'])->whereUuid('announcementId')->name('UpdateAnnouncement');
        Route::delete('/{announcementId}', [AnnouncementsController::class, 'deleteAnnouncement'])->whereUuid('announcementId')->name('DeleteAnnouncement');
    });
});
