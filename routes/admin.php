<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\GabbaiController;
use App\Http\Controllers\Admin\HonorHistoryController;
use App\Http\Controllers\Admin\RoleReportController;
use App\Http\Controllers\AutopayController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BookableResourceController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChartOfAccountController;
use App\Http\Controllers\CommitteeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeedController;
use App\Http\Controllers\EmailCampaignController;
use App\Http\Controllers\EmailBounceController;
use App\Http\Controllers\EmailReportController;
use App\Http\Controllers\EmailSettingController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventTicketTypeController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormSlotController;
use App\Http\Controllers\Fundraising\CampaignController as FundraisingCampaignController;
use App\Http\Controllers\Fundraising\OutreachController as FundraisingOutreachController;
use App\Http\Controllers\Fundraising\PledgeGiftController;
use App\Http\Controllers\GLBatchController;
use App\Http\Controllers\GravesiteController;
use App\Http\Controllers\HtmlAssetController;
use App\Http\Controllers\HtmlPageController;
use App\Http\Controllers\HtmlTemplateController;
use App\Http\Controllers\IntermentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceReminderController;
use App\Http\Controllers\LeadershipDashboardController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\LobbyDisplayController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberDirectoryController;
use App\Http\Controllers\MembershipBillingController;
use App\Http\Controllers\MembershipPeriodController;
use App\Http\Controllers\MembershipTierController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\PdfTemplateController;
use App\Http\Controllers\PhotoAlbumController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\PurimBasketController;
use App\Http\Controllers\SchoolTuitionTierController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Seating\SeatingChartController;
use App\Http\Controllers\Seating\SeatingSeasonController;
use App\Http\Controllers\ServiceScheduleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TextConsentController;
use App\Http\Controllers\TextMessageController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\YahrzeitController;
use App\Http\Controllers\YahrzeitReminderController;
use App\Http\Controllers\YahrzeitReviewController;
use App\Http\Controllers\DataMigrationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// All routes in this file are prefixed with 'admin' and require a staff role.
// Each feature area is gated by the `permission:` middleware (see App\Enums\Permission);
// the Admin role passes every check.
Route::middleware(['auth', 'verified', 'permission'])->prefix('admin')->group(function () {
    Route::middleware('permission:users')->group(function () {
        // User Management
        Route::get('users', [UserController::class, 'index'])->name('admin.users');
        Route::post('users/{user}/password-reset-link', [UserController::class, 'sendPasswordResetLink'])->name('admin.users.password-reset-link');
        Route::put('users/{user}/password', [UserController::class, 'setPassword'])->name('admin.users.password');
        Route::delete('users/{user}/two-factor', [UserController::class, 'disableTwoFactor'])->name('admin.users.two-factor.destroy');
    });

    Route::middleware('permission:members')->group(function () {
        // Global search
        Route::get('api/search', [SearchController::class, 'globalSearch'])->name('search.global');

        // Member Management
        Route::post('members/import', [MemberController::class, 'import'])->name('members.import');
        Route::get('members/template/download', [MemberController::class, 'downloadTemplate'])->name('members.template.download');
        Route::get('members/search-users', [MemberController::class, 'searchUsers'])->name('members.search-users');
        Route::resource('members', MemberController::class)->names([
            'index' => 'members.index',
            'create' => 'members.create',
            'store' => 'members.store',
            'show' => 'members.show',
            'edit' => 'members.edit',
            'update' => 'members.update',
            'destroy' => 'members.destroy',
        ]);
        Route::post('members/{member}/create-user', [MemberController::class, 'createUser'])->name('members.create-user');
        Route::post('members/{member}/link-user', [MemberController::class, 'linkUser'])->name('members.link-user');
        Route::post('members/{member}/create-parent', [MemberController::class, 'createParentFromMember'])->name('members.create-parent');
        Route::post('members/{member}/convert-to-student', [MemberController::class, 'convertToStudent'])->name('members.convert-to-student');
        Route::post('members/{member}/family-members', [MemberController::class, 'storeFamilyMember'])->name('members.family-members.store');
        Route::post('members/{member}/relationships', [MemberController::class, 'addRelationship'])->name('members.relationships.add');
        Route::delete('members/{member}/relationships', [MemberController::class, 'removeRelationship'])->name('members.relationships.remove');

        // Member directory: settings, a member's choices, and a copy to print
        Route::get('member-directory', [MemberDirectoryController::class, 'index'])->name('admin.member-directory.index');
        Route::put('member-directory', [MemberDirectoryController::class, 'update'])->name('admin.member-directory.update');
        Route::get('member-directory/print', [MemberDirectoryController::class, 'print'])->name('admin.member-directory.print')->middleware('audit:exported,Member directory');
        Route::put('members/{member}/directory-choices', [MemberDirectoryController::class, 'updateMember'])->name('members.directory-choices');
        Route::put('members/{member}/text-consent', [TextConsentController::class, 'updateMember'])->name('members.text-consent');
        Route::delete('members/{member}/email-bounce', [EmailBounceController::class, 'destroy'])->name('members.email-bounce.destroy');

        // Membership Periods (nested under members)
        Route::resource('members.membership-periods', MembershipPeriodController::class)->except(['index', 'show'])->names([
            'create' => 'members.membership-periods.create',
            'store' => 'members.membership-periods.store',
            'edit' => 'members.membership-periods.edit',
            'update' => 'members.membership-periods.update',
            'destroy' => 'members.membership-periods.destroy',
        ]);
    });

    Route::middleware('permission:leadership')->group(function () {
        // Leadership Dashboard
        Route::get('leadership', [LeadershipDashboardController::class, 'index'])->name('leadership.dashboard');

        // Committees
        Route::resource('committees', CommitteeController::class)->names([
            'index' => 'committees.index',
            'create' => 'committees.create',
            'store' => 'committees.store',
            'show' => 'committees.show',
            'edit' => 'committees.edit',
            'update' => 'committees.update',
            'destroy' => 'committees.destroy',
        ]);
        Route::post('committees/{committee}/members', [CommitteeController::class, 'attachMember'])->name('committees.members.attach');
        Route::delete('committees/{committee}/members/{member}', [CommitteeController::class, 'detachMember'])->name('committees.members.detach');

        // Boards
        Route::resource('boards', BoardController::class)->names([
            'index' => 'boards.index',
            'create' => 'boards.create',
            'store' => 'boards.store',
            'show' => 'boards.show',
            'edit' => 'boards.edit',
            'update' => 'boards.update',
            'destroy' => 'boards.destroy',
        ]);
        Route::post('boards/{board}/members', [BoardController::class, 'attachMember'])->name('boards.members.attach');
        Route::delete('boards/{board}/members/{member}', [BoardController::class, 'detachMember'])->name('boards.members.detach');

        // Meetings (for committees and boards)
        Route::prefix('meetings/{type}/{id}')->group(function () {
            Route::get('/', [MeetingController::class, 'index'])->name('meetings.index');
            Route::get('/create', [MeetingController::class, 'create'])->name('meetings.create');
            Route::post('/', [MeetingController::class, 'store'])->name('meetings.store');
            Route::get('/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
            Route::get('/{meeting}/edit', [MeetingController::class, 'edit'])->name('meetings.edit');
            Route::put('/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
            Route::delete('/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');
            Route::post('/{meeting}/send-invitations', [MeetingController::class, 'sendInvitations'])->name('meetings.send-invitations');
        });
    });

    Route::middleware('permission:reports')->group(function () {
        // Reports (Data Exports and Analytics) - MUST come BEFORE wildcard routes
        Route::get('reports', [ReportsController::class, 'index'])->name('admin.reports.list');
        Route::get('reports/financial', fn() => Inertia::render('admin/reports/financial'))->name('admin.reports.financial')->middleware('audit:viewed,Financial reports');
        Route::post('reports/export/members', [ReportsController::class, 'exportMembers'])->name('admin.reports.export.members')->middleware('audit:exported,Members export');
        Route::post('reports/export/invoices', [ReportsController::class, 'exportInvoices'])->name('admin.reports.export.invoices')->middleware('audit:exported,Invoices export');
        // Student data also needs the school area (Board Officers and Synagogue Admins can't export it)
        Route::post('reports/export/students', [ReportsController::class, 'exportStudents'])->name('admin.reports.export.students')->middleware(['permission:school', 'audit:exported,Students export']);
        Route::post('reports/export/financial-summary', [ReportsController::class, 'exportFinancialSummary'])->name('admin.reports.export.financial-summary')->middleware('audit:exported,Financial summary export');
        Route::post('reports/export/yahrzeit', [ReportsController::class, 'exportYahrzeit'])->name('admin.reports.export.yahrzeit')->middleware('audit:exported,Yahrzeit export');
    
        // Financial Reports API
        Route::get('reports/income-summary', [ReportsController::class, 'getIncomeSummary'])->name('admin.reports.income-summary');
        Route::get('reports/outstanding-balances', [ReportsController::class, 'getOutstandingBalances'])->name('admin.reports.outstanding-balances');
        Route::get('reports/aging', [ReportsController::class, 'getAgingReport'])->name('admin.reports.aging');
        Route::get('reports/event-revenue', [ReportsController::class, 'getEventRevenue'])->name('admin.reports.event-revenue');
        Route::get('reports/revenue-by-source', [ReportsController::class, 'getRevenueBySource'])->name('admin.reports.revenue-by-source');
        Route::get('reports/member-growth', [ReportsController::class, 'getMemberGrowth'])->name('admin.reports.member-growth');
        Route::get('reports/tuition-revenue', [ReportsController::class, 'getTuitionRevenue'])->name('admin.reports.tuition-revenue');
        Route::get('reports/payment-methods', [ReportsController::class, 'getPaymentMethodAnalysis'])->name('admin.reports.payment-methods');
        Route::post('reports/budget-vs-actual', [ReportsController::class, 'getBudgetVsActual'])->name('admin.reports.budget-vs-actual');
    });

    Route::middleware('permission:leadership')->group(function () {
        // Report management (for committees and boards) - wildcard route AFTER specific routes
        Route::prefix('reports/{type}/{id}')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/create', [ReportController::class, 'create'])->name('reports.create');
            Route::post('/', [ReportController::class, 'store'])->name('reports.store');
            Route::get('/{report}', [ReportController::class, 'show'])->name('reports.show');
            Route::get('/{report}/edit', [ReportController::class, 'edit'])->name('reports.edit');
            Route::put('/{report}', [ReportController::class, 'update'])->name('reports.update');
            Route::delete('/{report}', [ReportController::class, 'destroy'])->name('reports.destroy');
        });
    });

    Route::middleware('permission:texts')->prefix('text-messages')->group(function () {
        Route::get('/', [TextMessageController::class, 'index'])->name('text-messages.index');
        Route::post('/', [TextMessageController::class, 'store'])->name('text-messages.store');
        Route::post('count', [TextMessageController::class, 'count'])->name('text-messages.count');
        Route::get('log', [TextMessageController::class, 'log'])->name('text-messages.log');
        Route::get('{smsBatch}', [TextMessageController::class, 'show'])->whereNumber('smsBatch')->name('text-messages.show');
        Route::post('{smsBatch}/cancel', [TextMessageController::class, 'cancel'])->whereNumber('smsBatch')->name('text-messages.cancel');
    });

    Route::middleware('permission:campaigns')->group(function () {
        // Email Campaigns
        Route::resource('campaigns', EmailCampaignController::class)->names([
            'index' => 'campaigns.index',
            'create' => 'campaigns.create',
            'store' => 'campaigns.store',
            'show' => 'campaigns.show',
            'edit' => 'campaigns.edit',
            'update' => 'campaigns.update',
            'destroy' => 'campaigns.destroy',
        ]);
        Route::post('campaigns/{campaign}/subscribe', [EmailCampaignController::class, 'subscribe'])->name('campaigns.subscribe');
        Route::post('campaigns/{campaign}/bulk-subscribe', [EmailCampaignController::class, 'bulkSubscribe'])->name('campaigns.bulk-subscribe');
        Route::post('campaigns/{campaign}/unsubscribe', [EmailCampaignController::class, 'unsubscribe'])->name('campaigns.unsubscribe');
        Route::post('campaigns/{campaign}/send', [EmailCampaignController::class, 'send'])->name('campaigns.send');
        Route::get('campaigns/{campaign}/emails/create', [EmailCampaignController::class, 'createEmail'])->name('campaigns.emails.create');
        Route::post('campaigns/{campaign}/emails', [EmailCampaignController::class, 'storeEmail'])->name('campaigns.emails.store');
        Route::get('campaigns/{campaign}/emails/{email}/report', EmailReportController::class)->name('campaigns.emails.report');
        Route::get('campaigns/{campaign}/emails/{email}/edit', [EmailCampaignController::class, 'editEmail'])->name('campaigns.emails.edit');
        Route::put('campaigns/{campaign}/emails/{email}', [EmailCampaignController::class, 'updateEmail'])->name('campaigns.emails.update');
        Route::delete('campaigns/{campaign}/emails/{email}', [EmailCampaignController::class, 'destroyEmail'])->name('campaigns.emails.destroy');
        // Email Templates
        Route::resource('templates', EmailTemplateController::class)->names([
            'index' => 'admin.templates.index',
            'create' => 'admin.templates.create',
            'store' => 'admin.templates.store',
            'show' => 'admin.templates.show',
            'edit' => 'admin.templates.edit',
            'update' => 'admin.templates.update',
            'destroy' => 'admin.templates.destroy',
        ]);
    });

    Route::middleware('permission:fundraising')->prefix('fundraising')->group(function () {
        // Fundraising campaigns (not email campaigns): pledges, gifts, letters, appeals, tax receipts
        Route::get('/', [FundraisingCampaignController::class, 'index'])->name('fundraising.index');
        Route::get('create', [FundraisingCampaignController::class, 'create'])->name('fundraising.create');
        Route::post('/', [FundraisingCampaignController::class, 'store'])->name('fundraising.store');

        Route::get('people', [PledgeGiftController::class, 'people'])->name('fundraising.people');
        Route::get('donors', [FundraisingOutreachController::class, 'donors'])->name('fundraising.donors');
        Route::put('donors/{donor}', [FundraisingOutreachController::class, 'updateDonor'])->name('fundraising.donors.update');
        Route::get('tax-receipts', [FundraisingOutreachController::class, 'taxReceipts'])->name('fundraising.tax-receipts');
        Route::get('tax-receipts/print', [FundraisingOutreachController::class, 'printTaxReceipts'])->name('fundraising.tax-receipts.print')->middleware('audit:exported,Contribution statements');
        Route::post('tax-receipts/email', [FundraisingOutreachController::class, 'emailTaxReceipts'])->name('fundraising.tax-receipts.email');

        Route::put('pledges/{pledge}', [PledgeGiftController::class, 'updatePledge'])->name('fundraising.pledges.update');
        Route::post('pledges/{pledge}/cancel', [PledgeGiftController::class, 'cancelPledge'])->name('fundraising.pledges.cancel');
        Route::post('pledges/{pledge}/payments', [PledgeGiftController::class, 'recordPledgePayment'])->name('fundraising.pledges.payments');
        Route::put('gifts/{gift}', [PledgeGiftController::class, 'updateGift'])->name('fundraising.gifts.update');
        Route::delete('gifts/{gift}', [PledgeGiftController::class, 'destroyGift'])->name('fundraising.gifts.destroy');

        Route::get('{campaign}', [FundraisingCampaignController::class, 'show'])->name('fundraising.show');
        Route::get('{campaign}/edit', [FundraisingCampaignController::class, 'edit'])->name('fundraising.edit');
        Route::put('{campaign}', [FundraisingCampaignController::class, 'update'])->name('fundraising.update');
        Route::delete('{campaign}', [FundraisingCampaignController::class, 'destroy'])->name('fundraising.destroy');
        Route::post('{campaign}/pledges', [PledgeGiftController::class, 'storePledge'])->name('fundraising.pledges.store');
        Route::post('{campaign}/gifts', [PledgeGiftController::class, 'storeGift'])->name('fundraising.gifts.store');
        Route::post('{campaign}/thank-yous', [FundraisingOutreachController::class, 'emailThankYous'])->name('fundraising.thank-yous.email');
        Route::get('{campaign}/thank-yous/print', [FundraisingOutreachController::class, 'printThankYous'])->name('fundraising.thank-yous.print');
        Route::post('{campaign}/reminders', [FundraisingOutreachController::class, 'emailReminders'])->name('fundraising.reminders.email');
        Route::get('{campaign}/reminders/print', [FundraisingOutreachController::class, 'printReminders'])->name('fundraising.reminders.print');
        Route::post('{campaign}/appeals/preview', [FundraisingOutreachController::class, 'previewAppeal'])->name('fundraising.appeals.preview');
        Route::post('{campaign}/appeals', [FundraisingOutreachController::class, 'sendAppeal'])->name('fundraising.appeals.send');
        Route::get('{campaign}/export', [FundraisingOutreachController::class, 'export'])->name('fundraising.export')->middleware('audit:exported,Fundraising export');
    });

    Route::middleware('permission:fundraising')->prefix('purim-baskets')->name('admin.purim-baskets.')->group(function () {
        // Purim baskets (shalach manot) members send to each other
        Route::get('/', [PurimBasketController::class, 'index'])->name('index');
        Route::get('create', [PurimBasketController::class, 'create'])->name('create');
        Route::post('/', [PurimBasketController::class, 'store'])->name('store');
        Route::get('{campaign}', [PurimBasketController::class, 'show'])->name('show');
        Route::get('{campaign}/edit', [PurimBasketController::class, 'edit'])->name('edit');
        Route::put('{campaign}', [PurimBasketController::class, 'update'])->name('update');
        Route::delete('{campaign}', [PurimBasketController::class, 'destroy'])->name('destroy');
        Route::post('{campaign}/orders', [PurimBasketController::class, 'saveOrder'])->name('orders.save');
        Route::delete('{campaign}/orders/{order}', [PurimBasketController::class, 'destroyOrder'])->scopeBindings()->name('orders.destroy');
        Route::post('{campaign}/close', [PurimBasketController::class, 'close'])->name('close');
        Route::post('{campaign}/reopen', [PurimBasketController::class, 'reopen'])->name('reopen');
        Route::get('{campaign}/labels', [PurimBasketController::class, 'labels'])->name('labels')->middleware('audit:exported,Purim basket labels');
        Route::get('{campaign}/cards', [PurimBasketController::class, 'cards'])->name('cards')->middleware('audit:exported,Purim basket cards');
    });

    Route::middleware('permission:events')->prefix('bookings')->name('admin.bookings.')->group(function () {
        // Rooms and items that members book
        Route::resource('resources', BookableResourceController::class)->except('show');
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::post('/', [BookingController::class, 'store'])->name('store');
        Route::post('{booking}/approve', [BookingController::class, 'approve'])->name('approve');
        Route::post('{booking}/decline', [BookingController::class, 'decline'])->name('decline');
        Route::post('{booking}/cancel', [BookingController::class, 'cancel'])->name('cancel');
    });

    Route::middleware('permission:audit')->group(function () {
        // Audit log (read-only) and role report
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('admin.audit-log.index');
        Route::get('audit-log/record', [AuditLogController::class, 'record'])->name('admin.audit-log.record');
        Route::get('role-report', [RoleReportController::class, 'index'])->name('admin.role-report');
        Route::get('role-report/export', [RoleReportController::class, 'export'])->name('admin.role-report.export')->middleware('audit:exported,Role report export');
    });

    Route::middleware('permission:settings')->group(function () {
        // Email Settings
        Route::get('email-settings', [EmailSettingController::class, 'index'])->name('admin.email-settings.index');
        Route::post('email-settings', [EmailSettingController::class, 'update'])->name('admin.email-settings.update');
        Route::post('email-settings/test', [EmailSettingController::class, 'test'])->name('admin.email-settings.test');
    });

    Route::middleware('permission:forms')->group(function () {
        // Forms
        Route::resource('forms', FormController::class)->names([
            'index' => 'admin.forms.index',
            'create' => 'admin.forms.create',
            'store' => 'admin.forms.store',
            'show' => 'admin.forms.show',
            'edit' => 'admin.forms.edit',
            'update' => 'admin.forms.update',
            'destroy' => 'admin.forms.destroy',
        ]);
        Route::get('forms/{form}/preview', [FormController::class, 'preview'])->name('admin.forms.preview');
        Route::get('forms/{form}/submissions', [FormController::class, 'submissions'])->name('admin.forms.submissions');

        // Sign-up sheets: the office signing a member up, or freeing a slot
        Route::post('forms/{form}/slots/{slot}/claim', [FormSlotController::class, 'claim'])->scopeBindings()->name('admin.forms.slots.claim');
        Route::delete('forms/{form}/slots/{slot}/claim', [FormSlotController::class, 'release'])->scopeBindings()->name('admin.forms.slots.release');
    });

    Route::middleware('permission:content')->group(function () {
        // HTML Publisher
        Route::get('html-pages/export-all', [HtmlPageController::class, 'exportAll'])->name('html-pages.export-all');
        Route::resource('html-pages', HtmlPageController::class)->names('html-pages');
        Route::post('html-pages/{htmlPage}/publish', [HtmlPageController::class, 'publish'])->name('html-pages.publish');
        Route::get('html-pages/{htmlPage}/preview', [HtmlPageController::class, 'preview'])->name('html-pages.preview');
        Route::resource('html-assets', HtmlAssetController::class)->only(['index', 'store', 'update', 'destroy'])->names('html-assets');
        Route::resource('html-templates', HtmlTemplateController::class)->names('html-templates');

        // Photo albums, kept in the asset library
        Route::prefix('photo-albums')->name('admin.photo-albums.')->group(function () {
            Route::get('/', [PhotoAlbumController::class, 'index'])->name('index');
            Route::get('create', [PhotoAlbumController::class, 'create'])->name('create');
            Route::post('/', [PhotoAlbumController::class, 'store'])->name('store');
            Route::get('{album}', [PhotoAlbumController::class, 'show'])->name('show');
            Route::get('{album}/edit', [PhotoAlbumController::class, 'edit'])->name('edit');
            Route::put('{album}', [PhotoAlbumController::class, 'update'])->name('update');
            Route::delete('{album}', [PhotoAlbumController::class, 'destroy'])->name('destroy');
            Route::post('{album}/move-files', [PhotoAlbumController::class, 'moveFiles'])->name('move-files');
            Route::put('{album}/order', [PhotoAlbumController::class, 'reorder'])->name('order');
            Route::post('{album}/library', [PhotoAlbumController::class, 'addFromLibrary'])->name('library');
            Route::post('{album}/photos', [PhotoAlbumController::class, 'upload'])->name('photos.store');
            Route::put('{album}/photos/{photo}', [PhotoAlbumController::class, 'updatePhoto'])->scopeBindings()->name('photos.update');
            Route::delete('{album}/photos/{photo}', [PhotoAlbumController::class, 'destroyPhoto'])->scopeBindings()->name('photos.destroy');
        });
    });

    Route::middleware('permission:yahrzeits')->group(function () {
        // Automatic reminders to mourners
        Route::get('yahrzeit-reminders', [YahrzeitReminderController::class, 'edit'])->name('yahrzeit-reminders.edit');
        Route::put('yahrzeit-reminders', [YahrzeitReminderController::class, 'update'])->name('yahrzeit-reminders.update');

        // Yahrzeits
        // Yahrzeits members added
        Route::get('yahrzeits/review', [YahrzeitReviewController::class, 'index'])->name('yahrzeits.review');
        Route::post('yahrzeits/review/{id}/accept', [YahrzeitReviewController::class, 'accept'])->whereNumber('id')->name('yahrzeits.review.accept');
        Route::post('yahrzeits/review/{id}/decline', [YahrzeitReviewController::class, 'decline'])->whereNumber('id')->name('yahrzeits.review.decline');

        Route::get('yahrzeits/export', [YahrzeitController::class, 'export'])->name('yahrzeits.export')->middleware('audit:exported,Yahrzeit export');
        Route::post('yahrzeits/import', [YahrzeitController::class, 'import'])->name('yahrzeits.import');
        Route::get('yahrzeits/template/download', [YahrzeitController::class, 'downloadTemplate'])->name('yahrzeits.template.download');
        Route::get('yahrzeits/{yahrzeit}/prepare-reminder', [YahrzeitController::class, 'prepareReminder'])->name('yahrzeits.prepare-reminder');
        Route::post('yahrzeits/{yahrzeit}/send-reminder', [YahrzeitController::class, 'sendReminder'])->name('yahrzeits.send-reminder');
        Route::get('yahrzeits/{yahrzeit}/print-reminder', [YahrzeitController::class, 'printReminder'])->name('yahrzeits.print-reminder');
        Route::get('yahrzeits/monthly/prepare', [YahrzeitController::class, 'prepareMonthlyLetters'])->name('yahrzeits.monthly.prepare');
        Route::post('yahrzeits/monthly/send', [YahrzeitController::class, 'sendMonthlyReminders'])->name('yahrzeits.monthly.send');
        Route::post('yahrzeits/monthly/print', [YahrzeitController::class, 'printMonthlyLetters'])->name('yahrzeits.monthly.print');
        Route::resource('yahrzeits', YahrzeitController::class)->names([
            'index' => 'yahrzeits.index',
            'create' => 'yahrzeits.create',
            'store' => 'yahrzeits.store',
            'show' => 'yahrzeits.show',
            'edit' => 'yahrzeits.edit',
            'update' => 'yahrzeits.update',
            'destroy' => 'yahrzeits.destroy',
        ]);
    });

    Route::middleware('permission:banners')->group(function () {
        // Banners
        Route::resource('banners', BannerController::class)->names([
            'index' => 'banners.index',
            'create' => 'banners.create',
            'store' => 'banners.store',
            'show' => 'banners.show',
            'edit' => 'banners.edit',
            'update' => 'banners.update',
            'destroy' => 'banners.destroy',
        ]);
        Route::post('banners/{banner}/toggle-active', [BannerController::class, 'toggleActive'])->name('banners.toggle-active');
    });

    Route::middleware('permission:events')->group(function () {
        // Calendars & Events
        Route::resource('calendars', CalendarController::class)->names([
            'index' => 'calendars.index',
            'create' => 'calendars.create',
            'store' => 'calendars.store',
            'show' => 'calendars.show',
            'edit' => 'calendars.edit',
            'update' => 'calendars.update',
            'destroy' => 'calendars.destroy',
        ]);
        // Service times from rules, and the weekly schedule email
        Route::prefix('service-schedule')->name('admin.service-schedule.')->group(function () {
            Route::get('/', [ServiceScheduleController::class, 'index'])->name('index');
            Route::get('print', [ServiceScheduleController::class, 'print'])->name('print');
            Route::put('settings', [ServiceScheduleController::class, 'updateSettings'])->name('settings');
            Route::post('generate', [ServiceScheduleController::class, 'generate'])->name('generate');
            Route::post('services', [ServiceScheduleController::class, 'store'])->name('services.store');
            Route::put('services/{service}', [ServiceScheduleController::class, 'update'])->name('services.update');
            Route::delete('services/{service}', [ServiceScheduleController::class, 'destroy'])->name('services.destroy');
            Route::post('services/{service}/cancel', [ServiceScheduleController::class, 'cancel'])->name('services.cancel');
            Route::post('services/{service}/reset', [ServiceScheduleController::class, 'reset'])->name('services.reset');
        });
        Route::get('events/{event}/export-rsvps', [EventController::class, 'exportRsvps'])->name('events.export-rsvps')->middleware('audit:exported,Event RSVP export');
        Route::resource('events', EventController::class)->names([
            'index' => 'events.index',
            'create' => 'events.create',
            'store' => 'events.store',
            'show' => 'events.show',
            'edit' => 'events.edit',
            'update' => 'events.update',
            'destroy' => 'events.destroy',
        ]);
        Route::resource('events.ticket-types', EventTicketTypeController::class)->except(['show'])->names([
            'index' => 'events.ticket-types.index',
            'create' => 'events.ticket-types.create',
            'store' => 'events.ticket-types.store',
            'edit' => 'events.ticket-types.edit',
            'update' => 'events.ticket-types.update',
            'destroy' => 'events.ticket-types.destroy',
        ]);
    });

    Route::middleware('permission:notes')->group(function () {
        // Notes
        Route::resource('notes', NoteController::class)->middlewareFor('show', 'audit:viewed,Note')->names([
            'index' => 'notes.index',
            'create' => 'notes.create',
            'store' => 'notes.store',
            'show' => 'notes.show',
            'edit' => 'notes.edit',
            'update' => 'notes.update',
            'destroy' => 'notes.destroy',
        ]);
        Route::get('notes/{note}/ics', [NoteController::class, 'downloadICS'])->name('notes.ics');
    });

    Route::post('notifications/mark-seen', [NoteController::class, 'markAllSeen'])->name('notifications.mark-seen');

    Route::middleware('permission:finance')->group(function () {
        // Invoices
        Route::resource('invoices', InvoiceController::class)->names([
            'index' => 'invoices.index',
            'create' => 'invoices.create',
            'store' => 'invoices.store',
            'show' => 'invoices.show',
            'edit' => 'invoices.edit',
            'update' => 'invoices.update',
            'destroy' => 'invoices.destroy',
        ]);
        Route::post('invoices/{invoice}/generate-next', [InvoiceController::class, 'generateNext'])->name('invoices.generate-next');
        Route::post('invoices/{invoice}/mark-as-paid', [InvoiceController::class, 'markAsPaid'])->name('invoices.mark-as-paid');
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');

        // Automatic reminders about unpaid invoices
        Route::get('invoice-reminders', [InvoiceReminderController::class, 'edit'])->name('invoice-reminders.edit');
        Route::put('invoice-reminders', [InvoiceReminderController::class, 'update'])->name('invoice-reminders.update');

        // Refunds
        Route::post('payments/{payment}/refund', [RefundController::class, 'store'])->name('payments.refund');
        Route::post('payments/{payment}/refund/answer', [RefundController::class, 'answer'])->name('payments.refund.answer');

        // Account statements and year-end tax statements
        Route::prefix('statements')->group(function () {
            Route::get('/', [StatementController::class, 'accounts'])->name('statements.accounts');
            Route::get('print', [StatementController::class, 'printAccounts'])->name('statements.accounts.print')->middleware('audit:exported,Account statements');
            Route::post('email', [StatementController::class, 'emailAccounts'])->name('statements.accounts.email');
            Route::get('taxes', [StatementController::class, 'taxes'])->name('statements.taxes');
            Route::get('taxes/print', [StatementController::class, 'printTaxes'])->name('statements.taxes.print')->middleware('audit:exported,Tax statements');
            Route::post('taxes/email', [StatementController::class, 'emailTaxes'])->name('statements.taxes.email');
        });

        // Members on autopay
        Route::get('autopay', [AutopayController::class, 'index'])->name('autopay.index');
        Route::delete('autopay/{enrollment}', [AutopayController::class, 'destroy'])->name('autopay.destroy');
    });

    Route::middleware('permission:members')->group(function () {
        // Membership & School Tiers
        Route::resource('membership-tiers', MembershipTierController::class)->names([
            'index' => 'membership-tiers.index',
            'create' => 'membership-tiers.create',
            'store' => 'membership-tiers.store',
            'show' => 'membership-tiers.show',
            'edit' => 'membership-tiers.edit',
            'update' => 'membership-tiers.update',
            'destroy' => 'membership-tiers.destroy',
        ]);
    });

    Route::middleware('permission:tuition')->group(function () {
        Route::resource('school-tuition-tiers', SchoolTuitionTierController::class)->names([
            'index' => 'school-tuition-tiers.index',
            'create' => 'school-tuition-tiers.create',
            'store' => 'school-tuition-tiers.store',
            'show' => 'school-tuition-tiers.show',
            'edit' => 'school-tuition-tiers.edit',
            'update' => 'school-tuition-tiers.update',
            'destroy' => 'school-tuition-tiers.destroy',
        ]);
    });

    Route::middleware('permission:settings')->group(function () {
        // PDF Templates
        Route::resource('pdf-templates', PdfTemplateController::class)->names([
            'index' => 'pdf-templates.index',
            'create' => 'pdf-templates.create',
            'store' => 'pdf-templates.store',
            'show' => 'pdf-templates.show',
            'edit' => 'pdf-templates.edit',
            'update' => 'pdf-templates.update',
            'destroy' => 'pdf-templates.destroy',
        ]);
        Route::post('pdf-templates/{pdfTemplate}/preview', [PdfTemplateController::class, 'preview'])->name('pdf-templates.preview');
        Route::post('pdf-templates/{pdfTemplate}/generate', [PdfTemplateController::class, 'generate'])->name('pdf-templates.generate');
    });

    Route::middleware('permission:seating')->group(function () {
        // High Holy Day Seating
        Route::resource('seating-charts', SeatingChartController::class)->except(['create', 'show'])->names([
            'index' => 'seating-charts.index',
            'store' => 'seating-charts.store',
            'edit' => 'seating-charts.edit',
            'update' => 'seating-charts.update',
            'destroy' => 'seating-charts.destroy',
        ]);
        Route::put('seating-charts/{seatingChart}/layout', [SeatingChartController::class, 'updateLayout'])->name('seating-charts.layout');
        Route::resource('seating-seasons', SeatingSeasonController::class)->only(['index', 'store', 'show', 'update', 'destroy'])->names([
            'index' => 'seating-seasons.index',
            'store' => 'seating-seasons.store',
            'show' => 'seating-seasons.show',
            'update' => 'seating-seasons.update',
            'destroy' => 'seating-seasons.destroy',
        ]);
        Route::post('seating-seasons/{seatingSeason}/assignments', [SeatingSeasonController::class, 'assign'])->name('seating-seasons.assign');
        Route::patch('seating-seasons/{seatingSeason}/assignments/{assignment}', [SeatingSeasonController::class, 'updateAssignment'])->name('seating-seasons.assignments.update');
        Route::delete('seating-seasons/{seatingSeason}/assignments/{assignment}', [SeatingSeasonController::class, 'release'])->name('seating-seasons.release');
        Route::get('seating-seasons/{seatingSeason}/print', [SeatingSeasonController::class, 'print'])->name('seating-seasons.print');
        Route::post('seating-seasons/{seatingSeason}/renewals', [SeatingSeasonController::class, 'renewals'])->name('seating-seasons.renewals');
    });

    Route::middleware('permission:cemetery')->group(function () {
        // Cemetery Management
        Route::resource('gravesites', GravesiteController::class)->names([
            'index' => 'gravesites.index',
            'create' => 'gravesites.create',
            'store' => 'gravesites.store',
            'show' => 'gravesites.show',
            'edit' => 'gravesites.edit',
            'update' => 'gravesites.update',
            'destroy' => 'gravesites.destroy',
        ]);
        Route::resource('deeds', DeedController::class)->names([
            'index' => 'deeds.index',
            'create' => 'deeds.create',
            'store' => 'deeds.store',
            'show' => 'deeds.show',
            'edit' => 'deeds.edit',
            'update' => 'deeds.update',
            'destroy' => 'deeds.destroy',
        ]);
        Route::post('deeds/{deed}/invoice', [DeedController::class, 'createInvoice'])->name('deeds.invoice.create');
        Route::get('deeds/{deed}/invoice/{invoice}/print', [DeedController::class, 'printInvoice'])->name('deeds.invoice.print');
        Route::resource('interments', IntermentController::class)->names([
            'index' => 'interments.index',
            'create' => 'interments.create',
            'store' => 'interments.store',
            'show' => 'interments.show',
            'edit' => 'interments.edit',
            'update' => 'interments.update',
            'destroy' => 'interments.destroy',
        ]);
    });

    Route::middleware('permission:settings')->group(function () {
        // Settings
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

        // Which modules the menus show
        Route::get('modules', [ModuleController::class, 'edit'])->name('admin.modules.edit');
        Route::put('modules', [ModuleController::class, 'update'])->name('admin.modules.update');

        // Lobby display (the screen itself is at /tv/{token})
        Route::get('lobby-display', [LobbyDisplayController::class, 'edit'])->name('admin.lobby-display.edit');
        Route::put('lobby-display', [LobbyDisplayController::class, 'update'])->name('admin.lobby-display.update');
        Route::post('lobby-display/address', [LobbyDisplayController::class, 'resetAddress'])->name('admin.lobby-display.reset-address');
    });

    Route::middleware('permission:finance')->group(function () {
        // Membership Billing Settings
        Route::get('settings/membership-billing', [MembershipBillingController::class, 'index'])->name('settings.membership-billing');
        Route::put('settings/membership-billing', [MembershipBillingController::class, 'update'])->name('settings.membership-billing.update');
        Route::get('settings/membership-billing/preview', [MembershipBillingController::class, 'preview'])->name('settings.membership-billing.preview');
        Route::post('settings/membership-billing/generate', [MembershipBillingController::class, 'generate'])->name('settings.membership-billing.generate');
    });

    Route::middleware('permission:settings')->prefix('data-migration')->group(function () {
        // Migration from other synagogue management systems (App\Services\Migration)
        Route::get('/', [DataMigrationController::class, 'index'])->name('admin.data-migration.index');
        Route::post('/', [DataMigrationController::class, 'store'])->name('admin.data-migration.store');
        Route::get('{import}', [DataMigrationController::class, 'show'])->name('admin.data-migration.show');
        Route::put('{import}/mapping', [DataMigrationController::class, 'updateMapping'])->name('admin.data-migration.mapping');
        Route::post('{import}/dry-run', [DataMigrationController::class, 'dryRun'])->name('admin.data-migration.dry-run');
        Route::post('{import}/commit', [DataMigrationController::class, 'commit'])->name('admin.data-migration.commit')->middleware('audit:imported,Data migration');
        Route::delete('{import}', [DataMigrationController::class, 'destroy'])->name('admin.data-migration.destroy');
    });

    Route::middleware('permission:settings')->group(function () {
        // API Tokens
        Route::get('api-tokens', [\App\Http\Controllers\Api\TokenController::class, 'page'])->name('admin.api-tokens');
    });

    Route::middleware('permission:finance')->group(function () {
        // GL batches for the accounting software
        Route::get('gl-batch', [GLBatchController::class, 'index'])->name('admin.gl-batch.index');
        Route::post('gl-batch', [GLBatchController::class, 'store'])->name('admin.gl-batch.store');
        Route::put('gl-batch/accounts', [GLBatchController::class, 'saveAccounts'])->name('admin.gl-batch.accounts');
        Route::get('gl-batch/{glBatch}', [GLBatchController::class, 'show'])->name('admin.gl-batch.show');
        Route::get('gl-batch/{glBatch}/quickbooks', [GLBatchController::class, 'quickBooks'])->name('admin.gl-batch.quickbooks')->middleware('audit:exported,GL batch for QuickBooks');
        Route::get('gl-batch/{glBatch}/details', [GLBatchController::class, 'details'])->name('admin.gl-batch.details')->middleware('audit:exported,GL batch details');
        Route::put('gl-batch/{glBatch}/posted', [GLBatchController::class, 'posted'])->name('admin.gl-batch.posted');
        Route::delete('gl-batch/{glBatch}', [GLBatchController::class, 'void'])->name('admin.gl-batch.void');

        // Chart of Accounts
        Route::resource('chart-of-accounts', ChartOfAccountController::class)->except(['show'])->names([
            'index' => 'admin.chart-of-accounts.index',
            'create' => 'admin.chart-of-accounts.create',
            'store' => 'admin.chart-of-accounts.store',
            'edit' => 'admin.chart-of-accounts.edit',
            'update' => 'admin.chart-of-accounts.update',
            'destroy' => 'admin.chart-of-accounts.destroy',
        ]);
    });

    Route::middleware('permission:gabbai')->group(function () {
        // Gabbai UI
        Route::get('gabbai', fn() => Inertia::render('admin/gabbai/dashboard'))->name('admin.gabbai.dashboard');
        Route::get('gabbai/anniversaries', fn() => Inertia::render('admin/gabbai/anniversaries'))->name('admin.gabbai.anniversaries');
        Route::get('gabbai/honors', fn() => Inertia::render('admin/gabbai/honors'))->name('admin.gabbai.honors');
        Route::get('gabbai/honors/letters', [GabbaiController::class, 'printLetters'])->name('admin.gabbai.honors.letters');
        Route::get('gabbai/history', [HonorHistoryController::class, 'index'])->name('admin.gabbai.history');
        Route::get('gabbai/history/export', [HonorHistoryController::class, 'export'])->name('admin.gabbai.history.export')->middleware('audit:exported,Honor history export');
    });
});
