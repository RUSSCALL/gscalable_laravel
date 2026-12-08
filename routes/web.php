<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\JobAlertController;
use App\Http\Controllers\JobApplicantController;
use App\Http\Controllers\ApplicantAccountController;
use App\Http\Controllers\ApplicantDashboardController;
use App\Http\Controllers\AuthRedirectsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\UserRoleController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/contract_vehicles' , function() {
    return view('contract-vehicles');
})->name('contract_vehicles');

Route::get('/privacy', function() {
    return view('privacy');
})->name('privacy');

Route::get('/terms', function() {
    return view('terms');
})->name('terms');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');



Route::get('/auth_redirect' , [AuthRedirectsController::class, 'index'])->middleware(['auth' , 'verified'])->name('auth.redirect');

// Applicant dashboard — read-only view of their own applications.
Route::get('/dashboard', [ApplicantDashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'can:user-is-an-applicant'])
    ->name('applicant.dashboard');


// Admin Routes
Route::middleware(['auth' , 'verified' , 'can:user-is-admin'])->group(function(){
    Route::get('/admin_dashboard', [AdminController::class, 'index'])->name('AdminDashboard');
    Route::get('/job_listings', [AdminController::class, 'listings'])->name('jobListings');

    Route::get('/jobs/create', [AdminController::class, 'create'])->name('jobs.create');
    Route::post('/jobs/preview', [AdminController::class, 'preview'])->name('jobs.preview');
    Route::post('/jobs/{id}/preview', [AdminController::class, 'preview'])->name('jobs.preview.existing');
    Route::post('/jobs', [AdminController::class, 'store'])->name('jobs.store');
    Route::get('/jobs/{id}', [AdminController::class, 'show'])->name('jobs.show');
    Route::get('/jobs/{id}/edit', [AdminController::class, 'edit'])->name('jobs.edit');
    Route::put('/jobs/{id}', [AdminController::class, 'update'])->name('jobs.update');
    Route::delete('/jobs/{id}', [AdminController::class, 'destroy'])->name('jobs.destroy');
    
    // Job status changes
    Route::put('/jobs/{id}/publish', [AdminController::class, 'publish'])->name('jobs.publish');
    Route::put('/jobs/{id}/unpublish', [AdminController::class, 'unpublish'])->name('jobs.unpublish');

    // Job alerts: read-only list plus ?export=csv.
    Route::get('/admin/job-alerts', [AdminController::class, 'jobAlerts'])->name('admin.job-alerts');

    Route::get('/admin/applicants', [Admin\ApplicantController::class, 'index'])->name('admin.applicants.index');
    Route::get('/admin/applicants/{application}', [Admin\ApplicantController::class, 'show'])->name('admin.applicants.show');
    Route::put('/admin/applicants/{application}/status', [Admin\ApplicantController::class, 'updateStatus'])->name('admin.applicants.status');
    // {file} is "resume", "cover-letter" or an attachment id; files are private and only ever served through here.
    Route::get('/admin/applicants/{application}/download/{file}', [Admin\ApplicantController::class, 'download'])
        ->where('file', 'resume|cover-letter|[0-9]+')
        ->name('admin.applicants.download');

    Route::get('/admin/messages', [Admin\MessageController::class, 'index'])->name('admin.messages.index');
    Route::post('/admin/applicants/{application}/messages', [Admin\MessageController::class, 'store'])->name('admin.messages.store');

    Route::get('/admin/interviews', [Admin\InterviewController::class, 'index'])->name('admin.interviews.index');
    Route::post('/admin/interviews', [Admin\InterviewController::class, 'store'])->name('admin.interviews.store');
    Route::put('/admin/interviews/{interview}', [Admin\InterviewController::class, 'update'])->name('admin.interviews.update');

    Route::get('/admin/onboarding', [Admin\OnboardingController::class, 'index'])->name('admin.onboarding.index');
    Route::put('/admin/onboarding/{application}/{task}', [Admin\OnboardingController::class, 'toggle'])->name('admin.onboarding.toggle');

    Route::get('/admin/reports', [Admin\ReportController::class, 'index'])->name('admin.reports.index');

    Route::get('/admin/settings', [Admin\SettingsController::class, 'edit'])->name('admin.settings');
    Route::put('/admin/settings', [Admin\SettingsController::class, 'update'])->name('admin.settings.update');

});

// Approver Routes: the Approver and HR roles review everyone's timesheets, their own included.
Route::middleware(['auth', 'verified', 'can:user-is-approver'])->group(function () {
    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::get('/approvals/timesheets', [ApprovalController::class, 'timesheets'])->name('approvals.timesheets.index');
    Route::post('/approvals/timesheets/approve', [ApprovalController::class, 'approveMany'])->name('approvals.timesheets.approve-many');
    Route::get('/approvals/timesheets/{timesheet}', [ApprovalController::class, 'show'])->whereNumber('timesheet')->name('approvals.timesheets.show');
    Route::put('/approvals/timesheets/{timesheet}/approve', [ApprovalController::class, 'approve'])->whereNumber('timesheet')->name('approvals.timesheets.approve');
    Route::put('/approvals/timesheets/{timesheet}/return', [ApprovalController::class, 'returnToEmployee'])->whereNumber('timesheet')->name('approvals.timesheets.return');
    Route::post('/approvals/reminders', [ApprovalController::class, 'remind'])->name('approvals.reminders.store');
    Route::post('/approvals/reminders/all', [ApprovalController::class, 'remindAll'])->name('approvals.reminders.all');
});

// Staff Routes: everyone who fills in timesheets. Timesheets, plus the profile and bell they all share.
Route::middleware(['auth', 'verified', 'can:user-is-staff'])->group(function () {
    Route::get('/timesheets/time-zone', [TimesheetController::class, 'timezone'])->name('timesheets.timezone');

    Route::middleware('timezone.chosen')->group(function () {
        Route::get('/timesheets', [TimesheetController::class, 'index'])->name('timesheets.index');
        Route::get('/timesheets/current', [TimesheetController::class, 'current'])->name('timesheets.current');
        // {week} is any date in the week; the page itself always lives at that week's Monday.
        Route::get('/timesheets/week/{week}', [TimesheetController::class, 'show'])
            ->where('week', '\d{4}-\d{2}-\d{2}')
            ->name('timesheets.week');
        Route::put('/timesheets/week/{week}', [TimesheetController::class, 'update'])
            ->where('week', '\d{4}-\d{2}-\d{2}')
            ->name('timesheets.update');
        Route::post('/timesheets/week/{week}/withdraw', [TimesheetController::class, 'withdraw'])
            ->where('week', '\d{4}-\d{2}-\d{2}')
            ->name('timesheets.withdraw');
    });

    Route::get('/admin/profile', [Admin\ProfileController::class, 'edit'])->name('admin.profile');
    Route::put('/admin/profile', [Admin\ProfileController::class, 'update'])->name('admin.profile.update');
    Route::put('/admin/profile/password', [Admin\ProfileController::class, 'updatePassword'])->name('admin.profile.password');
    Route::put('/admin/profile/time-zone', [Admin\ProfileController::class, 'updateTimezone'])->name('admin.profile.timezone');

    Route::get('/admin/notifications', [Admin\NotificationController::class, 'index'])->name('admin.notifications.index');
    Route::post('/admin/notifications/read-all', [Admin\NotificationController::class, 'readAll'])->name('admin.notifications.read-all');
    Route::post('/admin/notifications/{notification}/open', [Admin\NotificationController::class, 'open'])->name('admin.notifications.open');
    Route::delete('/admin/notifications', [Admin\NotificationController::class, 'clear'])->name('admin.notifications.clear');
});

// SuperAdmin Routes: granting and removing admin access.
Route::middleware(['auth', 'verified', 'can:user-is-superadmin'])->group(function () {
    Route::get('/admin/roles', [UserRoleController::class, 'index'])->name('admin.roles');
    Route::put('/admin/roles/{user}', [UserRoleController::class, 'update'])->name('admin.roles.update');
});


/*
|--------------------------------------------------------------------------
| Careers (applicant-facing)
|--------------------------------------------------------------------------
| Everything applicant-facing lives under /careers/*. The board handles its
| own filtering from the query string, so there is no separate search route.
*/
Route::get('/careers', [JobApplicantController::class, 'index'])->name('careers');

// Declared before /careers/{slug} so the wildcard cannot swallow it.
Route::post('/careers/claim-account', [ApplicantAccountController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('careers.claim');

// Job alerts. Declared before /careers/{slug} for the same reason as the
// claim route -- the wildcard would otherwise match "job-alerts" as a slug.
Route::post('/careers/job-alerts', [JobAlertController::class, 'subscribe'])
    ->middleware(['throttle:6,1', 'turnstile:job-alerts'])
    ->name('careers.alerts.subscribe');
Route::get('/careers/job-alerts/confirm/{token}', [JobAlertController::class, 'confirm'])
    ->middleware('throttle:20,1')
    ->where('token', '[a-f0-9]{64}')
    ->name('careers.alerts.confirm');
Route::get('/careers/job-alerts/unsubscribe/{token}', [JobAlertController::class, 'unsubscribe'])
    ->middleware('throttle:20,1')
    ->where('token', '[a-f0-9]{64}')
    ->name('careers.alerts.unsubscribe');

Route::get('/careers/{slug}', [JobApplicantController::class, 'show'])->name('careers.show');

// Applying is open to guests: an account is offered after the fact, never
// required to apply. Throttled as a backstop the honeypot cannot provide.
Route::get('/careers/{slug}/apply', [JobApplicantController::class, 'apply'])->name('careers.apply');
Route::post('/careers/{slug}/apply', [JobApplicantController::class, 'store'])
    ->middleware(['throttle:10,1', 'turnstile'])
    ->name('careers.apply.store');
Route::get('/careers/{slug}/applied', [JobApplicantController::class, 'applied'])->name('careers.applied');

// Legacy URLs — keep old links, bookmarks and inbound SEO alive.
Route::permanentRedirect('/applicantjobs/search', '/careers');
Route::get('/applicantjobs/{slug}', function ($slug) {
    return redirect()->route('careers.show', $slug, 301);
});
Route::get('/jobs/{slug}/apply', function ($slug) {
    return redirect()->route('careers.apply', $slug, 301);
})->where('slug', '[A-Za-z][A-Za-z0-9\-]*');