<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Unfinished;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/** The order and new-account forms while they are being typed. Always the same empty answer, whatever was sent. */
class UnfinishedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            Unfinished::save($request);
        } catch (Throwable $e) {
            report($e); // an error page would tell a new number from a known one
        }

        return response()->noContent();
    }
}
