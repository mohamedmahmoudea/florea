<?php

namespace App\Http\Middleware;

use App\Support\Unfinished;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** This host has no scheduler: every few minutes one visit, after its own answer has gone out, tells the shop who stopped half-way. */
class SweepUnfinished
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(): void
    {
        rescue(fn () => Unfinished::sweep());
    }
}
