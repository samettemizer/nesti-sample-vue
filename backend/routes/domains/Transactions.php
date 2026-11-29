<?php

use App\Domains\Transactions\Http\Controllers\TransactionsController;
use Illuminate\Support\Facades\Route;

Route::prefix('transactions')->middleware('bearer')->group(function (): void {
    Route::middleware('roles:Admin,AssistantAdmin,Auditor,Treasurer')->group(function (): void {
        Route::get('overdue-balances', [TransactionsController::class, 'getOverdueBalances'])->name('GetOverdueBalances');
        Route::get('', [TransactionsController::class, 'listTransactions'])->name('ListTransactions');
    });
    Route::middleware('roles:Admin,Treasurer')->group(function (): void {
        Route::post('accruals', [TransactionsController::class, 'createAccrual'])->name('CreateAccrual');
        Route::post('', [TransactionsController::class, 'createTransaction'])->name('CreateTransaction');
        Route::delete('{transactionId}', [TransactionsController::class, 'deleteTransaction'])->whereUuid('transactionId')->name('DeleteTransaction');
    });
});
