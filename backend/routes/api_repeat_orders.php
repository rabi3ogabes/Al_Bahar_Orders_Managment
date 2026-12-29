<?php

use App\Http\Controllers\Api\V1\Engagement\RepeatOrderController;
use App\Http\Controllers\Api\V1\Engagement\RunningLowController;
use Illuminate\Support\Facades\Route;

/*
| Repeat orders («طلب متكرر») and "Running low?" reminders («قرب يخلص؟»): docs/api/REPEAT_ORDERS.md and docs/api/RUNNING_LOW.md.
| Loaded inside the api/v1 group (name prefix api.v1.). Config is public; the rest is the signed-in customer's own. Both answer 404 while
| switched off in Settings.
*/

Route::get('repeat-orders/config', [RepeatOrderController::class, 'config'])->middleware('throttle:60,1')->name('repeat-orders.config');
Route::get('running-low/config', [RunningLowController::class, 'config'])->middleware('throttle:60,1')->name('running-low.config');

Route::middleware(['auth:sanctum', 'customer'])->group(function () {
    Route::controller(RepeatOrderController::class)->group(function () {
        Route::get('me/repeat-orders', 'index')->name('me.repeat-orders.index');
        Route::get('me/repeat-orders/draft', 'draft')->middleware('throttle:60,1')->name('me.repeat-orders.draft');
        Route::post('me/repeat-orders/preview', 'preview')->middleware('throttle:60,1')->name('me.repeat-orders.preview');
        Route::post('me/repeat-orders', 'store')->middleware('throttle:20,1')->name('me.repeat-orders.store');
        Route::get('me/repeat-orders/{id}', 'show')->whereUuid('id')->name('me.repeat-orders.show');
        Route::patch('me/repeat-orders/{id}', 'update')->whereUuid('id')->middleware('throttle:30,1')->name('me.repeat-orders.update');
        Route::post('me/repeat-orders/{id}/skip', 'skip')->whereUuid('id')->middleware('throttle:30,1')->name('me.repeat-orders.skip');
        Route::post('me/repeat-orders/{id}/pause', 'pause')->whereUuid('id')->middleware('throttle:30,1')->name('me.repeat-orders.pause');
        Route::post('me/repeat-orders/{id}/resume', 'resume')->whereUuid('id')->middleware('throttle:30,1')->name('me.repeat-orders.resume');
        Route::post('me/repeat-orders/{id}/cancel', 'cancel')->whereUuid('id')->middleware('throttle:30,1')->name('me.repeat-orders.cancel');
    });
    Route::controller(RunningLowController::class)->group(function () {
        Route::get('me/running-low', 'index')->name('me.running-low.index');
        Route::post('me/running-low/reorder', 'reorder')->middleware('throttle:30,1')->name('me.running-low.reorder');
        Route::post('me/running-low/opened', 'opened')->middleware('throttle:60,1')->name('me.running-low.opened');
        Route::get('me/running-low/preferences', 'preferences')->name('me.running-low.preferences');
        Route::put('me/running-low/preferences', 'updatePreferences')->middleware('throttle:30,1')->name('me.running-low.preferences.update');
        Route::post('me/running-low/mutes', 'mute')->middleware('throttle:30,1')->name('me.running-low.mutes.store');
        Route::delete('me/running-low/mutes/{productId}', 'unmute')->whereUuid('productId')->middleware('throttle:30,1')->name('me.running-low.mutes.destroy');
    });
});
