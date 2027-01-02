<?php

/* Files outside public/: no session, no database. */

use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

Route::get('themes/{path}', [FileController::class, 'theme'])->where('path', '.+');
Route::get('course-files/{slug}/{path}', [FileController::class, 'course'])->where('path', '.+')->name('courses.file');
Route::get('avatars/{user}', [FileController::class, 'avatar'])->whereNumber('user')->middleware('signed:relative')->name('avatar');

Route::get('manifest.webmanifest', [FileController::class, 'manifest'])->name('manifest');
