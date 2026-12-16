<?php

namespace App\Http\Controllers;

use App\Support\Flags\Flags;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Flag status page at /flag-status (#1086, ADR-0042 §10): every Feature flag, its cleanup
 * issue, and who it is on for, the same state `flags:list` prints. Read-only; flags are
 * switched by the command or the MCP tool, never here.
 *
 * Behind the `flag-status-page` flag (404 while off), then super-tier only via the
 * `view-flag-status` gate. Its chrome comes from the `flag_status` lang file.
 */
class FlagStatusController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('view-flag-status');

        return Inertia::render('FlagStatus', [
            'rows' => Flags::states(),
            'issuesUrl' => config('app.issues_url'),
        ]);
    }
}
