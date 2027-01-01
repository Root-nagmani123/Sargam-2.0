<?php

use Illuminate\Support\Facades\Route;
use Modules\OtsMessMenu\Http\Controllers\FeedbackController;
use Modules\OtsMessMenu\Http\Controllers\MenuController;
use Modules\OtsMessMenu\Http\Controllers\RecipeController;
use Modules\OtsMessMenu\Http\Controllers\RecipeReportController;

Route::middleware(['web', 'auth'])->prefix('mess-menu')->name('mess-menu.')->group(function () {
    Route::middleware('can:mess-menu.manage_daily_menus')->group(function () {
        Route::get('/', [MenuController::class, 'index'])->name('index');
        Route::post('/', [MenuController::class, 'store'])->name('store');
        Route::get('/list', [MenuController::class, 'listing'])->name('listing');
        Route::get('/list/{menuId}/copy', [MenuController::class, 'copy'])->whereNumber('menuId')->name('copy');
        Route::get('/list/{menuId}/edit', [MenuController::class, 'edit'])->whereNumber('menuId')->name('edit');
        Route::put('/list/{menuId}', [MenuController::class, 'update'])->whereNumber('menuId')->name('update');
        Route::delete('/list/{menuId}', [MenuController::class, 'destroy'])->whereNumber('menuId')->name('destroy');
        Route::get('/export/{format}', [MenuController::class, 'export'])->whereIn('format', ['excel', 'pdf'])->name('export');
        Route::get('/restaurant-pdf', [MenuController::class, 'restaurantPdf'])->name('restaurant-pdf');
        Route::get('/recipes', [RecipeController::class, 'recipeSuggestions'])->name('recipes.suggestions');
        Route::get('/recipe-master', [RecipeController::class, 'recipeMaster'])->name('recipes.index');
        Route::post('/recipe-master', [RecipeController::class, 'storeRecipe'])->name('recipes.store');
    });

    // Feedback reports and their exports; separate from managing menus
    Route::middleware('can:mess-menu.view_feedback')->group(function () {
        Route::get('/feedback', [FeedbackController::class, 'feedbackListing'])->name('feedback.listing');
        Route::get('/feedback/export/{format}', [FeedbackController::class, 'feedbackExport'])->whereIn('format', ['excel', 'pdf'])->name('feedback.export');
        Route::get('/feedback-average', [FeedbackController::class, 'feedbackAverageReport'])->name('feedback.average');
        Route::get('/feedback-average/export/{format}', [FeedbackController::class, 'feedbackAverageExport'])->whereIn('format', ['excel', 'pdf'])->name('feedback.average.export');
    });

    // How many times each recipe was cooked for a course
    Route::middleware('can:mess-menu.view_recipe_report')->group(function () {
        Route::get('/recipe-report', [RecipeReportController::class, 'index'])->name('recipe-report');
        Route::get('/recipe-report/export/{format}', [RecipeReportController::class, 'export'])->whereIn('format', ['excel', 'pdf'])->name('recipe-report.export');
    });

    // Every course's menu for today, read only; no course mapping needed
    Route::get('/today/all', [MenuController::class, 'todayAll'])->middleware('can:mess-menu.view_all_daily_menus')->name('today.all');

    Route::middleware('can:mess-menu.view_daily_menus')->group(function () {
        Route::get('/today', [FeedbackController::class, 'today'])->name('today');
        Route::post('/feedback', [FeedbackController::class, 'storeFeedback'])->name('feedback.store');
    });
    
});
