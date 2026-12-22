<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\PlannerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProviderPageController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StudyController;
use App\Http\Controllers\UsageController;
use App\Http\Middleware\PrivilegedSession;
use App\Http\Middleware\Student;
use App\VisitorPresence;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Route;

Route::post('/visitor-presence', VisitorPresence::class)->middleware('throttle:30,1,presence')->name('presence');
Route::get('/providers', [ProviderPageController::class, 'index'])->name('providers');
Route::post('/provider-pages/{key}/visit', [ProviderPageController::class, 'leave'])->middleware('throttle:30,1,provider')->name('provider.leave');
Route::view('/help', 'help')->name('help');
Route::view('/terms', 'notice', ['terms' => true])->name('terms');
Route::view('/privacy-notice', 'notice', ['terms' => false])->name('privacy.notice');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'account', ['page' => 'login'])->name('login');
    Route::view('/register', 'account', ['page' => 'register'])->name('register');
    Route::view('/forgot-password', 'account', ['page' => 'forgot'])->name('password.request');
    Route::get('/reset-password/{token}', fn (string $token) => view('account', ['page' => 'reset', 'token' => $token]))->name('password.reset');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:5,1,account1');
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1,account2');
    Route::post('/forgot-password', [AccountController::class, 'forgot'])->middleware('throttle:3,1,account3')->name('password.email');
    Route::post('/reset-password', [AccountController::class, 'reset'])->middleware('throttle:5,1,account4')->name('password.update');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::middleware(Student::class)->group(function () {
        Route::view('/email/verify', 'account', ['page' => 'verify'])->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
            abort_if($request->user()->hasVerifiedEmail(), 403);
            $request->fulfill();

            return redirect()->route('study');
        })->middleware(['signed', 'throttle:6,1,account5'])->name('verification.verify');
        Route::post('/email/verification-notification', [AccountController::class, 'resend'])
            ->middleware('throttle:3,1,account6')->name('verification.send');
        Route::middleware('verified')->group(function () {
            Route::controller(OperationsController::class)->group(function () {
                Route::post('/privacy/export', 'export')->middleware('throttle:3,1,export');
                Route::get('/privacy', 'privacyPage')->name('privacy');
                Route::post('/privacy', 'privacy')->middleware('throttle:4,1,privacy');
            });
            Route::get('/notifications', [InboxController::class, 'index'])->name('inbox');
            Route::post('/notifications', [InboxController::class, 'mark']);
            Route::post('/notifications/preferences', [InboxController::class, 'preferences'])->middleware('throttle:10,1,inbox-preferences');
            Route::controller(PlannerController::class)->group(function () {
                Route::get('/tracker', 'index')->name('tracker');
                Route::post('/tracker/private', 'create')->middleware('throttle:20,1,private')->name('tracker.create');
                Route::post('/tracker/listing/{slug}', 'track')->name('tracker.track');
                Route::post('/tracker/records/{key}', 'change')->middleware('throttle:90,1,tracker')->name('tracker.change');
            });
            Route::post('/follow/{slug}', [LibraryController::class, 'follow'])->name('provider.follow');
            Route::get('/saved/providers', [ProviderPageController::class, 'index'])->name('providers.saved');
            Route::post('/provider-pages/{key}/bookmark', [ProviderPageController::class, 'bookmark'])->middleware('throttle:30,1,bookmark')->name('provider.bookmark');
            Route::controller(LibraryController::class)->group(function () {
                Route::get('/saved', 'index')->name('saved');
                Route::post('/save/{slug}', 'add')->name('save');
                Route::post('/saved/{id}/remove', 'remove')->whereNumber('id')->name('unsave');
            });
            Route::controller(ProfileController::class)->group(function () {
                Route::post('/profile', 'update');
                Route::post('/sessions/revoke', 'revoke')->middleware('throttle:5,1,account7')->name('sessions.revoke');
            });
            Route::get('/profile', [StudyController::class, 'edit'])->name('profile');
            Route::get('/study', [StudyController::class, 'edit'])->name('study');
            Route::post('/study', [StudyController::class, 'save'])->middleware('throttle:30,1,study');
            Route::post('/privacy/withdraw', [StudyController::class, 'withdraw'])->middleware('throttle:10,1,withdraw')->name('study.withdraw');
        });
    });
});

Route::view('/admin/login', 'staff')->middleware('guest')->name('staff.login');
Route::post('/admin/login', [StaffController::class, 'login'])->middleware(['guest', 'throttle:5,1,account8']);
Route::get('/admin', [StaffController::class, 'home'])->middleware(['auth', PrivilegedSession::class])->name('staff');

Route::post('/admin/deletion/{id}/review', [StaffController::class, 'reviewDeletion'])->whereNumber('id')->middleware(['auth', PrivilegedSession::class, 'throttle:15,1,privacyReview'])->name('staff.review-deletion');
Route::post('/admin/accounts', [StaffController::class, 'restrict'])
    ->middleware(['auth', PrivilegedSession::class, 'throttle:10,1,account9'])->name('staff.restrict');

Route::post('/admin/invite', [InvitationController::class, 'send'])->middleware(['auth', PrivilegedSession::class, 'throttle:5,1,invite'])->name('staff.invite');
Route::middleware(['guest', 'signed', 'throttle:10,1,enroll'])->group(function () {
    Route::get('/staff/enroll/{invitation}', [InvitationController::class, 'open'])->whereUuid('invitation')->name('staff.enroll');
    Route::post('/staff/enroll/{invitation}', [InvitationController::class, 'accept'])->whereUuid('invitation');
});
Route::middleware(['auth', PrivilegedSession::class])->controller(ReviewController::class)->group(function () {
    Route::get('/admin/scholarship-notifications', 'notifications')->name('staff.scholarship-notifications');
    Route::get('/admin/reviews', 'index')->name('reviews');
    Route::get('/admin/reviews/bulk', 'previewBulk')->middleware('throttle:15,1,review-preview')->name('reviews.preview');
    Route::post('/admin/reviews/bulk', 'bulk')->middleware('throttle:5,1,review-bulk')->name('reviews.bulk');
    Route::get('/admin/reviews/{id}', 'show')->whereNumber('id')->name('review');
    Route::post('/admin/reviews/{id}/destination', 'approveLink')->whereNumber('id')->middleware('throttle:15,1,destination')->name('review.destination');
    Route::post('/admin/reviews/{id}', 'decide')->whereNumber('id')->middleware('throttle:30,1,reviews');
});
Route::middleware(['auth', PrivilegedSession::class])->controller(SourceController::class)->group(function () {
    Route::get('/admin/collection', 'activity')->name('activity');
    Route::post('/admin/collection/{id}', 'replay')->whereNumber('id')->middleware('throttle:5,1,replay')->name('replay');
    Route::get('/admin/sources', 'index')->name('sources');
    Route::post('/admin/sources/feed/{id}', 'feed')->whereNumber('id')->middleware('throttle:20,1,feed');
    Route::post('/admin/sources/official/{key}', 'official')->middleware('throttle:15,1,official')->name('sources.official');
    Route::post('/admin/sources', 'change')->middleware('throttle:20,1,sources');
});
Route::middleware(['auth', PrivilegedSession::class])->controller(UsageController::class)->group(function () {
    Route::get('/admin/usage', 'show')->name('usage');
    Route::post('/admin/usage', 'save')->middleware('throttle:10,1,usage')->name('usage.save');
});
Route::middleware(['auth', PrivilegedSession::class])->controller(OperationsController::class)->group(function () {
    Route::get('/admin/visitors/active', 'visitors')->name('visitors.active');
    Route::get('/admin/visitors', 'visitors')->name('visitors');
    Route::get('/admin/operations', 'dashboard')->name('operations');
    Route::post('/admin/operations', 'decide')->middleware('throttle:30,1,operations');
});
