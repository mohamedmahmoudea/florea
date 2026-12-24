<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountOrderController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\FamilyController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\Api\UnfinishedController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Middleware\AuthenticateCustomer;
use App\Http\Middleware\RefreshFamily;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    // RefreshFamily pulls the family-of-shops copy behind the response, when it is due (the host has no scheduler)
    Route::get('/catalog', [CatalogController::class, 'show'])->middleware(RefreshFamily::class);
    Route::get('/family', [FamilyController::class, 'show'])->middleware(RefreshFamily::class);
    Route::post('/family/quote', [FamilyController::class, 'quote'])->middleware('throttle:family-code');
});

Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:orders');
Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:uploads');
// the order and new-account forms while they are being typed (App\Support\Unfinished): always an empty 204
Route::post('/unfinished', UnfinishedController::class)->middleware('throttle:unfinished');
Route::post('/track', [TrackController::class, 'show'])->middleware('throttle:track');

// store accounts (bearer token, see App\Services\CustomerTokens)
Route::prefix('account')->group(function () {
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:account-register');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:account-login');

    Route::middleware(['throttle:account', AuthenticateCustomer::class])->group(function () {
        Route::get('/me', [AccountController::class, 'me']);
        Route::post('/logout', [AccountController::class, 'logout']);
        Route::put('/favourites', [AccountController::class, 'favourites']);
        Route::put('/bag', [AccountController::class, 'bag']);
        // «كود الخصم الشهري» (docs/MONTHLY-CODE.md)
        Route::get('/monthly', [AccountController::class, 'monthly']);
        Route::put('/reminder', [AccountController::class, 'reminder']);
        Route::post('/password', [AccountController::class, 'password'])->middleware('throttle:account-login');
        Route::get('/orders', [AccountOrderController::class, 'index']);
        Route::post('/orders/claim', [AccountOrderController::class, 'claim'])->middleware('throttle:account-claim');
    });
});
