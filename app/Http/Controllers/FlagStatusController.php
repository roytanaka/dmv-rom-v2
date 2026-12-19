<?php

namespace App\Http\Controllers;

use App\Support\Flags\Flags;
use App\Support\SiteStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Flag status page (#1086, ADR-0042 §10), the Site status row's Flags tab (#1171): every Feature flag, its cleanup
 * issue, and who it is on for, the same state `flags:list` prints. Read-only; flags are
 * switched by the command or the MCP tool, never here.
 *
 * Behind the `flag-status-page` flag (404 while off), then super-tier only via the
 * `view-flag-status` gate. Its chrome comes from the `flag_status` lang file; it sends the
 * Site status tabs the viewer may open.
 */
class FlagStatusController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('view-flag-status');

        return Inertia::render('FlagStatus', [
            'siteStatusTabs' => SiteStatus::tabsFor($request->user()),
            'rows' => Flags::states(),
            'issuesUrl' => config('app.issues_url'),
        ]);
    }
}
