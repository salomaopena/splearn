<?php

use App\Http\Controllers\Admin\MailController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\GradebookController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', 'courses')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store']);
    Route::get('forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email');
});

// Also for who is signed in: the link may be opened in a browser with another session.
Route::get('reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
Route::post('reset-password', [ResetPasswordController::class, 'store'])->name('password.update');

Route::middleware('member')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/{course}', [CourseController::class, 'show'])->name('courses.show');
    Route::post('courses/{course}/enrollment', [EnrollmentController::class, 'store'])->name('enrollment.store');
    Route::delete('courses/{course}/enrollment', [EnrollmentController::class, 'destroy'])->name('enrollment.destroy');

    Route::middleware('follows')->group(function () {
        Route::get('courses/{course}/lessons/{lesson?}', [LessonController::class, 'show'])->name('lessons.show');

        Route::get('courses/{course}/quizzes', [QuizController::class, 'index'])->name('quizzes.index');
        Route::get('courses/{course}/quizzes/{quiz}', [QuizController::class, 'show'])->name('quizzes.show');
        Route::post('courses/{course}/quizzes/{quiz}', [QuizController::class, 'submit'])->name('quizzes.submit');
        Route::get('courses/{course}/quizzes/{quiz}/attempts/{attempt}', [QuizController::class, 'result'])->whereNumber('attempt')->name('quizzes.result');
    });
    Route::post('api/progress', ProgressController::class)->name('progress');

    Route::get('courses/{course}/grades', GradebookController::class)->middleware('can:grades.manage')->name('grades.index');
    Route::middleware('can:reports.view')->group(function () {
        Route::get('courses/{course}/reports/{section?}', [ReportController::class, 'show'])->whereIn('section', ReportController::SECTIONS)->name('reports.show');
        Route::post('courses/{course}/reports/reminders/{student}', [ReportController::class, 'remind'])->whereNumber('student')->name('reports.remind');
    });

    Route::get('courses/{course}/participants', [ParticipantController::class, 'index'])->middleware('can:participants.view')->name('participants.index');
    Route::middleware('can:enrollments.manage')->prefix('courses/{course}/participants')->name('participants.')->group(function () {
        Route::post('/', [ParticipantController::class, 'store'])->name('store');
        Route::post('import', [ParticipantController::class, 'import'])->name('import');
        Route::post('approve', [ParticipantController::class, 'approveAll'])->name('approve-all');
        Route::whereNumber('student')->group(function () {
            Route::put('{student}', [ParticipantController::class, 'approve'])->name('approve');
            Route::delete('{student}', [ParticipantController::class, 'destroy'])->name('destroy');
            Route::put('{student}/certificate', [ParticipantController::class, 'restore'])->name('restore');
            Route::delete('{student}/certificate', [ParticipantController::class, 'revoke'])->name('revoke');
        });
    });

    Route::get('certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::post('courses/{course}/certificate', [CertificateController::class, 'store'])->name('certificates.store');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:users.manage')->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('users');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
        });
        Route::middleware('can:mail.manage')->group(function () {
            Route::get('mail', [MailController::class, 'show'])->name('mail');
            Route::post('mail', [MailController::class, 'test'])->name('mail.test');
        });
    });

    Route::get('search', SearchController::class)->name('search');
    Route::view('device', 'device')->name('device');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('notifications/{id}', [NotificationController::class, 'open'])->whereNumber('id')->name('notifications.open');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::delete('profile/photo', [ProfileController::class, 'deletePhoto'])->name('profile.photo.destroy');
    Route::get('profile/data', [ProfileController::class, 'data'])->name('profile.data');
});

// Public: the address printed on each certificate. certificate.php?c=… is the one printed before Laravel.
Route::get('certificate/{code?}', [CertificateController::class, 'show'])->name('certificate.show');
Route::get('certificate.php', [CertificateController::class, 'show']);

// Only while the folder public/install/ exists.
Route::get('install', [InstallController::class, 'show'])->name('install');
Route::post('install', [InstallController::class, 'store']);
Route::delete('install-folder', [InstallController::class, 'destroy'])->name('install.destroy');
