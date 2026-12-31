<?php

use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\CampaignUnsubscribeController;
use App\Http\Controllers\EmailCampaignController;
use App\Http\Controllers\EmailWebhookController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\JewishCalendarController;
use App\Http\Controllers\LobbyDisplayController;
use App\Http\Controllers\PublicCalendarController;
use App\Http\Controllers\Fundraising\GiveController;
use App\Http\Controllers\Fundraising\UnsubscribeController;
use App\Http\Controllers\PublicPhotoAlbumController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ScheduleUnsubscribeController;
use App\Http\Controllers\TwilioWebhookController;
use App\Services\EmailDelivery\DeliverySettings;
use Illuminate\Support\Facades\Route;

// Home page: the website home page chosen in Settings, or the welcome screen
Route::get('/', [PublicSiteController::class, 'home'])->name('home');

// Public website: published HTML Publisher pages at /{slug} (or /{prefix}/{slug}).
// A fallback route runs only when no other route matched, so it never shadows the app.
// Bank (ACH) settlement reports from Stripe (App\\Services\\Payments).
Route::post('webhooks/stripe', \App\Http\Controllers\StripeWebhookController::class)->middleware('throttle:120,1')->name('webhooks.stripe');

// Texts from members (STOP, START) and delivery reports from Twilio (App\Services\Sms). Not throttled: a big send brings
// a burst of reports from a few addresses, and Twilio doesn't repeat a refused one. No session: each would store a new one.
Route::withoutMiddleware('web')->prefix('webhooks/twilio')->group(function () {
    Route::post('incoming', [TwilioWebhookController::class, 'incoming'])->name('webhooks.twilio.incoming');
    Route::post('status/{id}', [TwilioWebhookController::class, 'status'])->whereNumber('id')->name('webhooks.twilio.status');
});

// Delivery reports from the mail provider (App\Services\EmailDelivery). Not throttled and no session, for the same reasons.
Route::post('webhooks/email/{provider}', EmailWebhookController::class)->withoutMiddleware('web')
    ->whereIn('provider', array_keys(DeliverySettings::PROVIDERS))->name('webhooks.email');

Route::fallback([PublicSiteController::class, 'show'])->name('website.page');

// Public campaign routes (no auth required)
Route::get('campaigns/confirm/{token}', [EmailCampaignController::class, 'confirm'])->name('campaigns.confirm');

// Unsubscribe link in campaign emails (the token is the encrypted campaign and member; exempt from CSRF in bootstrap/app.php)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('campaigns/unsubscribe/{token}', [CampaignUnsubscribeController::class, 'show'])->name('campaigns.unsubscribe.show');
    Route::post('campaigns/unsubscribe/{token}', [CampaignUnsubscribeController::class, 'unsubscribe'])->name('campaigns.unsubscribe.store');
    Route::post('campaigns/unsubscribe/{token}/resubscribe', [CampaignUnsubscribeController::class, 'resubscribe'])->name('campaigns.unsubscribe.resubscribe');
    // Links in emails sent before tokens used guessable ids; they now explain how to unsubscribe.
    Route::get('campaigns/{campaign}/unsubscribe/{member}', [CampaignUnsubscribeController::class, 'legacy'])
        ->whereNumber(['campaign', 'member'])->name('campaigns.unsubscribe.legacy');
});

// Public form submission (no auth required)
Route::post('forms/{form}/submit', [FormController::class, 'submit'])->name('forms.submit');

// Public giving page for a fundraising campaign, and its embeddable progress widget
Route::get('give/{slug}', [GiveController::class, 'show'])->name('give.show');
Route::post('give/{slug}', [GiveController::class, 'store'])->middleware('throttle:10,1')->name('give.store');
Route::post('give/{slug}/bank-intent', [GiveController::class, 'bankIntent'])->middleware('throttle:10,1')->name('give.bank-intent');
Route::get('give/{slug}/widget', [GiveController::class, 'widget'])->name('give.widget');

// Public calendar, embeddable widget, iCal feeds, event pages and guest registration.
// Everything sits under /calendar, so the public website gives up only that one page address.
Route::prefix('calendar')->name('public-calendar.')->group(function () {
    Route::get('/', [PublicCalendarController::class, 'index'])->name('index');
    Route::get('widget', [PublicCalendarController::class, 'widget'])->name('widget');
    Route::get('zmanim', [JewishCalendarController::class, 'widget'])->name('zmanim-widget');
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('feeds/member/{token}.ics', [CalendarFeedController::class, 'member'])->where('token', '[A-Za-z0-9]+')->name('member-feed');
        Route::get('feeds/{slug}.ics', [CalendarFeedController::class, 'calendar'])->where('slug', '[A-Za-z0-9_-]+')->name('feed');
    });
    Route::get('events/{event}', [PublicCalendarController::class, 'show'])->whereNumber('event')->name('event');
    Route::get('events/{event}/ics', [PublicCalendarController::class, 'eventIcs'])->whereNumber('event')->name('event-ics');
    Route::post('events/{event}/register', [PublicCalendarController::class, 'register'])->whereNumber('event')->middleware('throttle:10,1')->name('register');
});

// The lobby screen (App\Services\LobbyDisplay). No session: a TV that drops cookies would store a new one at every update.
Route::withoutMiddleware('web')->middleware('throttle:120,1')->prefix('tv/{token}')->name('lobby-display.')->group(function () {
    Route::get('/', [LobbyDisplayController::class, 'show'])->name('show');
    Route::get('content', [LobbyDisplayController::class, 'content'])->name('content');
});

// Photo albums, the embeddable album, and members-only photo files (App\Services\PhotoAlbums checks who can see each).
Route::prefix('photo-albums')->name('photo-albums.')->group(function () {
    Route::get('/', [PublicPhotoAlbumController::class, 'index'])->name('index');
    Route::get('files/{photo}/{size}', [PublicPhotoAlbumController::class, 'file'])->whereNumber('photo')->whereIn('size', ['thumb', 'full'])->name('file');
    Route::get('{slug}', [PublicPhotoAlbumController::class, 'show'])->name('show');
    Route::get('{slug}/widget', [PublicPhotoAlbumController::class, 'widget'])->name('widget');
});

// Unsubscribe link in fundraising appeal emails (the token is the encrypted address; exempt from CSRF in bootstrap/app.php)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('fundraising/unsubscribe/{token}', [UnsubscribeController::class, 'show'])->name('fundraising.unsubscribe');
    Route::post('fundraising/unsubscribe/{token}', [UnsubscribeController::class, 'unsubscribe'])->name('fundraising.unsubscribe.store');
    Route::post('fundraising/unsubscribe/{token}/resubscribe', [UnsubscribeController::class, 'resubscribe'])->name('fundraising.unsubscribe.resubscribe');
});

// Unsubscribe link in weekly service schedule emails (the token is the encrypted address; exempt from CSRF in bootstrap/app.php)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('service-schedule/unsubscribe/{token}', [ScheduleUnsubscribeController::class, 'show'])->name('service-schedule.unsubscribe');
    Route::post('service-schedule/unsubscribe/{token}', [ScheduleUnsubscribeController::class, 'unsubscribe'])->name('service-schedule.unsubscribe.store');
    Route::post('service-schedule/unsubscribe/{token}/resubscribe', [ScheduleUnsubscribeController::class, 'resubscribe'])->name('service-schedule.unsubscribe.resubscribe');
});
