<?php

use App\Http\Controllers\Client\AccountController;
use App\Http\Controllers\Client\EnquiryController;
use App\Http\Controllers\Marketplace\BookingController;
use App\Http\Controllers\Marketplace\ContentController;
use App\Http\Controllers\Marketplace\DirectoryController;
use App\Http\Controllers\Marketplace\DiscoveryController;
use App\Http\Controllers\Marketplace\HomeController;
use App\Http\Controllers\Marketplace\KnowledgeHubController;
use App\Http\Controllers\Marketplace\SearchController;
use App\Http\Controllers\Marketplace\SitemapController;
use App\Http\Controllers\Marketplace\TherapistController;
use App\Http\Controllers\PayFastWebhookController;
use App\Http\Controllers\Therapist\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Search and the pages built on it ---------------------------------------------
Route::controller(SearchController::class)->group(function () {
    Route::get('therapists', 'index')->name('therapists.index');
    Route::get('specialisations/{category:slug}/{city:slug?}', 'specialisation')->withoutScopedBindings()->name('specialisations.show');
    Route::get('professionals/{discipline:slug}/{city:slug?}', 'discipline')->withoutScopedBindings()->name('disciplines.show');
    Route::get('locations/{province:slug}/{city:slug?}/{suburb:slug?}', 'location')->withoutScopedBindings()->name('locations.show');
    Route::get('medical-aid/{scheme:slug}', 'scheme')->name('medical-aid.show');
    Route::get('online-therapy', 'online')->name('online');
    Route::get('face-to-face-therapy/{city:slug?}', 'inPerson')->name('in-person');
    Route::get('suggest/locations', 'suggestLocations')->middleware('throttle:120,1')->name('suggest.locations');
});

Route::controller(DirectoryController::class)->group(function () {
    Route::get('specialisations', 'specialisations')->name('specialisations.index');
    Route::get('medical-aid', 'medicalAid')->name('medical-aid.index');
    Route::get('join', 'join')->name('join');
});

// Profiles, enquiries and bookings ----------------------------------------------
Route::controller(TherapistController::class)->prefix('therapists/{therapist}')->group(function () {
    Route::get('/', 'show')->name('therapists.show');
    Route::post('contact', 'contact')->middleware('throttle:20,1')->name('therapists.contact');
    Route::post('enquiries', 'enquire')->middleware('throttle:enquiries')->name('therapists.enquire');
    Route::post('waiting-list', 'joinWaitingList')->middleware('throttle:enquiries')->name('therapists.waiting-list');
});

Route::controller(BookingController::class)->group(function () {
    Route::get('therapists/{therapist}/book', 'create')->name('therapists.book');
    Route::post('therapists/{therapist}/book', 'store')->middleware('throttle:bookings')->name('therapists.book.store');
    Route::get('therapists/{therapist}/availability', 'availability')->middleware('throttle:60,1')->name('therapists.availability');
    Route::get('bookings/{booking}/manage', 'manage')->name('bookings.manage');
    Route::get('bookings/{booking}/availability', 'rescheduleOptions')->middleware('throttle:60,1')->name('bookings.availability');
    Route::post('bookings/{booking}/cancel', 'cancel')->middleware('throttle:10,1')->name('bookings.cancel');
    Route::post('bookings/{booking}/reschedule', 'reschedule')->middleware('throttle:10,1')->name('bookings.reschedule');
    Route::post('bookings/{booking}/review', 'review')->middleware('throttle:10,1')->name('bookings.review');
});

// Discovery ---------------------------------------------------------------------
Route::controller(DiscoveryController::class)->group(function () {
    Route::get('compare', 'compare')->name('compare');
    Route::get('find-your-match', 'match')->name('match');
    Route::get('recently-viewed', 'recent')->name('recent');
    Route::delete('recently-viewed', 'clearRecent')->name('recent.clear');
    Route::post('reviews/{review}/report', 'reportReview')->middleware('throttle:5,1')->name('reviews.report');
});

// Knowledge Hub -----------------------------------------------------------------
Route::controller(KnowledgeHubController::class)->group(function () {
    Route::get('contribute', 'contribute')->name('contribute');
    Route::prefix('articles')->name('articles.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('search', 'search')->name('search');
        Route::get('authors/{therapist}', 'author')->name('author');
        Route::post('{article}/events', 'event')->whereNumber('article')->middleware('throttle:120,1')->name('event');
        Route::post('{article}/save', 'bookmark')->whereNumber('article')->middleware(['auth', 'verified', 'throttle:60,1'])->name('bookmark');
        Route::post('{article}/report', 'report')->whereNumber('article')->middleware('throttle:5,1')->name('report');
        // One kind of address for categories and articles.
        Route::get('{slug}', 'show')->where('slug', '[a-z0-9\-]+')->name('show');
    });
});

// Content -----------------------------------------------------------------------
Route::controller(ContentController::class)->group(function () {
    Route::get('resources', 'resources')->name('resources.index');
    Route::get('resources/{post:slug}', 'article')->missing(ContentController::redirectOr404(...))->name('resources.show');
    Route::get('contact', 'contact')->name('contact');
    Route::post('contact', 'sendContact')->middleware('throttle:enquiries')->name('contact.send');
    Route::get('privacy-requests', 'privacyRequest')->name('privacy-requests');
    Route::post('privacy-requests', 'sendPrivacyRequest')->middleware('throttle:enquiries')->name('privacy-requests.send');
    Route::post('newsletter', 'subscribe')->middleware('throttle:enquiries')->name('newsletter.subscribe');
    Route::get('newsletter/{subscriber}/confirm', 'confirmSubscription')->middleware('signed')->name('newsletter.confirm');
    Route::get('newsletter/{subscriber}/unsubscribe', 'unsubscribe')->middleware('signed')->name('newsletter.unsubscribe');
});

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::post('webhooks/payfast', PayFastWebhookController::class)->name('webhooks.payfast');

// The link in an email to a client without an account.
Route::get('enquiries/{enquiry}', [EnquiryController::class, 'guest'])->name('enquiries.guest');
Route::post('enquiries/{enquiry}/replies', [EnquiryController::class, 'guestReply'])->middleware('throttle:10,1')->name('enquiries.guest.reply');

// Clients -----------------------------------------------------------------------
Route::middleware(['auth', 'verified'])->controller(AccountController::class)->group(function () {
    Route::get('dashboard', 'redirect')->name('dashboard');
    Route::get('account', 'index')->name('client.dashboard');
    Route::get('account/appointments', 'appointments')->name('client.appointments');
    Route::get('account/articles', 'articles')->name('client.articles');
    Route::get('account/favourites', 'favourites')->name('client.favourites');
    Route::post('therapists/{therapist}/favourite', 'toggleFavourite')->name('therapists.favourite');
    Route::get('documents/{document:uuid}', [VerificationController::class, 'download'])->name('documents.show');
});

Route::middleware(['auth', 'verified'])->prefix('account/enquiries')->controller(EnquiryController::class)->group(function () {
    Route::get('/', 'index')->name('client.enquiries');
    Route::get('{enquiry}', 'show')->name('client.enquiries.show');
    Route::patch('{enquiry}', 'update')->name('client.enquiries.update');
    Route::post('{enquiry}/replies', 'reply')->middleware('throttle:10,1')->name('client.enquiries.reply');
});

require __DIR__.'/therapist.php';
require __DIR__.'/admin.php';
require __DIR__.'/settings.php';

// Must stay last: any other single-word address is an editable page or a redirect.
Route::get('{slug}', [ContentController::class, 'page'])->where('slug', '[a-z0-9\-\/]+')->name('page');
