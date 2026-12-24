<?php

namespace App\Http\Controllers;

use App\Support\BetaBanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Closes the Beta banner for the signed-in Member until their next sign-in (#1243, ADR-0035 §6).
 */
class CloseBetaBannerController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        BetaBanner::close($request, $request->user());

        return back();
    }
}
