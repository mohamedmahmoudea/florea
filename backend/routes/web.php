<?php

use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::get('/p/{id}', [ShareController::class, 'show'])->where('id', '[a-z0-9-]+');
Route::get('/sitemap.xml', [SitemapController::class, 'show']);

// «وقّف التذكير» from an email about the month's code: the signature is the key (App\Services\Monthly\MonthlyMailer::stopLink)
Route::middleware([NoIndex::class, 'throttle:30,1'])->whereNumber('customer')->group(function () {
    Route::get('/reminder/{customer}', [ReminderController::class, 'show'])->name('reminder.stop');
    Route::post('/reminder/{customer}', [ReminderController::class, 'stop']);
});
