<?php

use Illuminate\Support\Facades\Route;
use Modules\OtsMessMenu\Http\Controllers\FeedbackController;
use Modules\OtsMessMenu\Http\Controllers\MenuController;
use Modules\OtsMessMenu\Http\Controllers\RecipeController;

Route::middleware(['web', 'auth'])->prefix('mess-menu')->name('mess-menu.')->group(function () {
    Route::middleware('can:mess-menu.manage_daily_menus')->group(function () {
        Route::get('/', [MenuController::class, 'index'])->name('index');
        Route::post('/', [MenuController::class, 'store'])->name('store');
        Route::get('/feedback', [FeedbackController::class, 'feedbackListing'])->name('feedback.listing');
        Route::get('/feedback/export/{format}', [FeedbackController::class, 'feedbackExport'])->whereIn('format', ['excel', 'pdf'])->name('feedback.export');
        Route::get('/feedback-average', [FeedbackController::class, 'feedbackAverageReport'])->name('feedback.average');
        Route::get('/feedback-average/export/{format}', [FeedbackController::class, 'feedbackAverageExport'])->whereIn('format', ['excel', 'pdf'])->name('feedback.average.export');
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


    Route::middleware('can:mess-menu.view_daily_menus')->group(function () {
        Route::get('/today', [FeedbackController::class, 'today'])->name('today');
        Route::post('/feedback', [FeedbackController::class, 'storeFeedback'])->name('feedback.store');
    });
    
});
