<?php

use Illuminate\Support\Facades\Route;
use Modules\LibraryAcquisition\Http\Controllers\LibraryAcquisitionController;

Route::group(['middleware' => ['web', 'auth'], 'prefix' => 'library-acquisition', 'as' => 'library-acquisition.'], function () {
    Route::middleware('can:library.my_requests')->group(function () {
        Route::get('/', [LibraryAcquisitionController::class, 'index'])->name('index');
        Route::post('/requests', [LibraryAcquisitionController::class, 'store'])->name('requests.store');
        Route::get('/requests/{acquisition}', [LibraryAcquisitionController::class, 'show'])->name('requests.show');
        Route::put('/requests/{acquisition}', [LibraryAcquisitionController::class, 'update'])->name('requests.update');
        Route::delete('/requests/{acquisition}', [LibraryAcquisitionController::class, 'destroy'])->name('requests.destroy');
    });

    Route::middleware('can:library.manage_requests')->group(function () {
        Route::get('/manage', [LibraryAcquisitionController::class, 'manage'])->name('manage');
        Route::get('/manage/{acquisition}/details', [LibraryAcquisitionController::class, 'showForLibrarian'])->name('manage.details');
        Route::put('/manage/{acquisition}/status', [LibraryAcquisitionController::class, 'updateStatus'])->name('manage.status');
    });
});