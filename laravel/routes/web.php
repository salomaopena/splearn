<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\InstallController;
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
});

// Only while the folder public/install/ exists.
Route::get('install', [InstallController::class, 'show'])->name('install');
Route::post('install', [InstallController::class, 'store']);
Route::delete('install-folder', [InstallController::class, 'destroy'])->name('install.destroy');
