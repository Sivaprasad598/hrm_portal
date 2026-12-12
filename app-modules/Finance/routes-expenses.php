<?php

use AppModules\Finance\Http\Controllers\ExpenseController;
use Illuminate\Support\Facades\Route;

// Finance -> Expenses and My Space -> My Expense Claims (ExpenseController). Own route names (finance.*): the old
// Worksuite names (expenses.*) would switch on project tabs whose code is not in this module.
Route::middleware(['web', 'auth'])->prefix('account/finance')->name('finance.')->group(function () {
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');

    Route::get('expenses/categories', [ExpenseController::class, 'categories'])->name('expenses.categories');
    Route::post('expenses/categories', [ExpenseController::class, 'saveCategory'])->name('expenses.categories.save');
    Route::delete('expenses/categories/{id}', [ExpenseController::class, 'deleteCategory'])->whereNumber('id')->name('expenses.categories.delete');

    Route::get('expenses/recurring', [ExpenseController::class, 'recurring'])->name('expenses.recurring');
    Route::get('expenses/recurring/create', [ExpenseController::class, 'createRecurring'])->name('expenses.recurring.create');
    Route::post('expenses/recurring', [ExpenseController::class, 'saveRecurring'])->name('expenses.recurring.store');
    Route::get('expenses/recurring/{id}/edit', [ExpenseController::class, 'editRecurring'])->whereNumber('id')->name('expenses.recurring.edit');
    Route::post('expenses/recurring/{id}', [ExpenseController::class, 'saveRecurring'])->whereNumber('id')->name('expenses.recurring.update');
    Route::post('expenses/recurring/{id}/toggle', [ExpenseController::class, 'toggleRecurring'])->whereNumber('id')->name('expenses.recurring.toggle');
    Route::delete('expenses/recurring/{id}', [ExpenseController::class, 'deleteRecurring'])->whereNumber('id')->name('expenses.recurring.delete');

    Route::get('expenses/{id}', [ExpenseController::class, 'show'])->whereNumber('id')->name('expenses.show');
    Route::get('expenses/{id}/edit', [ExpenseController::class, 'edit'])->whereNumber('id')->name('expenses.edit');
    Route::post('expenses/{id}', [ExpenseController::class, 'update'])->whereNumber('id')->name('expenses.update');
    Route::post('expenses/{id}/approve', [ExpenseController::class, 'approve'])->whereNumber('id')->name('expenses.approve');
    Route::post('expenses/{id}/reject', [ExpenseController::class, 'reject'])->whereNumber('id')->name('expenses.reject');
    Route::post('expenses/{id}/pay', [ExpenseController::class, 'pay'])->whereNumber('id')->name('expenses.pay');
    Route::delete('expenses/{id}', [ExpenseController::class, 'destroy'])->whereNumber('id')->name('expenses.destroy');
    Route::get('expenses/{id}/bill', [ExpenseController::class, 'bill'])->whereNumber('id')->name('expenses.bill');

    Route::get('claims', [ExpenseController::class, 'mine'])->name('claims.mine');
});
