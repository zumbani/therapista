<?php

use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FeaturedController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\KnowledgeHubController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\TherapistController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Admin\WebsiteController;
use App\Http\Controllers\Therapist\ArticleController as AuthorController;
use App\Http\Middleware\EnsureStaff;
use Illuminate\Support\Facades\Route;

// Every action also checks its own permission in the controller.
Route::middleware(['auth', 'verified', EnsureStaff::class])->prefix('admin')->name('admin.')->group(function () {
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('dashboard');
        Route::get('reports/{key?}', 'report')->name('reports');
        Route::get('reports/{key}/export', 'export')->name('reports.export');
        Route::get('health', 'health')->middleware('can:manage settings')->name('health');
    });

    Route::controller(TherapistController::class)->prefix('therapists')->name('therapists.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{therapist}', 'show')->whereNumber('therapist')->name('show');
        Route::prefix('{record:id}')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::put('account', 'updateAccount')->name('account');
            Route::post('impersonate', [ImpersonationController::class, 'start'])->name('impersonate');
            Route::post('suspend', 'suspend')->name('suspend');
            Route::post('activate', 'activate')->name('activate');
            Route::post('reset-access', 'resetAccess')->name('reset-access');
            Route::post('revoke-verification', 'revokeVerification')->name('revoke-verification');
            Route::post('subscription', 'subscription')->name('subscription');
            Route::post('overrides', 'addOverride')->name('overrides');
            Route::delete('overrides/{override}', 'removeOverride')->whereNumber('override')->name('overrides.destroy');
        });
    });

    Route::controller(VerificationController::class)->prefix('verifications')->name('verifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{verification}', 'show')->name('show');
        Route::post('{verification}/start', 'start')->name('start');
        Route::post('{verification}/decide', 'decide')->name('decide');
    });

    Route::controller(FeaturedController::class)->prefix('featured')->name('featured.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('{listing}/extend', 'extend')->whereNumber('listing')->name('extend');
        Route::post('{listing}/stop', 'stop')->whereNumber('listing')->name('stop');
    });

    Route::controller(BillingController::class)->group(function () {
        Route::get('subscriptions', 'subscriptions')->name('subscriptions');
        Route::get('plans', 'plans')->name('plans');
        Route::post('plans/{id?}', 'savePlan')->whereNumber('id')->name('plans.save');
        Route::get('payments', 'payments')->name('payments');
        Route::post('payments/{payment}/resolve', 'resolvePayment')->name('payments.resolve');
        Route::post('webhooks/{event}/retry', 'retryWebhook')->name('webhooks.retry');
    });

    Route::controller(OperationsController::class)->group(function () {
        Route::get('bookings', 'bookings')->name('bookings');
        Route::post('bookings/{booking}/cancel', 'cancelBooking')->whereNumber('booking')->name('bookings.cancel');
        Route::get('reviews', 'reviews')->name('reviews');
        Route::post('reviews/{review}', 'moderateReview')->name('reviews.moderate');
        Route::get('support', 'support')->name('support');
        Route::post('support/{message}', 'closeMessage')->name('support.close');
        Route::get('privacy', 'privacy')->name('privacy');
        Route::get('privacy/{request}/export', 'exportPersonalData')->name('privacy.export');
        Route::post('privacy/{request}', 'resolvePrivacy')->name('privacy.resolve');
        Route::get('settings', 'settings')->name('settings');
        Route::put('settings', 'saveSettings')->name('settings.save');
        Route::get('staff', 'staff')->name('staff');
        Route::post('staff', 'saveStaff')->name('staff.save');
        Route::delete('staff/{user}', 'removeStaff')->name('staff.remove');
        Route::get('audit', 'audit')->name('audit');
    });

    Route::controller(WebsiteController::class)->name('website.')->group(function () {
        Route::get('website', 'index')->name('index');
        Route::post('website/versions/{revision}/restore', 'restore')->name('restore');
        Route::get('website/{page}', 'edit')->name('edit');
        Route::put('website/{page}', 'save')->name('save');
        Route::delete('website/{page}/draft', 'discard')->name('discard');
    });

    Route::controller(KnowledgeHubController::class)->prefix('articles')->name('articles.')->group(function () {
        Route::get('placements', 'placements')->name('placements');
        Route::put('placements/{placement}', 'savePlacement')->name('placements.save');
        Route::get('contributors', 'contributors')->name('contributors');
        Route::put('contributors/{record:id}', 'saveContributor')->name('contributors.save');
        Route::get('reports', 'reports')->name('reports');
        Route::post('reports/{report}', 'closeReport')->whereNumber('report')->name('reports.close');
        Route::get('statistics', 'statistics')->name('statistics');
    });

    // Deleted articles stay open to editors, who can bring them back.
    Route::controller(ArticleController::class)->prefix('articles')->name('articles.')->whereNumber('article')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{article}', 'show')->withTrashed()->name('show');
        Route::get('{article}/preview', [AuthorController::class, 'preview'])->name('preview');
        Route::put('{article}', 'update')->name('update');
        Route::delete('{article}', 'destroy')->name('destroy');
        Route::get('{article}/edit', 'edit')->name('edit');
        Route::get('{article}/pictures', 'media')->name('media');
        Route::post('{article}/undelete', 'undelete')->withTrashed()->name('undelete');
        Route::put('{article}/placements', 'place')->name('place');
        Route::post('{article}/{action}', 'act')->name('act');
    });

    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        // Sent as a form because it may carry a file.
        Route::post('{media}', 'update')->name('update');
        Route::delete('{media}', 'destroy')->name('destroy');
    });

    Route::controller(ResourceController::class)->prefix('data/{resource}')->name('resources.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('create', 'create')->name('create');
        Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
        Route::put('{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('{id}/merge', 'merge')->whereNumber('id')->name('merge');
    });
});
