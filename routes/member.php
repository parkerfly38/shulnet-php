<?php

use App\Http\Controllers\Member\MemberDashboardController;
use App\Http\Controllers\Member\AutopayController;
use App\Http\Controllers\Member\BookingController as MemberBookingController;
use App\Http\Controllers\Member\DirectoryController;
use App\Http\Controllers\Member\PaymentController;
use App\Http\Controllers\Member\PaymentMethodController;
use App\Http\Controllers\Member\PersonalDateController;
use App\Http\Controllers\Member\PledgeController as MemberPledgeController;
use App\Http\Controllers\Member\PurimBasketController as MemberPurimBasketController;
use App\Http\Controllers\Member\RideRequestController;
use App\Http\Controllers\Member\StatementController as MemberStatementController;
use App\Http\Controllers\Member\SeatingController as MemberSeatingController;
use App\Http\Controllers\Member\SignUpController as MemberSignUpController;
use App\Http\Controllers\Member\CommitteeController as MemberCommitteeController;
use App\Http\Controllers\Member\BoardController as MemberBoardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TextConsentController;
use Illuminate\Support\Facades\Route;

// All routes in this file require authentication and verification
Route::middleware(['auth', 'verified'])->group(function () {
    
    // Member Portal
    Route::prefix('member')->group(function () {
        Route::get('dashboard', [MemberDashboardController::class, 'index'])->name('member.dashboard');
        Route::get('invoices', [MemberDashboardController::class, 'invoices'])->name('member.invoices');
        Route::get('invoices/{id}', [MemberDashboardController::class, 'showInvoice'])->name('member.invoices.show');
        Route::get('profile', [MemberDashboardController::class, 'profile'])->name('member.profile');
        Route::put('profile', [MemberDashboardController::class, 'updateProfile'])->name('member.profile.update');
        Route::get('students', [MemberDashboardController::class, 'students'])->name('member.students');
        Route::put('students/{student}', [MemberDashboardController::class, 'updateStudent'])->name('member.students.update');
        Route::get('yahrzeits', [MemberDashboardController::class, 'yahrzeits'])->name('member.yahrzeits');
        Route::post('yahrzeits/request-change', [MemberDashboardController::class, 'requestYahrzeitChange'])->name('member.yahrzeits.request-change');

        // Birthdays, anniversaries and yahrzeits the member adds
        Route::get('my-dates', [PersonalDateController::class, 'index'])->name('member.my-dates');
        Route::post('my-dates', [PersonalDateController::class, 'store'])->name('member.my-dates.store');
        Route::put('my-dates/events/{id}', [PersonalDateController::class, 'updateEvent'])->whereNumber('id')->name('member.my-dates.events.update');
        Route::delete('my-dates/events/{id}', [PersonalDateController::class, 'destroyEvent'])->whereNumber('id')->name('member.my-dates.events.destroy');
        Route::put('my-dates/yahrzeits/{id}', [PersonalDateController::class, 'updateYahrzeit'])->whereNumber('id')->name('member.my-dates.yahrzeits.update');
        Route::delete('my-dates/yahrzeits/{id}', [PersonalDateController::class, 'destroyYahrzeit'])->whereNumber('id')->name('member.my-dates.yahrzeits.destroy');

        Route::get('events', [MemberDashboardController::class, 'events'])->name('member.events');
        Route::post('events/{event}/register', [MemberDashboardController::class, 'registerForEvent'])->name('member.events.register');
        Route::post('calendar-feed/reset', [MemberDashboardController::class, 'resetCalendarFeed'])->name('member.calendar-feed.reset');
        Route::get('rides', [RideRequestController::class, 'index'])->name('member.rides.index');
        Route::post('rides', [RideRequestController::class, 'store'])->name('member.rides.store');
        Route::post('rides/{rideRequest}/claim', [RideRequestController::class, 'claim'])->name('member.rides.claim');

        // Member directory, and what this member shows in it
        Route::get('directory', [DirectoryController::class, 'index'])->name('member.directory');
        Route::put('directory/choices', [DirectoryController::class, 'updateChoices'])->name('member.directory.choices');

        // Agreeing to text messages
        Route::put('text-consent', [TextConsentController::class, 'updateOwn'])->name('member.text-consent');

        // Member Committees and Boards
        Route::get('committees', [MemberCommitteeController::class, 'index'])->name('member.committees.index');
        Route::get('committees/{committee}', [MemberCommitteeController::class, 'show'])->name('member.committees.show');
        Route::get('boards', [MemberBoardController::class, 'index'])->name('member.boards.index');
        Route::get('boards/{board}', [MemberBoardController::class, 'show'])->name('member.boards.show');

        // High Holy Day seating
        Route::get('seating', [MemberSeatingController::class, 'index'])->name('member.seating.index');
        Route::get('seating/{seatingSeason}', [MemberSeatingController::class, 'show'])->name('member.seating.show');
        Route::post('seating/{seatingSeason}/reserve', [MemberSeatingController::class, 'reserve'])->name('member.seating.reserve');

        // Sign-up sheets (meal trains, kiddush sponsorships, learning)
        Route::get('sign-ups', [MemberSignUpController::class, 'index'])->name('member.sign-ups.index');
        Route::get('sign-ups/{form}', [MemberSignUpController::class, 'show'])->whereNumber('form')->name('member.sign-ups.show');
        Route::post('sign-ups/{form}', [MemberSignUpController::class, 'store'])->whereNumber('form')->name('member.sign-ups.store');
        Route::delete('sign-ups/claims/{claim}', [MemberSignUpController::class, 'destroy'])->whereNumber('claim')->name('member.sign-ups.destroy');

        // Purim baskets (shalach manot)
        Route::get('purim-baskets', [MemberPurimBasketController::class, 'index'])->name('member.purim-baskets.index');
        Route::get('purim-baskets/{campaign}', [MemberPurimBasketController::class, 'show'])->name('member.purim-baskets.show');
        Route::post('purim-baskets/{campaign}', [MemberPurimBasketController::class, 'store'])->name('member.purim-baskets.store');
        Route::delete('purim-baskets/{campaign}', [MemberPurimBasketController::class, 'destroy'])->name('member.purim-baskets.destroy');

        // Booking rooms and items
        Route::get('bookings', [MemberBookingController::class, 'index'])->name('member.bookings.index');
        Route::get('bookings/{resource}', [MemberBookingController::class, 'show'])->name('member.bookings.show');
        Route::post('bookings/{resource}', [MemberBookingController::class, 'store'])->name('member.bookings.store');
        Route::delete('bookings/{booking}', [MemberBookingController::class, 'destroy'])->name('member.bookings.destroy');

        // Fundraising pledges
        Route::get('pledges', [MemberPledgeController::class, 'index'])->name('member.pledges');
        Route::post('pledges', [MemberPledgeController::class, 'store'])->name('member.pledges.store');

        // Account and tax statements
        Route::get('statements', [MemberStatementController::class, 'index'])->name('member.statements');
        Route::get('statements/account', [MemberStatementController::class, 'account'])->name('member.statements.account');
        Route::get('statements/tax/{year}', [MemberStatementController::class, 'tax'])->where('year', '20\d\d')->name('member.statements.tax');

        // Payment Routes
        Route::get('invoices/{id}/pay', [PaymentController::class, 'create'])->name('member.invoices.pay');
        Route::post('invoices/{id}/pay', [PaymentController::class, 'store'])->name('member.invoices.payment.store');
        Route::post('invoices/{id}/pay/paypal-order', [PaymentController::class, 'paypalOrder'])->name('member.invoices.payment.paypal-order');
        Route::post('invoices/{id}/pay/bank-intent', [PaymentController::class, 'bankIntent'])->name('member.invoices.payment.bank-intent');

        // Saved payment methods and autopay. Adding is throttled, since each try can test a card number.
        Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('member.payment-methods');
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('payment/setup-intent', [PaymentMethodController::class, 'setupIntent'])->name('member.payment.setup-intent');
            Route::post('payment-methods', [PaymentMethodController::class, 'store'])->name('member.payment-methods.store');
        });
        Route::put('payment-methods/{id}/default', [PaymentMethodController::class, 'makeDefault'])->whereNumber('id')->name('member.payment-methods.default');
        Route::delete('payment-methods/{id}', [PaymentMethodController::class, 'destroy'])->whereNumber('id')->name('member.payment-methods.destroy');
        Route::post('autopay', [AutopayController::class, 'store'])->name('member.autopay.store');
        Route::delete('autopay', [AutopayController::class, 'destroy'])->name('member.autopay.destroy');
    });

    // Onboarding routes
    Route::post('onboarding/member', [DashboardController::class, 'onboardMember'])->name('onboarding.member');
    Route::post('onboarding/student', [DashboardController::class, 'onboardStudent'])->name('onboarding.student');
});
