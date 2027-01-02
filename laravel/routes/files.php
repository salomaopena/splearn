<?php

/* Files outside public/: no session, no database. */

use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

Route::get('assets/{path}', [FileController::class, 'asset'])->where('path', '.+');
Route::get('themes/{path}', [FileController::class, 'theme'])->where('path', '.+');
Route::get('course-files/{slug}/{path}', [FileController::class, 'course'])->where('path', '.+')->name('courses.file');
Route::get('avatars/{user}', [FileController::class, 'avatar'])->whereNumber('user')->middleware('signed:relative')->name('avatar');

Route::get('sw.js', [FileController::class, 'worker']);
Route::get('offline.html', [FileController::class, 'offlinePage']);
Route::get('manifest.webmanifest', [FileController::class, 'manifest'])->name('manifest');
