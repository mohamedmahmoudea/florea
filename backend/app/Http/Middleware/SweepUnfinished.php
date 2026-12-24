<?php

namespace App\Http\Middleware;

use App\Services\Monthly\MonthlyMailer;
use App\Support\Unfinished;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** This host has no scheduler: every few minutes one visit, after its own answer has gone out, tells the shop who stopped half-way, and sends the reminders of the month's code. */
class SweepUnfinished
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(): void
    {
        // «كود الخصم الشهري» shares the turn: at most ten emails each time, and no query of its own on the visits in between
        if (rescue(fn () => Unfinished::sweep(), true)) {
            rescue(fn () => app(MonthlyMailer::class)->run());
        }
    }
}
