<?php

namespace App\Http\Controllers;

use App\Enums\Reply;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Post;
use App\Support\Posts\PostAudienceOption;
use App\Support\Posts\PostFeed;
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
    private const RECENT_POSTS = 3;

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
     * Invitations waiting for the Member's reply (#1027): they are a Guest with No reply and
     * the Invitation is taking replies, so Drafts and Closed ones stay out. Soonest first.
     * `has_options` tells the panel whether accepting needs a choice of Options.
     *
     * @return list<array<string, mixed>>
     */
    private function invitations(Member $member): array
    {
        return Invitation::query()
            ->takingReplies()
            ->whereHas('guests', fn ($query) => $query
                ->where('member_id', $member->id)
                ->where('reply', Reply::NoReply))
            ->with('host')
            ->withExists('options')
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'name' => $invitation->name,
                'date' => $invitation->date->toDateString(),
                'start_time' => $invitation->start_time,
                'end_time' => $invitation->end_time,
                'host' => $invitation->host->fullName(),
                'has_options' => (bool) $invitation->options_exists,
            ])
            ->all();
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
     * The newest Posts the Member can read (#1025): All Members Posts and their Groups' Posts
     * mixed by date, under the News feed's read rule ({@see PostFeed::query()}). Pinned Posts
     * get no special place. The Group is its program-qualified label, as on the feed.
     *
     * @return list<array{id: int, title: string, group: string|null, created_at: mixed}>
     */
    private function recentPosts(Member $member): array
    {
        return PostFeed::query($member)
            ->limit(self::RECENT_POSTS)
            ->get()
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'group' => $post->group === null ? null : PostAudienceOption::groupLabel($post->group),
                'created_at' => $post->created_at,
            ])
            ->all();
    }
}
