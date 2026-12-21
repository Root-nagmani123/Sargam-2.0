<?php

use Illuminate\Support\Facades\Route;
use Omr\Http\Controllers\AssetController;
use Omr\Http\Controllers\CandidateController;
use Omr\Http\Controllers\DashboardController;
use Omr\Http\Controllers\ExamController;
use Omr\Http\Controllers\ExportController;
use Omr\Http\Controllers\SheetController;
use Omr\Http\Controllers\SheetDesignController;
use Omr\Http\Controllers\UploadController;

/*
 * COE -> OMR Evaluation. The OMR app's routes (same paths and order), behind Sargam's login and
 * the menu permission coe_omr_evaluation. URLs admin/coe/omr/..., names admin.coe.omr.*.
 */
Route::middleware(['web', 'auth', 'menu.permission:coe_omr_evaluation'])
    ->prefix('admin/coe/omr')->name('admin.coe.omr.')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('exams', ExamController::class);
        Route::get('exams/{exam}/grid', [ExamController::class, 'grid'])->name('exams.grid');
        Route::get('exams/{exam}/omr-sheet', [SheetDesignController::class, 'show'])->name('exams.designer');
        Route::post('exams/{exam}/omr-sheet/key', [SheetDesignController::class, 'saveKey'])->name('exams.designer.key');
        Route::post('exams/{exam}/omr-sheet/preview', [SheetDesignController::class, 'preview'])->name('exams.designer.preview');
        Route::post('exams/{exam}/omr-sheet/design', [SheetDesignController::class, 'saveDesign'])->name('exams.designer.save');
        Route::post('exams/{exam}/omr-sheet/logo', [SheetDesignController::class, 'logo'])->name('exams.designer.logo');
        Route::post('exams/{exam}/omr-sheet/standard', [SheetDesignController::class, 'useStandard'])->name('exams.designer.standard');
        Route::get('exams/{exam}/omr-sheet/print', [SheetDesignController::class, 'print'])->name('exams.designer.print');
        Route::get('exams/{exam}/key-scan', [ExamController::class, 'keyScan'])->name('exams.key-scan');
        Route::post('exams/{exam}/rescore', [ExamController::class, 'rescore'])->name('exams.rescore');
        Route::post('exams/{exam}/adopt-design', [ExamController::class, 'adoptDesign'])->name('exams.adopt-design');

        Route::get('exams/{exam}/candidates', [CandidateController::class, 'index'])->name('exams.candidates');
        Route::post('exams/{exam}/candidates', [CandidateController::class, 'import'])->name('exams.candidates.import');
        Route::delete('exams/{exam}/candidates', [CandidateController::class, 'clear'])->name('exams.candidates.clear');
        Route::post('exams/{exam}/dedupe', [ExamController::class, 'dedupe'])->name('exams.dedupe');
        Route::get('exams/{exam}/upload', [UploadController::class, 'create'])->name('exams.upload');
        Route::post('exams/{exam}/upload/chunk', [UploadController::class, 'chunk'])->name('exams.upload.chunk');
        Route::get('exams/{exam}/status', [SheetController::class, 'status'])->name('exams.status');
        Route::post('exams/{exam}/reprocess-failed', [SheetController::class, 'reprocessFailed'])->name('exams.reprocess-failed');

        Route::get('exams/{exam}/export/results', [ExportController::class, 'summary'])->name('exams.export.summary');
        Route::get('exams/{exam}/export/all', [ExportController::class, 'full'])->name('exams.export.full');

        Route::get('sheets/{sheet}', [SheetController::class, 'show'])->name('sheets.show');
        Route::get('sheets/{sheet}/name-image', [SheetController::class, 'nameImage'])->name('sheets.name-image');
        Route::post('exams/{exam}/reprocess-all', [SheetController::class, 'reprocessAll'])->name('exams.reprocess-all');
        Route::get('sheets/{sheet}/image', [SheetController::class, 'image'])->name('sheets.image');
        Route::put('sheets/{sheet}', [SheetController::class, 'update'])->name('sheets.update');
        Route::post('sheets/{sheet}/reprocess', [SheetController::class, 'reprocess'])->name('sheets.reprocess');
        Route::post('sheets/{sheet}/use-as-key', [SheetController::class, 'useAsKey'])->name('sheets.use-as-key');
        Route::delete('sheets/{sheet}', [SheetController::class, 'destroy'])->name('sheets.destroy');

        // The module's own JS / CSS / images (omr/public), so nothing is copied into Sargam's public/.
        Route::get('asset/{path}', AssetController::class)->where('path', '[A-Za-z0-9_\-./]+')->name('asset');
    });
