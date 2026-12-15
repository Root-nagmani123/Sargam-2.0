<?php

use Illuminate\Support\Facades\Route;
use Modules\ECM\Http\Controllers\EcmChoiceController;
use Modules\ECM\Http\Controllers\EcmChoiceLinkController;
use Modules\ECM\Http\Controllers\EcmCourseController;
use Modules\ECM\Http\Controllers\EcmIconController;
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

// Choice-link icons (shown on the OT dashboard slide, the OT page and the admin list).
// Only bare upload names (letters, digits, - _ and one extension) are accepted.
Route::get('ecm/icons/{file}', [EcmIconController::class, 'show'])
    ->where('file', '[A-Za-z0-9_-]+\.(png|jpe?g|webp)')
    ->name('ecm.icon');

Route::group(['middleware' => ['web', 'auth'], 'prefix' => 'ecm', 'as' => 'ecm.'], function () {
    Route::redirect('/', '/ecm/ecm-master')->name('index');

    Route::middleware('can:ecm-setup')->group(function () {
        Route::prefix('ecm-master')->as('master.')->controller(EcmMasterController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{ecmMaster}', 'update')->name('update');
        });

        // Admin: the courses the module's course dropdowns offer (none chosen = all active)
        Route::prefix('ecm-course')->as('course.')->controller(EcmCourseController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
        });

        Route::prefix('ecm-limit')->as('limit.')->controller(EcmLimitController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            // ?course=&group_type= : active groups of that type in that course
            Route::get('/groups', 'groups')->name('groups');
            // ?groups[]= : the limits form for one or more groups of one type
            Route::get('/ecms', 'ecms')->name('ecms');
            // groups[] + limits[]: the same limits saved to every selected group
            Route::put('/', 'update')->name('update');
        });

        // Admin: entry links (ecm_choice_links) — slug, group type, Choose Activities link
        Route::prefix('ecm-choice-link')->as('choice-link.')->controller(EcmChoiceLinkController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            // ?slug=&ignore= : is the slug free? (live check in the form)
            Route::get('/slug-check', 'slugCheck')->name('slug-check');
            Route::put('/{choiceLink}', 'update')->whereNumber('choiceLink')->name('update');
        });

        // Admin: students' selections, change ECM
        Route::prefix('ecm-selection')->as('selection.')->controller(EcmSelectionController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            // ?group_type=&course=&choice_link= : cards (students per activity, chosen, pending)
            Route::get('/summary', 'summary')->name('summary');
            // Same filters + ?q= (grid search) + ?cols= : csv | excel | pdf | print
            Route::get('/export/{format}', 'export')->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('export');
            // Students who have not chosen yet, under the same filters
            Route::get('/export-pending/{format}', 'exportPending')->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('export-pending');
            // Change log of one row: ?link=
            Route::get('/students/{student}/courses/{course}/logs', 'logs')
                ->whereNumber(['student', 'course'])->name('logs');
            // Assign Activities to a student with none through a link:
            // ?choice_link=&course= → students; + &student= → activities; POST saves
            Route::get('/assign/students', 'assignStudents')->name('assign.students');
            Route::get('/assign/options', 'assignOptions')->name('assign.options');
            Route::post('/assign', 'assign')->name('assign');
            // One student + course at a time: all of their activities in that course
            Route::get('/students/{student}/courses/{course}/options', 'options')
                ->whereNumber(['student', 'course'])->name('options');
            Route::put('/students/{student}/courses/{course}', 'update')
                ->whereNumber(['student', 'course'])->name('update');
        });
    });
});
