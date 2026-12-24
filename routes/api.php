<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Api\CalendarFeedController;
use App\Http\Controllers\Api\KnowledgeFeedController;
use App\Http\Middleware\EnsureKnowledgeFeedKey;


Route::name('api.')->group(function() {
    
    Route::get('get-building', [ApiController::class, 'getBuilding'])->name('get.buildings');

    // ज्ञानकोश (Gyankosh) pull feed — see App\Http\Controllers\Api\KnowledgeFeedController.
    Route::middleware(EnsureKnowledgeFeedKey::class)
        ->prefix('gyankosh')
        ->name('gyankosh.')
        ->group(function () {
            Route::get('published-notices', [KnowledgeFeedController::class, 'index'])
                ->name('published-notices');
            Route::get('expired-notices', [KnowledgeFeedController::class, 'expired'])
                ->name('expired-notices');
        });
});

// My Timetable subscription feed, fetched by Google Calendar's servers (no login;
// the token is the credential). Google fetches thousands of feeds from a few
// addresses, so the per-address api throttle is replaced by per-token limits
// inside the controller.
Route::get('calendar-feed/{token}.ics', [CalendarFeedController::class, 'show'])
    ->where('token', '[a-f0-9]{40}')
    ->withoutMiddleware('throttle:api')
    ->name('gcal.feed');