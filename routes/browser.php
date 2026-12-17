<?php

use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Http\Controllers\BrowserController;

// Public: loaded by your app's pages (no login, no session, no CSRF).
Route::get('/sdk/{file}', [BrowserController::class, 'script'])->name('sdk');
Route::post('/ingest', [BrowserController::class, 'ingest'])->name('ingest');
