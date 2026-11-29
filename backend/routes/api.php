<?php

use App\Http\Controllers\TestController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', fn () => response('Healthy', 200)->header('Content-Type', 'text/plain'));
Route::get('/health/ready', function () {
    try { DB::select('SELECT 1'); }
    catch (\Throwable) { return response('Unhealthy', 503)->header('Content-Type', 'text/plain'); }
    return response('Healthy', 200)->header('Content-Type', 'text/plain');
});

Route::get('/test', [TestController::class, '__invoke'])
    ->middleware(['bearer', 'roles:Admin']);

foreach (['Authentication', 'PanelUsers', 'Apartments', 'Members', 'Transactions', 'Announcements'] as $domain) {
    require __DIR__.'/domains/'.$domain.'.php';
}
