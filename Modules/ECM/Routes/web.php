<?php

use Illuminate\Support\Facades\Route;
use Modules\ECM\Http\Controllers\EcmChoiceController;
use Modules\ECM\Http\Controllers\EcmLimitController;
use Modules\ECM\Http\Controllers\EcmMasterController;
use Modules\ECM\Http\Controllers\EcmSelectionController;

// Public: /ecm/choose-ecm/{slug} — slug (ecm_choice_links) picks the group type,
// ?user_name= logs the student in on the first hit.
Route::group(['middleware' => ['throttle:30,1'], 'prefix' => 'group-selection', 'as' => 'ecm.'], function () {
    Route::as('choice.')->controller(EcmChoiceController::class)->group(function () {
        Route::get('/{slug}', 'index')->where('slug', '[A-Za-z0-9_-]+')->name('index');
        Route::post('/{slug}', 'store')->where('slug', '[A-Za-z0-9_-]+')->name('store');
    });
});

Route::group(['middleware' => ['web', 'auth'], 'prefix' => 'ecm', 'as' => 'ecm.'], function () {
    Route::redirect('/', '/ecm/ecm-master')->name('index');

    Route::middleware('can:ecm-setup')->group(function () {
        Route::prefix('ecm-master')->as('master.')->controller(EcmMasterController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{ecmMaster}', 'update')->name('update');
        });

        Route::prefix('ecm-limit')->as('limit.')->controller(EcmLimitController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/courses/{course}/groups', 'groups')->whereNumber('course')->name('groups');
            Route::get('/groups/{group}/ecms', 'ecms')->whereNumber('group')->name('ecms');
            Route::put('/groups/{group}', 'update')->whereNumber('group')->name('update');
        });

        // Admin: students' selections, change ECM
        Route::prefix('ecm-selection')->as('selection.')->controller(EcmSelectionController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{selection}/options', 'options')->name('options');
            Route::put('/{selection}', 'update')->name('update');
        });
    });
});
