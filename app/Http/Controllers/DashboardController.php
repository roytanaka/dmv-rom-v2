<?php

namespace App\Http\Controllers;

use App\Models\Member;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Dashboard (PRD #814): four fixed panels, top to bottom — Invitations waiting for
 * a reply, My next Shifts, Recent News, My Groups. Each of the first three gets one list
 * prop, built by its own method below, and always present (an empty list renders the
 * panel's empty line). My Groups reads the shared `rail` prop, so it needs nothing here.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $member = $request->user();

        return Inertia::render('Dashboard', [
            'invitations' => $this->invitations($member),
            'nextShifts' => $this->nextShifts($member),
            'recentPosts' => $this->recentPosts($member),
        ]);
    }

    /**
     * Invitations waiting for the Member's reply (filled by #1025).
     *
     * @return list<array<string, mixed>>
     */
    private function invitations(Member $member): array
    {
        return [];
    }

    /**
     * The Member's next Shifts (filled by #1026).
     *
     * @return list<array<string, mixed>>
     */
    private function nextShifts(Member $member): array
    {
        return [];
    }

    /**
     * The newest Posts the Member can read (filled by #1027).
     *
     * @return list<array<string, mixed>>
     */
    private function recentPosts(Member $member): array
    {
        return [];
    }
}
