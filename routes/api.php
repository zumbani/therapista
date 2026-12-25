<?php

use App\Http\Controllers\Api\DirectoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware('throttle:60,1')->controller(DirectoryController::class)->group(function () {
    Route::get('therapists', 'therapists')->name('therapists.index');
    Route::get('therapists/{slug}', 'therapist')->name('therapists.show');
    Route::get('locations', 'locations')->name('locations');
    Route::get('{list}', 'options')->whereIn('list', ['specialisations', 'disciplines', 'languages', 'client-groups', 'provinces', 'medical-schemes'])->name('options');
});
