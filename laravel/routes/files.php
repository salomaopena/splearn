<?php

/* Files outside public/: no session, no database. */

use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

Route::get('assets/{path}', [FileController::class, 'asset'])->where('path', '.+');
Route::get('themes/{path}', [FileController::class, 'theme'])->where('path', '.+');
Route::get('course-files/{slug}/{path}', [FileController::class, 'course'])->where('path', '.+')->name('courses.file');
