<?php

use App\Http\Controllers\Member\MemberDashboardController;
use App\Http\Controllers\Member\PaymentController;
use App\Http\Controllers\Member\PledgeController as MemberPledgeController;
use App\Http\Controllers\Member\RideRequestController;
use App\Http\Controllers\Member\SeatingController as MemberSeatingController;
use App\Http\Controllers\Member\CommitteeController as MemberCommitteeController;
use App\Http\Controllers\Member\BoardController as MemberBoardController;
use App\Http\Controllers\DashboardController;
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
        Route::get('events', [MemberDashboardController::class, 'events'])->name('member.events');
        Route::post('events/{event}/register', [MemberDashboardController::class, 'registerForEvent'])->name('member.events.register');
        Route::post('calendar-feed/reset', [MemberDashboardController::class, 'resetCalendarFeed'])->name('member.calendar-feed.reset');
        Route::get('rides', [RideRequestController::class, 'index'])->name('member.rides.index');
        Route::post('rides', [RideRequestController::class, 'store'])->name('member.rides.store');
        Route::post('rides/{rideRequest}/claim', [RideRequestController::class, 'claim'])->name('member.rides.claim');

        // Member Committees and Boards
        Route::get('committees', [MemberCommitteeController::class, 'index'])->name('member.committees.index');
        Route::get('committees/{committee}', [MemberCommitteeController::class, 'show'])->name('member.committees.show');
        Route::get('boards', [MemberBoardController::class, 'index'])->name('member.boards.index');
        Route::get('boards/{board}', [MemberBoardController::class, 'show'])->name('member.boards.show');

        // High Holy Day seating
        Route::get('seating', [MemberSeatingController::class, 'index'])->name('member.seating.index');
        Route::get('seating/{seatingSeason}', [MemberSeatingController::class, 'show'])->name('member.seating.show');
        Route::post('seating/{seatingSeason}/reserve', [MemberSeatingController::class, 'reserve'])->name('member.seating.reserve');

        // Fundraising pledges
        Route::get('pledges', [MemberPledgeController::class, 'index'])->name('member.pledges');
        Route::post('pledges', [MemberPledgeController::class, 'store'])->name('member.pledges.store');

        // Payment Routes
        Route::get('invoices/{id}/pay', [PaymentController::class, 'create'])->name('member.invoices.pay');
        Route::post('invoices/{id}/pay', [PaymentController::class, 'store'])->name('member.invoices.payment.store');
        Route::post('invoices/{id}/pay/bank-intent', [PaymentController::class, 'bankIntent'])->name('member.invoices.payment.bank-intent');
        Route::get('payment/setup-intent', [PaymentController::class, 'setupIntent'])->name('member.payment.setup-intent');
    });

    // Onboarding routes
    Route::post('onboarding/member', [DashboardController::class, 'onboardMember'])->name('onboarding.member');
    Route::post('onboarding/student', [DashboardController::class, 'onboardStudent'])->name('onboarding.student');
});
