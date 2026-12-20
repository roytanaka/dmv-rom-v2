<?php

namespace App\Http\Controllers;

use App\Models\FeedbackFollower;
use App\Models\Scopes\FeedbackEnvironmentScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stop updates (#857, spec #856, ADR-0029 §15): the page behind the signed link in every
 * Follower email. The `signed` middleware checks the link; there is no login, so the Tester
 * can stop from their phone, and a stranger who got the emails through a typo can too.
 *
 * GET shows one "Stop updates" button and changes nothing, because mail scanners open links.
 * POST deletes the one Follower, so the address keeps every other item it follows. A link
 * whose Follower or item is already gone says the updates are already stopped: not an error.
 * The page names the item but never the address.
 *
 * Every environment serves it, Beta included (#1186). A link to an item on the other side of
 * the shared feedback database reads as already stopped ({@see FeedbackEnvironmentScope}).
 */
class FeedbackUnfollowController extends Controller
{
    public function show(Request $request, string $follower): Response
    {
        $found = $this->find($follower);

        return $this->page($found === null ? 'already' : 'confirm', $found, $request);
    }

    public function destroy(Request $request, string $follower): Response
    {
        $found = $this->find($follower);

        $found?->delete();

        return $this->page($found === null ? 'already' : 'stopped', $found, $request);
    }

    private function find(string $id): ?FeedbackFollower
    {
        return FeedbackFollower::with('feedbackItem')->whereHas('feedbackItem')->find($id);
    }

    private function page(string $state, ?FeedbackFollower $follower, Request $request): Response
    {
        return Inertia::render('feedback/StopUpdates', [
            'state' => $state,
            'itemLabel' => $follower?->feedbackItem->label(),
            'stopHref' => $request->fullUrl(),
        ]);
    }
}
