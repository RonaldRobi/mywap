<?php

use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\KnowledgeBaseController;
use App\Http\Controllers\Admin\ManualController;
use App\Http\Controllers\AdminFinanceController;
use App\Http\Controllers\AppSettingsController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BayarCashController;
use App\Http\Controllers\BranchChangeRequestController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchReportController;
use App\Http\Controllers\BroadcastController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardBannerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeepLinkController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DokuController;
use App\Http\Controllers\DonorController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FacilityBookingController;
use App\Http\Controllers\FinancialController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\InfaqController;
use App\Http\Controllers\InformationHubAdminController;
use App\Http\Controllers\InformationHubController;
use App\Http\Controllers\MediaStatementController;
use App\Http\Controllers\MemberCardController;
use App\Http\Controllers\MembershipLetterAdminController;
use App\Http\Controllers\MemberDashboardController;
use App\Http\Controllers\MemberFeeController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingSlideController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrganizationInfoController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PopupController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\PostcodeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgramReportController;
use App\Http\Controllers\PublicCardController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RegistrationShareController;
use App\Http\Controllers\ResitController;
use App\Http\Controllers\SenangPayController;
use App\Http\Controllers\SharePreviewController;
use App\Http\Controllers\SuperadminAuditLogController;
use App\Http\Controllers\SuperadminOrganizationController;
use App\Http\Controllers\SuperadminSystemSettingController;
use App\Http\Controllers\SupporterController;
use App\Http\Controllers\UsrahController;
use App\Http\Controllers\VideoController;
use App\Models\Infaq;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => redirect()->route('login'));

// ─── Deep link konfigurasi (Universal Links iOS + App Links Android) ─────
// Mesti boleh diakses tanpa auth; nilai khusus datang dari .env.
Route::get('/.well-known/apple-app-site-association', [DeepLinkController::class, 'apple'])
    ->name('deeplink.apple');
Route::get('/.well-known/assetlinks.json', [DeepLinkController::class, 'android'])
    ->name('deeplink.android');

Route::get('/api/postcode/lookup', [PostcodeController::class, 'lookup'])->name('postcode.lookup')->middleware('throttle:30,1,web-postcode');
Route::get('/share/info/{newsPost}', [SharePreviewController::class, 'info'])->name('share.info')->middleware('throttle:30,1,web-share-info');
Route::get('/share/artikel/{article:slug}', [SharePreviewController::class, 'article'])->name('share.article')->middleware('throttle:30,1,web-share-article');
Route::get('/share/kenyataan-media/{mediaStatement}', [SharePreviewController::class, 'mediaStatement'])->name('share.media-statement')->middleware('throttle:30,1,web-share-media-statement');
Route::get('/share/pustaka/{libraryItem}', [SharePreviewController::class, 'pustaka'])->name('share.pustaka')->middleware('throttle:30,1,web-share-pustaka');
Route::get('/share/infaq/{infaq}', [SharePreviewController::class, 'infaq'])->name('share.infaq')->middleware('throttle:30,1,web-share-infaq');
Route::get('/share/event/{event}', [SharePreviewController::class, 'event'])->name('share.event')->middleware('throttle:30,1,web-share-event');
Route::get('/share/borang/{form}', [SharePreviewController::class, 'form'])->name('share.form')->middleware('throttle:30,1,web-share-form');
Route::get('/share/produk/{product}', [SharePreviewController::class, 'product'])->name('share.product')->middleware('throttle:30,1,web-share-product');
Route::get('/share/daftar', [SharePreviewController::class, 'register'])->name('share.register')->middleware('throttle:60,1,web-share-register');
Route::get('/share/daftar/imej.png', [SharePreviewController::class, 'registerImage'])->name('share.register.image')->middleware('throttle:60,1,web-share-register-image');
Route::get('/kad/{memberNo}', [PublicCardController::class, 'show'])->name('public.card')->middleware('throttle:60,1,web-card');
// Surat pengesahan keahlian — URL ditandatangani supaya mobile boleh buka
// dalam pelayar tanpa sesi/Authorization. Mesti di daftar sebelum wildcard.
Route::get('/kad/surat/{user}', [MemberCardController::class, 'letterPdfSigned'])
    ->name('member.card.letter.signed')
    ->middleware(['signed', 'throttle:30,1,web-card-letter']);

// Resit pembayaran (generik) — URL ditandatangani supaya ahli boleh muat
// turun resit PDF dalam pelayar tanpa sesi. Template ikut branding org.
Route::get('/resit/{payment}', [ResitController::class, 'show'])
    ->name('receipt.show')
    ->middleware(['signed', 'throttle:30,1,web-receipt']);

Route::get('/privasi', fn () => inertia('PrivacyPolicy'))->name('privacy');
Route::redirect('/terma-syarat', '/term-syarat', 301);
Route::get('/term-syarat', fn () => inertia('TermsConditions'))->name('terms');
Route::get('/keselamatan-kanak-kanak', fn () => inertia('ChildSafety'))->name('child.safety');
Route::get('/faq', fn () => inertia('Faq'))->name('faq');

Route::post('/__deploy/{token}', DeployController::class);
Route::post('/__backup/{token}', BackupController::class)->middleware('throttle:6,60,web-backup');

Route::get('/artikel', [ArticleController::class, 'index'])->name('articles.index')->middleware('throttle:60,1,web-articles');
Route::get('/artikel/{article:slug}', [ArticleController::class, 'show'])->name('articles.show')->middleware('throttle:60,1,web-article');
Route::post('/artikel/{article:slug}/react', [ArticleController::class, 'react'])->name('articles.react')->middleware('throttle:30,1,web-article-react');
Route::post('/artikel/{article:slug}/comments', [ArticleController::class, 'storeComment'])->name('articles.comments.store')->middleware('throttle:10,1,web-article-comments');
Route::get('/kenyataan-media', [MediaStatementController::class, 'index'])->name('media-statements.index');
Route::get('/kenyataan-media/{mediaStatement}', [MediaStatementController::class, 'show'])->name('media-statements.show');

Route::get('/sumbangan', [InfaqController::class, 'index'])->name('infaq.index')->middleware('throttle:60,1,web-infaq');
Route::get('/sumbangan/{year}/{month}/{day}/{infaq:slug}', [InfaqController::class, 'show'])->name('infaq.show')->middleware('throttle:60,1,web-infaq-show');
Route::get('/sumbangan/{year}/{month}/{day}/{infaq:slug}/donate', [InfaqController::class, 'donateForm'])->name('infaq.donate.form')->middleware('throttle:60,1,web-infaq-donate-form');
Route::post('/sumbangan/{year}/{month}/{day}/{infaq:slug}/donate', [InfaqController::class, 'donate'])->name('infaq.donate')->middleware('throttle:10,1,web-infaq-donate');
Route::get('/sumbangan/{year}/{month}/{day}/{infaq:slug}/success', [InfaqController::class, 'success'])->name('infaq.success')->middleware('throttle:60,1,web-infaq-success');
Route::get('/sumbangan/{year}/{month}/{day}/{infaq:slug}/qr', [InfaqController::class, 'qrCode'])->name('infaq.qr')->middleware('throttle:60,1,web-infaq-qr');

Route::post('/bayarcash/callback', [BayarCashController::class, 'callback'])->name('bayarcash.callback');
Route::post('/bayarcash/direct-debit/callback', [BayarCashController::class, 'directDebitCallback'])->name('bayarcash.direct-debit.callback');
Route::get('/bayarcash/redirect', [BayarCashController::class, 'redirect'])->name('bayarcash.redirect');

Route::post('/doku/callback', [DokuController::class, 'callback'])->name('doku.callback');
Route::match(['get', 'post'], '/doku/redirect', [DokuController::class, 'redirect'])->name('doku.redirect');

Route::get('/senangpay/pay/{payment}', [SenangPayController::class, 'pay'])->name('senangpay.pay');
Route::post('/senangpay/callback', [SenangPayController::class, 'callback'])->name('senangpay.callback');
Route::get('/senangpay/redirect', [SenangPayController::class, 'redirect'])->name('senangpay.redirect');

Route::get('/s/{infaq:slug}', fn (Infaq $infaq) => redirect()->route('infaq.show', [
    'year' => $infaq->year,
    'month' => $infaq->month,
    'day' => $infaq->day,
    'infaq' => $infaq->slug,
], 301))->name('infaq.short');

Route::middleware(['auth', 'verified', 'profile_complete'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'dashboardRedirect'])->name('dashboard');

    Route::get('/admin-unassigned', fn () => Inertia::render('Admin/BranchAdminUnassigned'))
        ->middleware('role:Admin Cawangan')
        ->name('branch-admin.unassigned');

    Route::middleware(['role:Superadmin|Admin|org-admin|Admin Cawangan', 'branch_admin_access'])->group(function () {
        Route::get('/admin/member-letters', [MembershipLetterAdminController::class, 'index'])->name('admin.member-letters.index');
        Route::get('/admin/member-letters/preview/{organization}', [MembershipLetterAdminController::class, 'preview'])->name('admin.member-letters.preview');
        Route::post('/admin/member-letters', [MembershipLetterAdminController::class, 'send'])->name('admin.member-letters.send');
        Route::get('/admin/attendance', [AttendanceController::class, 'adminIndex'])->name('admin.attendance');
        Route::get('/admin/attendance/export/excel', [AttendanceController::class, 'exportExcel'])->name('admin.attendance.export.excel');
        Route::get('/admin/attendance/export/pdf', [AttendanceController::class, 'exportPdf'])->name('admin.attendance.export.pdf');
        Route::get('/admin/attendance/{event}', [AttendanceController::class, 'adminShow'])->name('admin.attendance.show');
        Route::post('/admin/attendance/{event}/scan', [AttendanceController::class, 'scanMember'])->name('admin.attendance.scan');
        Route::post('/admin/attendance/{event}/registrations/{registration}/attendance', [AttendanceController::class, 'toggleAttendance'])->name('admin.attendance.toggle');
        Route::post('/admin/attendance/{event}/bulk', [AttendanceController::class, 'bulkAttendance'])->name('admin.attendance.bulk');
        Route::post('/admin/attendance/{event}/participants', [AttendanceController::class, 'addParticipant'])->name('admin.attendance.participants.store');
        Route::get('/admin/events', [EventController::class, 'adminIndex'])->name('admin.events.index');
        Route::get('/admin/events/create', [EventController::class, 'create'])->name('admin.events.create');
        Route::post('/admin/events', [EventController::class, 'storeAdmin'])->name('admin.events.store');
        Route::get('/admin/events/{event}', [EventController::class, 'showAdmin'])->name('admin.events.show');
        Route::get('/admin/events/{event}/edit', [EventController::class, 'edit'])->name('admin.events.edit');
        Route::put('/admin/events/{event}', [EventController::class, 'updateAdmin'])->name('admin.events.update');
        Route::get('/admin/events/{event}/registrations', [RegistrationController::class, 'adminIndex'])->name('admin.events.registrations');
        Route::get('/admin/events/{event}/registrations/export', [RegistrationController::class, 'exportRegistrations'])->name('admin.events.registrations.export');
        Route::patch('/admin/events/registrations/{registration}/status', [RegistrationController::class, 'updateStatus'])->name('admin.events.registrations.update');
        Route::post('/admin/events/registrations/{registration}/mark-paid', [RegistrationController::class, 'markPaid'])->name('admin.events.registrations.mark-paid');
        Route::get('/admin/dashboard', [DashboardController::class, 'admin'])->name('admin.dashboard');
        Route::get('/admin/dashboard/stats', [DashboardController::class, 'adminStats'])->name('admin.dashboard.stats');
        Route::get('/admin/dashboard/members/{category}', [DashboardController::class, 'adminMembers'])->name('admin.dashboard.members');
        Route::get('/admin/admins', [InformationHubAdminController::class, 'adminManagement'])->name('admin.admins.index');
        Route::post('/admin/admins', [InformationHubAdminController::class, 'storeAdmin'])->name('admin.admins.store');
        Route::get('/admin/jemput-ahli', [RegistrationShareController::class, 'show'])->name('admin.jemput-ahli');
        Route::get('/admin/jemput-ahli/qr.png', [RegistrationShareController::class, 'downloadQr'])->name('admin.jemput-ahli.qr');
        Route::get('/admin/jemput-ahli/poster.png', [RegistrationShareController::class, 'downloadPoster'])->name('admin.jemput-ahli.poster');
        Route::get('/admin/campaigns', [FinancialController::class, 'adminCampaigns'])->name('admin.campaigns.index');
        Route::post('/admin/campaigns', [FinancialController::class, 'storeCampaign'])->name('admin.campaigns.store');
        Route::get('/admin/information-hub/manage', [InformationHubAdminController::class, 'index'])->name('admin.hub.manage');
        Route::patch('/admin/information-hub/members/{user}/ic-number', [InformationHubAdminController::class, 'updateIcNumber'])->name('admin.hub.members.ic.update');
        Route::patch('/admin/information-hub/members/{user}/toggle-active', [InformationHubAdminController::class, 'toggleActive'])->name('admin.hub.members.toggle-active');
        Route::post('/admin/information-hub/members/{user}/activate-account', [InformationHubAdminController::class, 'activateAccount'])->name('admin.hub.members.activate-account');
        Route::post('/admin/information-hub/members/{user}/reset-password', [InformationHubAdminController::class, 'resetPassword'])->name('admin.hub.members.reset-password');
        Route::post('/admin/information-hub/members', [InformationHubAdminController::class, 'storeMember'])->name('superadmin.members.store');
        Route::delete('/admin/information-hub/members/{user}', [InformationHubAdminController::class, 'destroyMember'])->name('admin.hub.members.destroy');
        Route::patch('/admin/information-hub/members/{id}/restore', [InformationHubAdminController::class, 'restoreMember'])->name('admin.hub.members.restore');
        Route::delete('/admin/information-hub/members/{id}/force', [InformationHubAdminController::class, 'forceDeleteMember'])->name('admin.hub.members.force-delete');
        Route::post('/admin/information-hub/members/bulk-delete', [InformationHubAdminController::class, 'bulkDestroyMembers'])->name('admin.hub.members.bulk-destroy');
        Route::get('/admin/information-hub/members/{targetUser}/logs', [InformationHubAdminController::class, 'activityLog'])->name('admin.hub.members.logs')->withTrashed();
        Route::get('/admin/information-hub/members/{targetUser}/programs', [InformationHubAdminController::class, 'memberPrograms'])->name('admin.hub.members.programs')->withTrashed();
        Route::post('/admin/information-hub/members/import-start', [InformationHubAdminController::class, 'importStart'])->name('admin.hub.members.importStart');
        Route::post('/admin/information-hub/members/import-chunk', [InformationHubAdminController::class, 'importChunk'])->name('admin.hub.members.importChunk');
        Route::post('/admin/information-hub/members/import-finish', [InformationHubAdminController::class, 'importFinish'])->name('admin.hub.members.importFinish');
        Route::post('/admin/information-hub/announcements', [InformationHubAdminController::class, 'storeAnnouncement'])->name('admin.hub.announcements.store');
        Route::put('/admin/information-hub/announcements/{announcement}', [InformationHubAdminController::class, 'updateAnnouncement'])->name('admin.hub.announcements.update');
        Route::patch('/admin/information-hub/announcements/{announcement}/pin', [InformationHubAdminController::class, 'togglePinned'])->name('admin.hub.announcements.pin');
        Route::delete('/admin/information-hub/announcements/{announcement}', [InformationHubAdminController::class, 'destroyAnnouncement'])->name('admin.hub.announcements.destroy');
        Route::get('/admin/pustaka/manage', [InformationHubAdminController::class, 'libraryIndex'])->name('admin.library.manage');
        Route::post('/admin/information-hub/library', [InformationHubAdminController::class, 'storeLibraryItem'])->name('admin.hub.library.store');
        Route::put('/admin/information-hub/library/{libraryItem}', [InformationHubAdminController::class, 'updateLibraryItem'])->name('admin.hub.library.update');
        Route::delete('/admin/information-hub/library/{libraryItem}', [InformationHubAdminController::class, 'destroyLibraryItem'])->name('admin.hub.library.destroy');

        // Admin: monitor-only transactions
        Route::get('/admin/transactions', [PaymentController::class, 'orgTransactions'])->name('admin.transactions');
        Route::get('/admin/transactions/export/csv', [PaymentController::class, 'exportCsv'])->name('admin.transactions.export.csv');
        Route::get('/admin/usrah', [UsrahController::class, 'adminIndex'])->name('admin.usrah.index');
        Route::post('/admin/usrah/groups', [UsrahController::class, 'storeGroup'])->name('admin.usrah.groups.store');
        Route::put('/admin/usrah/groups/{usrahGroup}', [UsrahController::class, 'updateGroup'])->name('admin.usrah.groups.update');
        Route::delete('/admin/usrah/groups/{usrahGroup}', [UsrahController::class, 'deleteGroup'])->name('admin.usrah.groups.delete');
        Route::post('/admin/usrah/groups/{usrahGroup}/assign', [UsrahController::class, 'assignMembers'])->name('admin.usrah.groups.assign');
        Route::get('/admin/broadcasts', [BroadcastController::class, 'index'])->name('admin.broadcasts.index');
        Route::post('/admin/broadcasts', [BroadcastController::class, 'store'])->name('admin.broadcasts.store');
        Route::post('/admin/broadcasts/{broadcast}/resend', [BroadcastController::class, 'resend'])->name('admin.broadcasts.resend');
        Route::get('/admin/broadcasts/targets', [BroadcastController::class, 'targets'])->name('admin.broadcasts.targets');
        Route::get('/admin/broadcasts/{broadcast}/logs', [BroadcastController::class, 'logs'])->name('admin.broadcasts.logs');
        // Pendukung (emel bukan ahli) untuk hebahan
        Route::get('/admin/supporters', [SupporterController::class, 'index'])->name('admin.supporters.index');
        Route::get('/admin/supporters/export/excel', [SupporterController::class, 'exportExcel'])->name('admin.supporters.export.excel');
        Route::get('/admin/supporters/export/pdf', [SupporterController::class, 'exportPdf'])->name('admin.supporters.export.pdf');
        Route::post('/admin/supporters', [SupporterController::class, 'store'])->name('admin.supporters.store');
        Route::post('/admin/supporters/import', [SupporterController::class, 'import'])->name('admin.supporters.import');
        Route::post('/admin/supporters/invite', [SupporterController::class, 'invite'])->name('admin.supporters.invite');
        Route::delete('/admin/supporters/{supporter}', [SupporterController::class, 'destroy'])->name('admin.supporters.destroy');
        Route::get('/admin/facilities/manage', [FacilityBookingController::class, 'manageFacilities'])->name('admin.facilities.manage');
        Route::post('/admin/facilities', [FacilityBookingController::class, 'storeFacility'])->name('admin.facilities.store');
        Route::put('/admin/facilities/{facility}', [FacilityBookingController::class, 'updateFacility'])->name('admin.facilities.update');
        Route::delete('/admin/facilities/{facility}', [FacilityBookingController::class, 'destroyFacility'])->name('admin.facilities.destroy');
        Route::get('/admin/facility-bookings', [FacilityBookingController::class, 'adminIndex'])->name('admin.facility-bookings.index');
        Route::patch('/admin/facility-bookings/{facilityBooking}', [FacilityBookingController::class, 'updateStatus'])->name('admin.facility-bookings.update');
        Route::patch('/admin/facility-bookings/{facilityBooking}/pay', [FacilityBookingController::class, 'markPaid'])->name('admin.facility-bookings.pay');
        // Polls / Surveys
        Route::get('/admin/polls', [PollController::class, 'adminIndex'])->name('admin.polls.index');
        Route::get('/admin/polls/create', [PollController::class, 'adminCreate'])->name('admin.polls.create');
        Route::post('/admin/polls', [PollController::class, 'adminStore'])->name('admin.polls.store');
        Route::get('/admin/polls/{poll}', [PollController::class, 'adminEdit'])->name('admin.polls.edit');
        Route::put('/admin/polls/{poll}', [PollController::class, 'adminUpdate'])->name('admin.polls.update');
        Route::delete('/admin/polls/{poll}', [PollController::class, 'adminDestroy'])->name('admin.polls.destroy');
        Route::get('/admin/polls/{poll}/results', [PollController::class, 'adminResults'])->name('admin.polls.results');
        Route::get('/admin/polls/{poll}/export', [PollController::class, 'exportCsv'])->name('admin.polls.export');
        Route::get('/admin/polls/{poll}/qr', [PollController::class, 'adminQr'])->name('admin.polls.qr');
        Route::get('/admin/polls/{poll}/qr.png', [PollController::class, 'adminQrPng'])->name('admin.polls.qr.png');

        Route::get('/admin/info-terkini/manage', [NewsController::class, 'manage'])->name('admin.news.manage');
        Route::post('/admin/info-terkini', [NewsController::class, 'store'])->name('admin.news.store');
        Route::put('/admin/info-terkini/{newsPost}', [NewsController::class, 'update'])->name('admin.news.update');
        Route::delete('/admin/info-terkini/{newsPost}', [NewsController::class, 'destroy'])->name('admin.news.destroy');
        Route::post('/admin/info-terkini/categories', [NewsController::class, 'storeCategory'])->name('admin.news.categories.store');
        Route::delete('/admin/info-terkini/categories/{newsCategory}', [NewsController::class, 'destroyCategory'])->name('admin.news.categories.destroy');

        Route::get('/admin/articles', [ArticleController::class, 'adminIndex'])->name('admin.articles.index');
        Route::get('/admin/articles/create', [ArticleController::class, 'adminCreate'])->name('admin.articles.create');
        Route::post('/admin/articles', [ArticleController::class, 'store'])->name('admin.articles.store');
        Route::get('/admin/articles/{article}/edit', [ArticleController::class, 'adminEdit'])->name('admin.articles.edit');
        Route::put('/admin/articles/{article}', [ArticleController::class, 'update'])->name('admin.articles.update');
        Route::delete('/admin/articles/{article}', [ArticleController::class, 'destroy'])->name('admin.articles.destroy');
        Route::delete('/admin/articles/media/{media}', [ArticleController::class, 'deleteMedia'])->name('admin.articles.media.destroy');
        Route::get('/admin/media-statements', [MediaStatementController::class, 'adminIndex'])->name('admin.media-statements.index');
        Route::get('/admin/media-statements/create', [MediaStatementController::class, 'create'])->name('admin.media-statements.create');
        Route::post('/admin/media-statements', [MediaStatementController::class, 'store'])->name('admin.media-statements.store');
        Route::post('/admin/media-statements/content-image', [MediaStatementController::class, 'uploadContentImage'])->name('admin.media-statements.content-image');
        Route::get('/admin/media-statements/{mediaStatement}/edit', [MediaStatementController::class, 'edit'])->name('admin.media-statements.edit');
        Route::put('/admin/media-statements/{mediaStatement}', [MediaStatementController::class, 'update'])->name('admin.media-statements.update');
        Route::delete('/admin/media-statements/{mediaStatement}', [MediaStatementController::class, 'destroy'])->name('admin.media-statements.destroy');

        // Video management (Admin + Superadmin)
        Route::get('/admin/videos/manage', [VideoController::class, 'manage'])->name('admin.videos.manage');
        Route::post('/admin/videos', [VideoController::class, 'store'])->name('admin.videos.store');
        Route::put('/admin/videos/{video}', [VideoController::class, 'update'])->name('admin.videos.update');
        Route::delete('/admin/videos/{video}', [VideoController::class, 'destroy'])->name('admin.videos.destroy');

        // Popup management (Admin & Superadmin)
        Route::get('/admin/popups', [PopupController::class, 'index'])->name('admin.popups.index');
        Route::post('/admin/popups', [PopupController::class, 'store'])->name('admin.popups.store');
        Route::put('/admin/popups/{popup}', [PopupController::class, 'update'])->name('admin.popups.update');
        Route::delete('/admin/popups/{popup}', [PopupController::class, 'destroy'])->name('admin.popups.destroy');

        // Infaq management (Admin & Superadmin)
        Route::get('/superadmin/infaq', [InfaqController::class, 'manage'])->name('superadmin.infaq.index');
        Route::post('/superadmin/infaq', [InfaqController::class, 'store'])->name('superadmin.infaq.store');
        Route::post('/superadmin/infaq/seed-demo', [InfaqController::class, 'seedDemo'])->name('superadmin.infaq.seed');
        Route::put('/superadmin/infaq/{infaq}', [InfaqController::class, 'update'])->name('superadmin.infaq.update');
        Route::delete('/superadmin/infaq/{infaq}', [InfaqController::class, 'destroy'])->name('superadmin.infaq.destroy');
        Route::get('/superadmin/infaq/{infaq}/qr', [InfaqController::class, 'qrCodeSuperadmin'])->name('superadmin.infaq.qr');
        Route::get('/superadmin/infaq/{infaq}/donors', [InfaqController::class, 'donors'])->name('superadmin.infaq.donors');

        // Donor management
        Route::get('/admin/donors', [DonorController::class, 'index'])->name('admin.donors.index');
        Route::get('/admin/donors/{donor}', [DonorController::class, 'show'])->name('admin.donors.show');

        // Form Builder
        Route::get('/admin/forms', [FormController::class, 'index'])->name('admin.forms.index');
        Route::get('/admin/forms/create', [FormController::class, 'create'])->name('admin.forms.create');
        Route::post('/admin/forms', [FormController::class, 'store'])->name('admin.forms.store');
        Route::get('/admin/forms/{form}/edit', [FormController::class, 'edit'])->name('admin.forms.edit');
        Route::put('/admin/forms/{form}', [FormController::class, 'update'])->name('admin.forms.update');
        Route::delete('/admin/forms/{form}', [FormController::class, 'destroy'])->name('admin.forms.destroy');
        Route::get('/admin/forms/{form}/responses', [FormController::class, 'responses'])->name('admin.forms.responses');
        Route::get('/admin/forms/{form}/export', [FormController::class, 'exportResponses'])->name('admin.forms.export');
        Route::post('/admin/forms/{form}/send', [FormController::class, 'send'])->name('admin.forms.send');
        Route::post('/admin/forms/{form}/send-all-members', [FormController::class, 'sendToAllMembers'])->name('admin.forms.send-all-members');
        Route::get('/admin/forms/{form}/qr', [FormController::class, 'showQr'])->name('admin.forms.qr');
        Route::get('/admin/forms/{form}/qr.png', [FormController::class, 'downloadQrPng'])->name('admin.forms.qr.png');
    });

    // Superadmin-only: fee management + all transactions
    Route::middleware('role:Superadmin')->group(function () {
        Route::get('/superadmin/fees', [PaymentController::class, 'feesConfig'])->name('superadmin.fees.index');
        Route::put('/superadmin/fees/{organization}', [PaymentController::class, 'updateFee'])->name('superadmin.fees.update');
        Route::get('/superadmin/transactions', [PaymentController::class, 'allTransactions'])->name('superadmin.transactions');
        Route::get('/superadmin/transactions/export/csv', [PaymentController::class, 'exportCsv'])->name('superadmin.transactions.export.csv');
        Route::patch('/superadmin/transactions/{payment}', [PaymentController::class, 'updateTransactionStatus'])->name('superadmin.transactions.update');
        Route::get('/superadmin/dashboard-banners', [DashboardBannerController::class, 'index'])->name('superadmin.banners.index');
        Route::get('/superadmin/onboarding', [OnboardingSlideController::class, 'index'])->name('superadmin.onboarding.index');
        // Mesti didaftar sebelum route wildcard {onboardingSlide} supaya
        // "login-branding" tidak ditafsir sebagai ID slide.
        Route::match(['put', 'post'], '/superadmin/onboarding/login-branding', [OnboardingSlideController::class, 'updateLoginBranding'])->name('superadmin.onboarding.login-branding.update');
        // Borang hantar POST + _method=put, jadi kedua-dua verb perlu diterima.
        Route::match(['put', 'post'], '/superadmin/onboarding/{onboardingSlide}', [OnboardingSlideController::class, 'update'])->name('superadmin.onboarding.update');
        Route::delete('/superadmin/onboarding/{onboardingSlide}/media', [OnboardingSlideController::class, 'destroyMedia'])->name('superadmin.onboarding.media.destroy');
        Route::post('/superadmin/dashboard-banners', [DashboardBannerController::class, 'store'])->name('superadmin.banners.store');
        Route::post('/superadmin/dashboard-banners/seed-demo', [DashboardBannerController::class, 'seedDemo'])->name('superadmin.banners.seed');
        Route::put('/superadmin/dashboard-banners/{dashboardBanner}', [DashboardBannerController::class, 'update'])->name('superadmin.banners.update');
        Route::delete('/superadmin/dashboard-banners/{dashboardBanner}', [DashboardBannerController::class, 'destroy'])->name('superadmin.banners.destroy');

        Route::get('/superadmin/audit-log', [SuperadminAuditLogController::class, 'index'])->name('superadmin.audit-log.index');

        Route::get('/superadmin/organizations', [SuperadminOrganizationController::class, 'index'])->name('superadmin.organizations.index');
        Route::put('/superadmin/organizations/{organization}', [SuperadminOrganizationController::class, 'update'])->name('superadmin.organizations.update');
        Route::post('/superadmin/organizations/{organization}/logo', [SuperadminOrganizationController::class, 'updateLogo'])->name('superadmin.organizations.logo.update');
        Route::post('/superadmin/organizations/card-back-default', [SuperadminOrganizationController::class, 'updateCardBackDefault'])->name('superadmin.organizations.card-back-default.update');
        Route::delete('/superadmin/organizations/card-back-default', [SuperadminOrganizationController::class, 'destroyCardBackDefault'])->name('superadmin.organizations.card-back-default.destroy');
        Route::post('/superadmin/organizations/card-front-default', [SuperadminOrganizationController::class, 'updateCardFrontDefault'])->name('superadmin.organizations.card-front-default.update');
        Route::delete('/superadmin/organizations/card-front-default', [SuperadminOrganizationController::class, 'destroyCardFrontDefault'])->name('superadmin.organizations.card-front-default.destroy');
        Route::post('/superadmin/organizations/{organization}/card-front', [SuperadminOrganizationController::class, 'updateCardFront'])->name('superadmin.organizations.card-front.update');
        Route::delete('/superadmin/organizations/{organization}/card-front', [SuperadminOrganizationController::class, 'destroyCardFront'])->name('superadmin.organizations.card-front.destroy');
        Route::post('/superadmin/organizations/{organization}/card-back', [SuperadminOrganizationController::class, 'updateCardBack'])->name('superadmin.organizations.card-back.update');
        Route::delete('/superadmin/organizations/{organization}/card-back', [SuperadminOrganizationController::class, 'destroyCardBack'])->name('superadmin.organizations.card-back.destroy');
        Route::post('/superadmin/organizations/{organization}/letterhead', [SuperadminOrganizationController::class, 'updateLetterhead'])->name('superadmin.organizations.letterhead.update');
        Route::delete('/superadmin/organizations/{organization}/letterhead', [SuperadminOrganizationController::class, 'destroyLetterhead'])->name('superadmin.organizations.letterhead.destroy');
        Route::post('/superadmin/organizations/{organization}/chart', [SuperadminOrganizationController::class, 'storeChartMember'])->name('superadmin.organizations.chart.store');
        Route::put('/superadmin/organizations/{organization}/chart/{member}', [SuperadminOrganizationController::class, 'updateChartMember'])->name('superadmin.organizations.chart.update');
        Route::delete('/superadmin/organizations/{organization}/chart/{member}', [SuperadminOrganizationController::class, 'destroyChartMember'])->name('superadmin.organizations.chart.destroy');
        Route::post('/superadmin/members/{user}/organization', [InformationHubAdminController::class, 'moveOrganization'])->name('superadmin.members.organization.update');

        Route::get('/superadmin/app-settings', [AppSettingsController::class, 'index'])->name('superadmin.app-settings.index');
        Route::post('/superadmin/app-settings/loading-screen', [AppSettingsController::class, 'updateLoadingScreen'])->name('superadmin.app-settings.loading-screen.update');
        Route::delete('/superadmin/app-settings/loading-screen', [AppSettingsController::class, 'removeLoadingScreenGif'])->name('superadmin.app-settings.loading-screen.remove');

        Route::get('/superadmin/settings', [SuperadminSystemSettingController::class, 'index'])->name('superadmin.settings.index');
        Route::post('/superadmin/settings/system-logo', [SuperadminSystemSettingController::class, 'updateSystemLogo'])->name('superadmin.settings.system-logo.update');
        Route::post('/superadmin/settings/splash', [SuperadminSystemSettingController::class, 'updateSplashSetting'])->name('superadmin.settings.splash.update');
        Route::post('/superadmin/settings/admin-contact', [SuperadminSystemSettingController::class, 'updateAdminContact'])->name('superadmin.settings.admin-contact.update');
        Route::post('/superadmin/settings/chatbot-logo', [SuperadminSystemSettingController::class, 'updateChatbotLogo'])->name('superadmin.settings.chatbot-logo.update');
        Route::post('/superadmin/settings/resend-key', [SuperadminSystemSettingController::class, 'updateResendKey'])->name('superadmin.settings.resend-key.update');
        Route::post('/superadmin/settings/onesender', [SuperadminSystemSettingController::class, 'updateOneSender'])->name('superadmin.settings.onesender.update');
        Route::post('/superadmin/settings/mail', [SuperadminSystemSettingController::class, 'updateMailSettings'])->name('superadmin.settings.mail.update');
        Route::post('/superadmin/settings/mail/test', [SuperadminSystemSettingController::class, 'testMail'])->name('superadmin.settings.mail.test');
        Route::post('/superadmin/settings/gemini-key', [SuperadminSystemSettingController::class, 'updateGeminiKey'])->name('superadmin.settings.gemini-key.update');
        Route::post('/superadmin/settings/age-transition', [SuperadminSystemSettingController::class, 'updateAgeTransition'])->name('superadmin.settings.age-transition.update');
        Route::post('/superadmin/settings/app-name', [SuperadminSystemSettingController::class, 'updateAppName'])->name('superadmin.settings.app-name.update');
        Route::post('/superadmin/settings/og-image', [SuperadminSystemSettingController::class, 'updateOgImage'])->name('superadmin.settings.og-image.update');
        Route::post('/superadmin/settings/login-image', [SuperadminSystemSettingController::class, 'updateLoginImage'])->name('superadmin.settings.login-image.update');
        Route::delete('/superadmin/settings/login-image', [SuperadminSystemSettingController::class, 'removeLoginImage'])->name('superadmin.settings.login-image.remove');
        Route::get('/superadmin/email-templates', [EmailTemplateController::class, 'index'])->name('admin.email-templates.index');
        Route::put('/superadmin/email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->name('admin.email-templates.update');
        Route::get('/superadmin/knowledge-base', [KnowledgeBaseController::class, 'index'])->name('admin.knowledge-base.index');
        Route::post('/superadmin/knowledge-base', [KnowledgeBaseController::class, 'store'])->name('admin.knowledge-base.store');
        Route::post('/superadmin/knowledge-base/{knowledgeArticle}', [KnowledgeBaseController::class, 'update'])->name('admin.knowledge-base.update');
        Route::delete('/superadmin/knowledge-base/{knowledgeArticle}', [KnowledgeBaseController::class, 'destroy'])->name('admin.knowledge-base.destroy');

        // Manual Pengguna — muat naik PDF + sasaran peranan (ahli / admin)
        Route::get('/superadmin/manuals', [ManualController::class, 'index'])->name('admin.manuals.index');
        Route::post('/superadmin/manuals', [ManualController::class, 'store'])->name('admin.manuals.store');
        Route::post('/superadmin/manuals/{manual}', [ManualController::class, 'update'])->name('admin.manuals.update');
        Route::delete('/superadmin/manuals/{manual}', [ManualController::class, 'destroy'])->name('admin.manuals.destroy');

        Route::redirect('/superadmin/logo-settings', '/superadmin/organizations');
    });

    Route::middleware('role:Member')->group(function () {
        Route::get('/member/dashboard', [MemberDashboardController::class, 'index'])->name('member.dashboard');
        Route::get('/member/registrations', [RegistrationController::class, 'memberIndex'])->name('member.registrations');
        Route::get('/member/financial/overview', [FinancialController::class, 'memberOverview'])->name('member.financial.overview');
        Route::get('/member/referral', [MemberDashboardController::class, 'referral'])->name('member.referral');
        Route::get('/member/announcements', [InformationHubController::class, 'announcements'])->name('member.announcements');
        Route::post('/member/announcements/{announcement}/react', [InformationHubController::class, 'react'])->name('member.announcements.react');
        Route::post('/member/announcements/{announcement}/read', [InformationHubController::class, 'markRead'])->name('member.announcements.read');
        Route::get('/member/library', [InformationHubController::class, 'library'])->name('member.library');
        Route::get('/member/information-hub', [InformationHubController::class, 'announcements'])->name('member.hub');
        Route::get('/member/usrah', [UsrahController::class, 'myGroup'])->name('member.usrah');
        Route::get('/member/card', [MemberCardController::class, 'show'])->name('member.card');
        Route::get('/member/card/letter', [MemberCardController::class, 'letterPdf'])->name('member.card.letter');
        Route::post('/member/usrah/{usrahGroup}/attendance', [UsrahController::class, 'logAttendance'])->name('member.usrah.attendance.log');
        Route::post('/member/pay-fee', [PaymentController::class, 'payFee'])->name('member.pay.fee');

        // Polls / Surveys
        Route::get('/member/videos', [VideoController::class, 'memberIndex'])->name('member.videos.index');
        Route::get('/polls', [PollController::class, 'index'])->name('member.polls.index');
        Route::get('/polls/{poll}', [PollController::class, 'show'])->name('member.polls.show');
        Route::post('/polls/{poll}/respond', [PollController::class, 'respond'])->name('member.polls.respond');
        Route::get('/polls/{poll}/results', [PollController::class, 'results'])->name('member.polls.results');
    });

    Route::get('/directory', [DirectoryController::class, 'index'])->name('directory.index')->middleware('role:Superadmin|Admin|org-admin');
    Route::get('/info-terkini', [NewsController::class, 'index'])->name('news.index');
    Route::get('/info-terkini/{newsPost}', [NewsController::class, 'show'])->name('news.show');
    Route::post('/info-terkini/{newsPost}/react', [NewsController::class, 'react'])->name('news.react');
    Route::post('/info-terkini/{newsPost}/comments', [NewsController::class, 'storeComment'])->name('news.comments.store');

    // ─── E-Commerce Routes (Inertia, inside dashboard) ───────────────────────
    // Member access: browse products + create/view own orders
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::resource('orders', OrderController::class)->only(['index', 'show', 'store']);
    Route::get('orders/{order}/pay', [OrderController::class, 'pay'])->name('orders.pay');

    // Admin/Superadmin: manage catalog + manage orders
    Route::middleware('role:Admin|Superadmin|org-admin')->group(function () {
        Route::resource('categories', CategoryController::class)->except(['show']);

        // Cawangan (Branch) management — Admin manages own org, Superadmin manages all
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::post('branches/{branch}/logo', [BranchController::class, 'updateLogo'])->name('branches.logo.update');
        Route::delete('branches/{branch}/logo', [BranchController::class, 'deleteLogo'])->name('branches.logo.destroy');
        Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');

        // Branch admin account + setiausaha management

        // Positions management
        Route::get('positions', [PositionController::class, 'index'])->name('positions.index');
        Route::post('positions', [PositionController::class, 'store'])->name('positions.store');
        Route::post('positions/reorder', [PositionController::class, 'reorder'])->name('positions.reorder');
        Route::put('positions/{position}', [PositionController::class, 'update'])->name('positions.update');
        Route::patch('positions/{position}/toggle', [PositionController::class, 'toggleActive'])->name('positions.toggle');
        Route::delete('positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
        Route::get('positions/{position}/members', [PositionController::class, 'members'])->name('positions.members');
        Route::get('positions/{position}/available-members', [PositionController::class, 'availableMembers'])->name('positions.members.available');
        Route::post('positions/{position}/members', [PositionController::class, 'assignMember'])->name('positions.members.assign');
        Route::delete('positions/{position}/members/{user}', [PositionController::class, 'unassignMember'])->name('positions.members.destroy');

        // Finance Dashboard
        Route::get('/admin/finance', [AdminFinanceController::class, 'index'])->name('admin.finance.index');
        Route::get('/admin/finance/member/{targetUser}', [AdminFinanceController::class, 'memberTransactions'])->name('admin.finance.member');
        Route::get('/admin/finance/export/pdf', [AdminFinanceController::class, 'exportPdf'])->name('admin.finance.export.pdf');
        Route::get('/admin/finance/export/excel', [AdminFinanceController::class, 'exportExcel'])->name('admin.finance.export.excel');
        Route::get('/admin/finance/export/csv', [AdminFinanceController::class, 'exportCsv'])->name('admin.finance.export.csv');

        // Yuran ahli dan kemas kini profil ahli kini dikongsi dengan Admin Cawangan
        // dalam kumpulan di bawah (dengan skop cawangan).

        // Bulk branch change
        Route::get('/admin/bulk-branch', [InformationHubAdminController::class, 'bulkBranch'])->name('admin.bulk-branch');
        Route::patch('/admin/members/bulk-branch', [InformationHubAdminController::class, 'bulkBranchUpdate'])->name('admin.members.bulk-branch');
    });

    // Produk & pesanan — Org Admin dan Admin Cawangan (skop cawangan)
    Route::middleware(['role:Admin|Superadmin|org-admin|Admin Cawangan', 'branch_admin_access'])->group(function () {
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::post('orders/{order}/update-status', [OrderController::class, 'updateStatus'])->name('orders.updateStatus');
        Route::post('orders/{order}/request-address', [OrderController::class, 'requestAddress'])->name('orders.requestAddress');
    });

    Route::middleware(['role:Admin|Superadmin|org-admin|Admin Cawangan', 'branch_admin_access'])->group(function () {
        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
    });

    Route::middleware('role:Admin|Superadmin|org-admin')->group(function () {
        Route::post('branches/{branch}/admin-account', [BranchController::class, 'storeAdminAccount'])->name('branches.admin-account.store');
        Route::post('branches/{branch}/admin-account/assign', [BranchController::class, 'assignAdminAccount'])->name('branches.admin-account.assign');
        Route::put('branches/{branch}/admin-account/branches', [BranchController::class, 'syncAdminBranches'])->name('branches.admin-account.branches');
        Route::put('branches/{branch}/admin-account/password', [BranchController::class, 'updateAdminPassword'])->name('branches.admin-account.password');
        Route::delete('branches/{branch}/admin-account', [BranchController::class, 'destroyAdminAccount'])->name('branches.admin-account.destroy');
        Route::post('branches/{branch}/secretaries', [BranchController::class, 'storeSecretary'])->name('branches.secretaries.store');
        Route::delete('branches/{branch}/secretaries/{user}', [BranchController::class, 'destroySecretary'])->name('branches.secretaries.destroy');
    });

    Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');

    // Yuran ahli + kemas kini profil ahli — Org Admin, Branch Admin (skop cawangan)
    Route::middleware(['role:Admin|Superadmin|org-admin|Admin Cawangan', 'branch_admin_access'])->group(function () {
        Route::get('/admin/fees/members', [MemberFeeController::class, 'index'])->name('admin.fees.members');
        Route::get('/admin/fees/members/payments/{targetUser}', [MemberFeeController::class, 'paymentHistory'])->name('admin.fees.members.payments');
        Route::get('/admin/fees/members/logs/{targetUser}', [MemberFeeController::class, 'activityLog'])->name('admin.fees.members.logs');
        Route::get('/admin/fees/members/fee-detail/{targetUser}/{membershipFee}', [MemberFeeController::class, 'feeDetail'])->name('admin.fees.members.fee-detail');
        Route::post('/admin/fees/members/fee-update/{targetUser}/{membershipFee}', [MemberFeeController::class, 'updateMemberFee'])->name('admin.fees.members.fee-update');
        Route::post('/admin/fees/members/generate', [MemberFeeController::class, 'generateFees'])->name('admin.fees.members.generate');
        Route::get('/admin/fees/members/receipt/{payment}', [MemberFeeController::class, 'downloadReceipt'])->name('admin.fees.members.receipt');
        Route::post('/admin/fees/members/reverse/{payment}', [MemberFeeController::class, 'reversePayment'])->name('admin.fees.members.reverse');
        Route::get('/admin/fees/members/import/template', [MemberFeeController::class, 'downloadTemplate'])->name('admin.fees.members.import.template');
        Route::post('/admin/fees/members/manual-pay', [MemberFeeController::class, 'manualPayment'])->name('admin.fees.members.manual-pay');
        Route::post('/admin/fees/members/import/preview', [MemberFeeController::class, 'previewImport'])->name('admin.fees.members.import.preview');
        Route::post('/admin/fees/members/import/process', [MemberFeeController::class, 'processImport'])->name('admin.fees.members.import.process');
        Route::get('/admin/fees/members/export/csv', [MemberFeeController::class, 'exportCsv'])->name('admin.fees.members.export.csv');
        Route::get('/admin/fees/members/export/excel', [MemberFeeController::class, 'exportExcel'])->name('admin.fees.members.export.excel');
        Route::get('/admin/fees/members/export/pdf', [MemberFeeController::class, 'exportPdf'])->name('admin.fees.members.export.pdf');
        Route::post('/admin/fees/members/{targetUser}/life-member', [MemberFeeController::class, 'toggleLifeMember'])->name('admin.fees.members.life-member');
        Route::post('/admin/fees/members/{targetUser}/exempted', [MemberFeeController::class, 'markExempted'])->name('admin.fees.members.exempted');

        Route::patch('/admin/members/{user}/update', [InformationHubAdminController::class, 'updateMember'])->name('admin.members.update');
    });

    // Branch change requests — hanya admin organisasi/superadmin boleh proses.
    Route::middleware('role:Admin|Superadmin|org-admin')->group(function () {
        Route::get('branch-change-requests', [BranchChangeRequestController::class, 'index'])->name('branch-change-requests.index');
        Route::post('branch-change-requests/bulk-approve', [BranchChangeRequestController::class, 'approveBulk'])->name('branch-change-requests.bulk-approve');
        Route::post('branch-change-requests/{branchChangeRequest}/approve', [BranchChangeRequestController::class, 'approve'])->name('branch-change-requests.approve');
        Route::post('branch-change-requests/{branchChangeRequest}/reject', [BranchChangeRequestController::class, 'reject'])->name('branch-change-requests.reject');
    });

    Route::get('/admin/member-movements', [BranchChangeRequestController::class, 'movements'])
        ->middleware(['role:Admin Cawangan', 'branch_admin_access'])
        ->name('admin.member-movements.index');

    // Member export + laporan cawangan — Org Admin, Branch Admin
    Route::middleware('role:Admin|Superadmin|org-admin|Admin Cawangan')->group(function () {
        Route::get('/admin/members/export', [ExportController::class, 'exportMembers'])->name('admin.members.export');
        Route::get('/admin/members/export/states', [ExportController::class, 'exportMembersByState'])->name('admin.members.export.states');
        Route::get('/admin/branch-report', [BranchReportController::class, 'index'])->name('admin.branch-report.index');
        Route::get('/admin/branch-report/export', [BranchReportController::class, 'export'])->name('admin.branch-report.export');
        Route::get('/admin/program-report', [ProgramReportController::class, 'index'])->name('admin.program-report.index');
        Route::get('/admin/program-report/export/csv', [ProgramReportController::class, 'exportCsv'])->name('admin.program-report.export.csv');
        Route::get('/admin/program-report/export/pdf', [ProgramReportController::class, 'exportPdf'])->name('admin.program-report.export.pdf');
    });
});

// ─── MyWAP Mall — Akses Awam ────────────────────────────────────────────────
Route::group(['prefix' => 'mall', 'middleware' => ['throttle:60,1,web-mall']], function () {
    Route::get('/', [ProductController::class, 'index'])->name('mall.index');
    Route::get('/cart', [CartController::class, 'index'])->name('mall.cart');
    Route::post('/checkout', [OrderController::class, 'checkout'])->name('mall.checkout');

    // Signed so guests can open their own receipt while sequential order IDs
    // cannot be enumerated to read other buyers' names, phones and addresses.
    // Logged-in owners and admins are let through by the controller instead.
    Route::get('/orders/{order}', [OrderController::class, 'showPublic'])
        ->name('mall.order.show');
    Route::get('/orders/{order}/address', [OrderController::class, 'editAddress'])
        ->name('mall.order.address.edit');
    Route::post('/orders/{order}/address', [OrderController::class, 'updateAddress'])
        ->name('mall.order.address.update');

    // Greedy catch-all: must stay last so it cannot shadow the routes above.
    Route::get('/{product}', [ProductController::class, 'show'])->name('mall.show');
});

// ─── Perkhidmatan/Fasiliti — Tempahan Awam (termasuk org luar) ───────────────
Route::group(['middleware' => ['throttle:60,1,web-facilities']], function () {
    Route::get('/perkhidmatan', [FacilityBookingController::class, 'index'])->name('member.facilities.index');
    Route::get('/perkhidmatan/{facility}', [FacilityBookingController::class, 'show'])->name('member.facilities.show');
    Route::post('/perkhidmatan/{facility}/book', [FacilityBookingController::class, 'store'])->name('member.facilities.book');
});

// ─── Chatbot API ─────────────────────────────────────────────────────────────
Route::post('/api/chat', [ChatController::class, 'send'])
    ->name('api.chat.send')
    ->middleware('throttle:30,1,web-chat');

// ─── Public Forms ─────────────────────────────────────────────────────────
Route::group(['middleware' => ['throttle:60,1,web-forms']], function () {
    Route::get('/borang/{token}', [FormController::class, 'publicShow'])->name('forms.public');
    Route::post('/borang/{token}', [FormController::class, 'publicSubmit'])->name('forms.public.submit');
});

// ─── Public Event Registration (bukan ahli, tanpa login) ───────────────────
Route::group(['middleware' => ['throttle:60,1,web-event-registration']], function () {
    Route::get('/daftar/{token}', [RegistrationController::class, 'publicCreate'])->name('events.register.public');
    Route::post('/daftar/{token}', [RegistrationController::class, 'publicStore'])->name('events.register.public.store');
    // Halaman terima kasih — akses public (tetamu & ahli). Kaedah `success()` sendiri
    // memastikan hanya pemilik pendaftaran boleh lihat.
    Route::get('/registrations/{registration:registration_no}/success', [RegistrationController::class, 'success'])->name('registrations.success');
});

// ─── QR Kehadiran (SATU QR Event — ahli & bukan ahli) ──────────────────────
Route::group(['middleware' => ['throttle:120,1,web-event-attendance']], function () {
    Route::match(['get', 'post'], '/events/{id}/attend/{token}', [AttendanceController::class, 'scan'])
        ->name('events.attend');
    Route::post('/events/{id}/attend/{token}/identify', [AttendanceController::class, 'guestIdentify'])
        ->name('events.attend.identify');
    Route::post('/events/{id}/attend/{token}/walk-in', [AttendanceController::class, 'guestWalkIn'])
        ->name('events.attend.walkin');
});

// ─── Public Poll Feedback (program poster QR) ────────────────────────────────
Route::group(['middleware' => ['throttle:60,1,web-polls']], function () {
    Route::get('/polls/public/{poll}', [PollController::class, 'publicShow'])
        ->name('polls.public.show');
    Route::post('/polls/public/{poll}', [PollController::class, 'publicRespond'])
        ->name('polls.public.respond');
});

// ─── Program / Acara — Lihat Awam (tanpa login) ─────────────────────────────
Route::group(['middleware' => ['throttle:60,1,web-events']], function () {
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::get('/events/{event:slug}', [EventController::class, 'show'])->name('events.show');
    // Info organisasi boleh dilihat oleh semua (termasuk tetamu).
    Route::get('/info-organisasi', [OrganizationInfoController::class, 'show'])->name('org.info');
    Route::get('/events/{event}/share-qr/download', [EventController::class, 'downloadShareQr'])
        ->name('events.share-qr.download');
});

// ─── Authenticated Member Routes ─────────────────────────────────────────────

Route::middleware('auth')->group(function () {

    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    // Force profile update flow (intentionally outside profile_complete middleware blocking)
    Route::get('/member/complete-profile', [ProfileController::class, 'completeProfile'])->name('member.complete-profile');
    Route::post('/member/complete-profile', [ProfileController::class, 'storeCompleteProfile'])->name('member.complete-profile.store');

    // Wajib tukar kata laluan sementara. Diletak di luar kumpulan profile_complete
    // supaya pengguna tidak tersangkut pada halaman profile.
    Route::get('/profile/change-password', [ProfileController::class, 'forcePasswordChange'])->name('profile.change-password');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/journey', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/branch-change', [ProfileController::class, 'requestBranchChange'])->name('profile.branch-change');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Pembatalan akaun (member area) — untuk pematuhan Play Store
    Route::get('/akaun/pembatalan', fn () => inertia('AccountCancellation'))->name('account.cancellation');

    // Events — RSVP kekal memerlukan login
    Route::post('/events/{event}/rsvp', [EventController::class, 'rsvp'])->name('events.rsvp');

    // Registration Event — daftar oleh ahli
    Route::get('/events/{event:slug}/daftar/{form}', [RegistrationController::class, 'create'])->name('events.register');
    Route::post('/events/{event:slug}/daftar/{form}', [RegistrationController::class, 'store'])->name('events.register.store');

    // ─── Admin / Staff Only ──────────────────────────────────────────────────
    Route::middleware('role:Admin|Superadmin|org-admin')->group(function () {
        Route::post('/events', [EventController::class, 'store'])->name('events.store');
        Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
        Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
        Route::get('/events/{event}/qr', [EventController::class, 'showQr'])
            ->name('events.qr');
        Route::get('/events/{event}/qr/download', [EventController::class, 'downloadQr'])
            ->name('events.qr.download');
        Route::get('/events/{event}/qr/print', [EventController::class, 'printQr'])
            ->name('events.qr.print');
        Route::get('/events/{event}/print', [EventController::class, 'printAttendance'])
            ->name('events.print');
    });

    // ─── Info Organisasi — pengurusan (Admin/Superadmin sahaja) ─────────────
    Route::middleware('role:Admin|Superadmin|org-admin')->group(function () {
        Route::put('/info-organisasi', [OrganizationInfoController::class, 'updateDescription'])->name('org.info.update');
        Route::post('/info-organisasi/carta', [OrganizationInfoController::class, 'storeChartMember'])->name('org.chart.store');
        Route::put('/info-organisasi/carta/{member}', [OrganizationInfoController::class, 'updateChartMember'])->name('org.chart.update');
        Route::delete('/info-organisasi/carta/{member}', [OrganizationInfoController::class, 'destroyChartMember'])->name('org.chart.destroy');
    });
});

require __DIR__.'/auth.php';
