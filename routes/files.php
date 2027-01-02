<?php

/* Files outside public/, and data other sites read: no session. */

use App\Http\Controllers\BadgeController;
use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

Route::get('themes/{path}', [FileController::class, 'theme'])->where('path', '.+');
Route::get('course-files/{slug}/{path}', [FileController::class, 'course'])->where('path', '.+')->name('courses.file');
Route::get('avatars/{user}', [FileController::class, 'avatar'])->whereNumber('user')->middleware('signed:relative')->name('avatar');

Route::get('manifest.webmanifest', [FileController::class, 'manifest'])->name('manifest');

// Open Badges 3.0 (docs/BADGES.md). badge.php is the address inside the badges given before Laravel.
Route::get('badges/issuer', [BadgeController::class, 'issuer'])->name('badges.issuer');
Route::get('badges/keys', [BadgeController::class, 'keys'])->name('badges.keys');
Route::get('badges/courses/{slug}', [BadgeController::class, 'achievement'])->name('badges.achievement');
Route::get('badges/{code}', [BadgeController::class, 'show'])->name('badges.show');
Route::get('badges/{code}/download', [BadgeController::class, 'download'])->name('badges.download');
Route::get('badge.php', [BadgeController::class, 'old']);
