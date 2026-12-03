<?php

use App\Controllers\AdminController;
use App\Controllers\ApplicationController;
use App\Controllers\AuthController;
use App\Controllers\AnnouncementController;
use App\Controllers\AvailabilityController;
use App\Controllers\AvatarController;
use App\Controllers\RouteController;
use App\Controllers\DisciplineController;
use App\Controllers\MessageController;
use App\Controllers\DocumentController;
use App\Controllers\EmployerController;
use App\Controllers\JobController;
use App\Controllers\NotificationController;
use App\Controllers\OtpController;
use App\Controllers\PasswordController;
use App\Controllers\ProfileController;
use App\Controllers\ReportController;
use App\Core\Route;

/*
| KitaKita API routes. Every route below starts with /api.
|
|   auth            = must be logged in (authentication)
|   role            = logged in, any role
|   role:admin      = must be logged in AND have that role (authorization)
|   api.guard       = refuses requests from other websites / non-JSON forms
|   api.envelope    = wraps results as { ok: true, data: ... }
|
| Requests that change data (POST, PUT, DELETE) must also carry the CSRF token (X-CSRF-Token header).
| List them all with:  php bin/routes.php
*/

Route::pattern('id', '[0-9]{1,10}');

Route::group('/api', ['api.guard', 'api.envelope'], function () {

    // CSRF token for this browser (the page sends it back in the X-CSRF-TOKEN header).
    Route::get('/auth/csrf', [AuthController::class, 'csrf']);

    // An uploaded document (COR, ID...). Only the owner, admins and employers the job seeker applied to.
    Route::get('/documents/{id}', [DocumentController::class, 'show'])->middleware(['auth', 'role']);

    // --- profile pictures ---
    Route::post('/me/avatar', [AvatarController::class, 'store'])->middleware(['auth', 'role']);       // multipart: file
    Route::delete('/me/avatar', [AvatarController::class, 'destroy'])->middleware(['auth', 'role']);
    Route::get('/avatars/{id}', [AvatarController::class, 'show'])->middleware(['auth', 'role:+suspended']);

    // --- system / lookups (no login) ---
    Route::get('/health', [ProfileController::class, 'health']);
    Route::get('/categories', [ProfileController::class, 'categories']);
    Route::get('/skills', [ProfileController::class, 'skills']);

    // --- accounts ---
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::get('/auth/check-email', [AuthController::class, 'checkEmail']);   // live checks for the sign-up form
    Route::get('/auth/check-mobile', [AuthController::class, 'checkMobile']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    // --- SMS OTP (only for an account waiting for mobile verification) ---
    Route::get('/auth/otp/status', [OtpController::class, 'otpStatus']);
    Route::post('/auth/otp/verify', [OtpController::class, 'otpVerify']);
    Route::post('/auth/otp/resend', [OtpController::class, 'otpResend']);
    Route::post('/auth/otp/change-mobile', [OtpController::class, 'otpChangeMobile']);
    Route::post('/auth/otp/change-email', [OtpController::class, 'otpChangeEmail']);   // when codes go by e-mail
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me'])->middleware(['auth', 'role:+suspended']);
    Route::post('/me/password/code', [PasswordController::class, 'changeCode'])->middleware(['auth', 'role']);   // e-mails the code
    Route::post('/me/password', [PasswordController::class, 'changePassword'])->middleware(['auth', 'role']);    // { otp, new_password }
    Route::get('/me/profile', [ProfileController::class, 'profileGet'])->middleware(['auth', 'role']);
    Route::put('/me/profile', [ProfileController::class, 'profileUpdate'])->middleware(['auth', 'role:student,employer']);
    Route::post('/me/documents', [ProfileController::class, 'documentUpload'])->middleware(['auth', 'role:student,employer']);   // multipart: doc_type + file
    Route::get('/students/{id}', [ProfileController::class, 'studentProfile'])->middleware(['auth', 'role:employer,admin']);   // full job seeker profile (employer/admin)
    Route::get('/me/notifications', [NotificationController::class, 'notifications'])->middleware(['auth', 'role:+suspended']);
    Route::post('/me/notifications/read', [NotificationController::class, 'notificationsRead'])->middleware(['auth', 'role:+suspended']);

    // --- forgot password: e-mail a code -> check the code -> set a new password ---
    Route::post('/auth/password/forgot', [PasswordController::class, 'passwordForgot']);
    Route::post('/auth/password/resend', [PasswordController::class, 'passwordResend']);
    Route::post('/auth/password/verify', [PasswordController::class, 'passwordVerify']);
    Route::post('/auth/password/reset', [PasswordController::class, 'passwordReset']);

    // --- jobs ---
    Route::get('/jobs', [JobController::class, 'jobsList'])->middleware(['auth', 'role']);
    Route::get('/jobs/provinces', [JobController::class, 'jobProvinces'])->middleware(['auth', 'role']);
    Route::post('/jobs', [JobController::class, 'jobCreate'])->middleware(['auth', 'role:employer']);
    Route::get('/jobs/{id}/route', [RouteController::class, 'show'])->middleware(['auth', 'role:student'])->where('id', '[0-9]+');
    Route::get('/jobs/{id}', [JobController::class, 'jobGet'])->middleware(['auth', 'role']);
    Route::put('/jobs/{id}', [JobController::class, 'jobUpdate'])->middleware(['auth', 'role:employer']);
    Route::delete('/jobs/{id}', [JobController::class, 'jobDelete'])->middleware(['auth', 'role:employer']);
    Route::post('/jobs/{id}/close', [JobController::class, 'jobClose'])->middleware(['auth', 'role:employer']);
    Route::post('/jobs/{id}/reopen', [JobController::class, 'jobReopen'])->middleware(['auth', 'role:employer']);
    Route::post('/jobs/{id}/apply', [JobController::class, 'jobApply'])->middleware(['auth', 'role:student']);

    // --- applications ---
    Route::get('/me/applications', [ApplicationController::class, 'myApplications'])->middleware(['auth', 'role:student']);
    Route::post('/applications/{id}/withdraw', [ApplicationController::class, 'applicationWithdraw'])->middleware(['auth', 'role:student']);
    Route::post('/applications/{id}/accept', [ApplicationController::class, 'applicationAccept'])->middleware(['auth', 'role:employer']);
    Route::post('/applications/{id}/reject', [ApplicationController::class, 'applicationReject'])->middleware(['auth', 'role:employer']);
    Route::post('/applications/{id}/complete', [ApplicationController::class, 'applicationComplete'])->middleware(['auth', 'role:employer']);
    Route::post('/applications/{id}/checkin', [ApplicationController::class, 'applicationCheckin'])->middleware(['auth', 'role:student']);
    Route::post('/applications/{id}/checkout', [ApplicationController::class, 'applicationCheckout'])->middleware(['auth', 'role:student']);
    Route::get('/me/shifts', [ApplicationController::class, 'myShifts'])->middleware(['auth', 'role:student']);
    Route::post('/applications/{id}/rating', [ApplicationController::class, 'applicationRate'])->middleware(['auth', 'role:student,employer']);

    // --- employer ---
    Route::get('/employer/dashboard', [EmployerController::class, 'employerDashboard'])->middleware(['auth', 'role:employer']);
    Route::get('/employer/jobs', [EmployerController::class, 'employerJobs'])->middleware(['auth', 'role:employer']);
    Route::get('/employer/applicants', [EmployerController::class, 'employerApplicants'])->middleware(['auth', 'role:employer']);

    // --- reports ---
    Route::post('/reports', [ReportController::class, 'reportCreate'])->middleware(['auth', 'role:student,employer']);

    // --- messages (job seeker <-> employer of one application) ---
    Route::get('/conversations', [MessageController::class, 'conversations'])->middleware(['auth', 'role:student,employer']);
    Route::get('/applications/{id}/messages', [MessageController::class, 'index'])->middleware(['auth', 'role:student,employer']);
    Route::post('/applications/{id}/messages', [MessageController::class, 'store'])->middleware(['auth', 'role:student,employer']);

    // --- weekly availability (job seeker) ---
    Route::get('/me/availability', [AvailabilityController::class, 'show'])->middleware(['auth', 'role:student']);
    Route::put('/me/availability', [AvailabilityController::class, 'update'])->middleware(['auth', 'role:student']);

    // --- account standing: warnings, strikes, appeals ---
    Route::get('/me/strikes', [DisciplineController::class, 'mine'])->middleware(['auth', 'role:student,employer,+suspended']);
    Route::post('/me/appeals', [DisciplineController::class, 'appeal'])->middleware(['auth', 'role:student,employer,+suspended']);
    Route::get('/announcements', [AnnouncementController::class, 'mine'])->middleware(['auth', 'role:student,employer']);

    // --- admin: discipline, announcements, activity log ---
    Route::post('/admin/users/{id}/strikes', [DisciplineController::class, 'issue'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/strikes', [DisciplineController::class, 'adminIndex'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/flags', [DisciplineController::class, 'flags'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/flags/{id}/dismiss', [DisciplineController::class, 'flagDismiss'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/flags/{id}/action', [DisciplineController::class, 'flagAction'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/strikes/{id}/revoke', [DisciplineController::class, 'revoke'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/appeals', [DisciplineController::class, 'appeals'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/appeals/{id}/approve', [DisciplineController::class, 'approve'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/appeals/{id}/reject', [DisciplineController::class, 'reject'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/announcements', [AnnouncementController::class, 'index'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/announcements', [AnnouncementController::class, 'store'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/activity', [AnnouncementController::class, 'activity'])->middleware(['auth', 'role:admin']);

    // --- admin ---
    Route::get('/admin/stats', [AdminController::class, 'adminStats'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/employers', [AdminController::class, 'adminEmployers'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/employers/{id}/approve', [AdminController::class, 'adminEmployerApprove'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/employers/{id}/reject', [AdminController::class, 'adminEmployerReject'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/students', [AdminController::class, 'adminStudents'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/students/{id}/approve', [AdminController::class, 'adminStudentApprove'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/students/{id}/reject', [AdminController::class, 'adminStudentReject'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/applications', [AdminController::class, 'adminApplications'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/reports', [AdminController::class, 'adminReports'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/reports/{id}/dismiss', [AdminController::class, 'adminReportDismiss'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/reports/{id}/remove-job', [AdminController::class, 'adminReportRemoveJob'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/reports/{id}/suspend-user', [AdminController::class, 'adminReportSuspend'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/reports/{id}/warn', [AdminController::class, 'adminReportWarn'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/reports/{id}/strike', [AdminController::class, 'adminReportStrike'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/users', [AdminController::class, 'adminUsers'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/users/{id}/suspend', [AdminController::class, 'adminUserSuspend'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/users/{id}/reactivate', [AdminController::class, 'adminUserReactivate'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/users/{id}', [AdminController::class, 'adminUserDetail'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/users/{id}/unlock', [AdminController::class, 'adminUserUnlock'])->middleware(['auth', 'role:admin']);
    Route::get('/admin/jobs', [AdminController::class, 'adminJobs'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/jobs/{id}/remove', [AdminController::class, 'adminJobRemove'])->middleware(['auth', 'role:admin']);
    Route::post('/admin/jobs/{id}/restore', [AdminController::class, 'adminJobRestore'])->middleware(['auth', 'role:admin']);
});
