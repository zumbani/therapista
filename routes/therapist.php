<?php

use App\Http\Controllers\Therapist\ArticleController;
use App\Http\Controllers\Therapist\BookingController;
use App\Http\Controllers\Therapist\CalendarController;
use App\Http\Controllers\Therapist\CommunityController;
use App\Http\Controllers\Therapist\DashboardController;
use App\Http\Controllers\Therapist\EnquiryController;
use App\Http\Controllers\Therapist\SetupController;
use App\Http\Controllers\Therapist\SubscriptionController;
use App\Http\Controllers\Therapist\VerificationController;
use App\Http\Middleware\EnsureTherapist;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureTherapist::class])->prefix('practice')->name('therapist.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('analytics', [DashboardController::class, 'analytics'])->name('analytics');

    Route::controller(SetupController::class)->prefix('setup')->group(function () {
        Route::put('classification', 'saveClassification')->name('setup.classification');
        Route::post('registrations/{id?}', 'saveRegistration')->whereNumber('id')->name('setup.registrations');
        Route::delete('registrations/{id}', 'deleteRegistration')->whereNumber('id');
        Route::post('qualifications/{id?}', 'saveQualification')->whereNumber('id')->name('setup.qualifications');
        Route::delete('qualifications/{id}', 'deleteQualification')->whereNumber('id');
        Route::post('memberships/{id?}', 'saveMembership')->whereNumber('id')->name('setup.memberships');
        Route::delete('memberships/{id}', 'deleteMembership')->whereNumber('id');
        Route::put('experience', 'saveExperience')->name('setup.experience');
        Route::put('specialisations', 'saveSpecialisations')->name('setup.specialisations');
        Route::post('locations/{id?}', 'saveLocation')->whereNumber('id')->name('setup.locations');
        Route::delete('locations/{id}', 'deleteLocation')->whereNumber('id');
        Route::post('services/{id?}', 'saveService')->whereNumber('id')->name('setup.services');
        Route::delete('services/{id}', 'deleteService')->whereNumber('id');
        Route::put('medical-aid', 'saveMedicalAid')->name('setup.medical-aid');
        Route::put('profile', 'saveProfile')->name('setup.profile');
        Route::post('photo', 'savePhoto')->name('setup.photo');
        Route::delete('photo/{kind}', 'deletePhoto')->whereIn('kind', ['photo', 'cover']);
        Route::post('submit', 'submit')->name('setup.submit');
        Route::get('{step}', 'show')->name('setup');
    });

    Route::controller(SubscriptionController::class)->prefix('subscription')->group(function () {
        Route::get('/', 'show')->name('subscription');
        Route::post('/', 'store')->name('subscription.store');
        Route::put('/', 'change')->name('subscription.change');
        Route::post('pay', 'pay')->name('subscription.pay');
        Route::get('checkout/{reference}', 'checkout')->whereUuid('reference')->name('subscription.checkout');
        Route::get('return', 'returned')->name('subscription.return');
        Route::get('cancelled', 'cancelled')->name('subscription.cancelled');
        Route::post('cancel', 'cancel')->name('subscription.cancel');
        Route::post('resume', 'resume')->name('subscription.resume');
        Route::post('keep-plan', 'keepPlan')->name('subscription.keep-plan');
    });

    Route::controller(VerificationController::class)->prefix('verification')->group(function () {
        Route::get('/', 'show')->name('verification');
        Route::post('documents', 'upload')->middleware('throttle:30,1')->name('verification.upload');
        Route::delete('documents/{document:uuid}', 'destroy')->name('verification.destroy');
        Route::post('submit', 'submit')->name('verification.submit');
    });

    Route::controller(EnquiryController::class)->prefix('enquiries')->name('enquiries.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{enquiry}', 'show')->name('show');
        Route::patch('{enquiry}', 'update')->name('update');
        Route::post('{enquiry}/replies', 'reply')->middleware('throttle:30,1')->name('reply');
        Route::post('{enquiry}/not-spam', 'notSpam')->name('not-spam');
        Route::post('{enquiry}/notes', 'addNote')->name('notes.store');
        Route::delete('{enquiry}/notes/{note}', 'deleteNote')->whereNumber('note')->name('notes.destroy');
    });

    Route::controller(BookingController::class)->prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{booking}', 'show')->name('show');
        Route::post('{booking}', 'act')->name('act');
    });

    Route::controller(CalendarController::class)->prefix('calendar')->group(function () {
        Route::get('/', 'show')->name('calendar');
        Route::put('settings', 'saveSettings')->name('calendar.settings');
        Route::put('hours', 'saveHours')->name('calendar.hours');
        Route::post('exceptions', 'addException')->name('calendar.exceptions');
        Route::put('days', 'saveDays')->name('calendar.days');
        Route::put('slots', 'saveSlots')->name('calendar.slots');
        Route::post('google', 'connectGoogle')->name('google.connect');
        Route::get('google/callback', 'googleCallback')->name('google.callback');
        Route::delete('google', 'disconnectGoogle')->name('google.disconnect');
    });

    Route::controller(ArticleController::class)->prefix('articles')->group(function () {
        Route::get('/', 'index')->name('articles');
        Route::post('/', 'store')->name('articles.store');
        Route::get('statistics', 'analytics')->name('articles.analytics');
        Route::get('pictures', 'media')->name('articles.media');
        Route::post('pictures', 'addMedia')->middleware('throttle:60,1')->name('articles.media.store');
        Route::put('pictures/{media}', 'updateMedia')->whereNumber('media')->name('articles.media.update');
        Route::delete('pictures/{media}', 'deleteMedia')->whereNumber('media');

        Route::prefix('{article}')->whereNumber('article')->group(function () {
            Route::get('/', 'edit')->name('articles.edit');
            Route::put('/', 'update')->middleware('throttle:120,1')->name('articles.update');
            Route::delete('/', 'destroy')->name('articles.destroy');
            Route::get('preview', 'preview')->name('articles.preview');
            Route::post('submit', 'submit')->name('articles.submit');
            Route::post('duplicate', 'duplicate')->name('articles.duplicate');
            Route::post('discard', 'discard')->name('articles.discard');
            Route::post('archive', 'archive')->name('articles.archive');
            Route::post('restore', 'restore')->name('articles.restore');
            Route::post('versions/{revision}', 'restoreVersion')->whereNumber('revision')->withoutScopedBindings()->name('articles.versions.restore');
        });
    });

    Route::controller(CommunityController::class)->group(function () {
        Route::get('reviews', 'reviews')->name('reviews');
        Route::post('reviews/{review}/respond', 'respond')->whereNumber('review')->name('reviews.respond');
        Route::post('reviews/{review}/dispute', 'dispute')->whereNumber('review')->name('reviews.dispute');
        Route::get('waiting-list', 'waitingList')->name('waiting-list');
        Route::post('waiting-list/{id}/notify', 'notifyWaiting')->whereNumber('id')->name('waiting-list.notify');
        Route::delete('waiting-list/{id}', 'removeWaiting')->whereNumber('id');
    });
});

// Staff open invoices too, so the policy decides rather than the practice area.
Route::get('invoices/{invoice}', [SubscriptionController::class, 'invoice'])->middleware(['auth', 'verified'])->name('invoices.show');
