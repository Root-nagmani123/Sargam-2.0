<?php

use Illuminate\Support\Facades\Route;
use Modules\FilesDrive\Http\Controllers\DriveCategoryController;

// Every page needs view_files; uploading and managing need their own permission as well
Route::group(['middleware' => ['web', 'auth', 'can:file-drive.view_files'], 'prefix' => 'file-drive', 'as' => 'file-drive.'], function () {
    Route::get('/', fn () => redirect()->route('file-drive.drive-categories.index'))->name('index');
    Route::get('drive-categories', [DriveCategoryController::class, 'index'])->name('drive-categories.index');
    Route::get('drive-categories/{driveCategory}/files', [DriveCategoryController::class, 'viewFiles'])
        ->name('drive-categories.files.index');
    Route::get('drive-categories/{driveCategory}/files/activity', [DriveCategoryController::class, 'viewFileActivity'])
        ->name('drive-categories.files.activity');
    Route::get('drive-categories/{driveCategory}/files/{driveCategoryFile}/view', [DriveCategoryController::class, 'previewFile'])
        ->name('drive-categories.files.view');
    Route::get('drive-categories/{driveCategory}/files/{driveCategoryFile}/download', [DriveCategoryController::class, 'downloadFile'])
        ->name('drive-categories.files.download');

    Route::middleware('can:file-drive.upload_files')->group(function () {
        Route::get('drive-categories/{driveCategory}/files/upload', [DriveCategoryController::class, 'createFiles'])
            ->name('drive-categories.files.create');
        Route::post('drive-categories/{driveCategory}/files/uploads', [DriveCategoryController::class, 'startFileUpload'])
            ->name('drive-categories.files.uploads.start');
        Route::post('drive-categories/{driveCategory}/files/uploads/{uploadSession}/chunks', [DriveCategoryController::class, 'uploadFileChunk'])
            ->name('drive-categories.files.uploads.chunk');
        Route::post('drive-categories/{driveCategory}/files/uploads/{uploadSession}/complete', [DriveCategoryController::class, 'completeFileUpload'])
            ->name('drive-categories.files.uploads.complete');
        Route::delete('drive-categories/{driveCategory}/files/uploads/{uploadSession}', [DriveCategoryController::class, 'cancelFileUpload'])
            ->name('drive-categories.files.uploads.cancel');
    });

    // Deleting files, and adding, editing and deleting categories
    Route::middleware('can:file-drive.manage_files')->group(function () {
        Route::delete('drive-categories/{driveCategory}/files/{driveCategoryFile}', [DriveCategoryController::class, 'destroyFile'])
            ->name('drive-categories.files.destroy');
        Route::delete('drive-categories/{driveCategory}/files', [DriveCategoryController::class, 'destroyFiles'])
            ->name('drive-categories.files.destroy-bulk');
        Route::resource('drive-categories', DriveCategoryController::class)
            ->only(['store', 'update', 'destroy'])
            ->parameters(['drive-categories' => 'driveCategory']);
    });
});
