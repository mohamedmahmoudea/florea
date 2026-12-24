<?php

use App\Http\Middleware\SweepUnfinished;
use App\Support\SafeNext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')->group(base_path('routes/family.php'));
            Route::middleware('web')->prefix('admin')->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // «ما كمّلوش»: looked at behind an answer, at most once every five minutes (the host has no scheduler)
        $middleware->appendToGroup('web', SweepUnfinished::class);
        $middleware->appendToGroup('api', SweepUnfinished::class);
        // the button in a mail program posts here with no session; the link itself is signed
        $middleware->validateCsrfTokens(except: ['reminder/*']);
        $middleware->redirectGuestsTo(
            fn (Request $request) => '/admin/login?next='.urlencode(SafeNext::fromGuestRequest($request))
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'الجلسة خلصت. سجّل دخول تاني.',
                    'login' => '/admin/login?next='.urlencode(SafeNext::fromGuestRequest($request)),
                ], 401);
            }
        });
    })->create();
