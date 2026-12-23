<?php

use Illuminate\Support\Facades\Route;
use Modules\FilesDrive\Http\Controllers\DriveCategoryController;

Route::group(['middleware' => ['web', 'auth'], 'prefix' => 'file-drive', 'as' => 'file-drive.'], function () {
    Route::get('/', fn () => redirect()->route('file-drive.drive-categories.index'))->name('index');
    Route::get('drive-categories/{driveCategory}/files', [DriveCategoryController::class, 'viewFiles'])
        ->name('drive-categories.files.index');
    Route::get('drive-categories/{driveCategory}/files/activity', [DriveCategoryController::class, 'viewFileActivity'])
        ->name('drive-categories.files.activity');
    Route::get('drive-categories/{driveCategory}/files/upload', [DriveCategoryController::class, 'createFiles'])
        ->name('drive-categories.files.create');
    Route::get('drive-categories/{driveCategory}/files/{driveCategoryFile}/view', [DriveCategoryController::class, 'previewFile'])
        ->name('drive-categories.files.view');
    Route::get('drive-categories/{driveCategory}/files/{driveCategoryFile}/download', [DriveCategoryController::class, 'downloadFile'])
        ->name('drive-categories.files.download');
    Route::delete('drive-categories/{driveCategory}/files/{driveCategoryFile}', [DriveCategoryController::class, 'destroyFile'])
        ->name('drive-categories.files.destroy');
    Route::delete('drive-categories/{driveCategory}/files', [DriveCategoryController::class, 'destroyFiles'])
        ->name('drive-categories.files.destroy-bulk');
    Route::post('drive-categories/{driveCategory}/files/uploads', [DriveCategoryController::class, 'startFileUpload'])
        ->name('drive-categories.files.uploads.start');
    Route::post('drive-categories/{driveCategory}/files/uploads/{uploadSession}/chunks', [DriveCategoryController::class, 'uploadFileChunk'])
        ->name('drive-categories.files.uploads.chunk');
    Route::post('drive-categories/{driveCategory}/files/uploads/{uploadSession}/complete', [DriveCategoryController::class, 'completeFileUpload'])
        ->name('drive-categories.files.uploads.complete');
    Route::delete('drive-categories/{driveCategory}/files/uploads/{uploadSession}', [DriveCategoryController::class, 'cancelFileUpload'])
        ->name('drive-categories.files.uploads.cancel');
    Route::resource('drive-categories', DriveCategoryController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['drive-categories' => 'driveCategory']);
});

