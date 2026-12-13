<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Post;
use App\Models\SignUp;
use App\Support\Invitations\WaitingInvitations;
use App\Support\LocalizedUrl;
use App\Support\Posts\PostAudienceOption;
use App\Support\Posts\PostFeed;
use App\Support\RouteSegments;
use App\Support\Scheduling\NextShifts;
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
    private const NEXT_SHIFTS = 3;

    private const RECENT_POSTS = 3;

    public function __invoke(Request $request): Response
    {
        $member = $request->user();

        return Inertia::render('Dashboard', [
            'invitations' => $this->invitations($member),
            'nextShifts' => $this->nextShifts($member),
            'shiftScheduleLinks' => $this->shiftScheduleLinks($member),
            'recentPosts' => $this->recentPosts($member),
        ]);
    }

    /**
     * Invitations waiting for the Member's reply (#1027), soonest first
     * ({@see WaitingInvitations}). `has_options` tells the panel whether accepting needs a
     * choice of Options.
     *
     * @return list<array<string, mixed>>
     */
    private function invitations(Member $member): array
    {
        return WaitingInvitations::for($member)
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
     * The Member's next Sign-ups on Shifts that haven't started, across every Group, soonest
     * first (#1026, {@see NextShifts}). A seat the Member can't open (scheduling turned off, an
     * inactive Group, a draft Schedule) is left out, so every entry's Schedule link works. Times
     * are instants; the client reads them on the org wall clock.
     *
     * @return list<array{starts_at: string, ends_at: string, group: string, kind: string|null, href: string}>
     */
    private function nextShifts(Member $member): array
    {
        return NextShifts::for($member, self::NEXT_SHIFTS)
            ->map(fn (SignUp $signUp) => [
                'starts_at' => $signUp->shift->starts_at->toIso8601String(),
                'ends_at' => $signUp->shift->ends_at->toIso8601String(),
                'group' => $signUp->shift->schedule->group->name,
                'kind' => $signUp->shift->kind?->name,
                'href' => LocalizedUrl::path('groups.scheduling.show', [
                    'group' => $signUp->shift->schedule->group->slug,
                    'schedule' => $signUp->shift->schedule->id,
                ]),
            ])
            ->all();
    }

    /**
     * The links on the Shifts panel's empty line (#1026): the Schedule section of each of the
     * Member's own Groups that runs scheduling, by name. Own means a belonging standing in an
     * active Group, as the rail's My Groups reads it. Empty for a Member with no such Group.
     *
     * @return list<array{name: string, href: string}>
     */
    private function shiftScheduleLinks(Member $member): array
    {
        $section = RouteSegments::localized('scheduling', app()->getLocale());

        return $member->memberships()
            ->with('group')
            ->get()
            ->filter(fn (GroupMember $membership) => $membership->status->countsAsBelonging())
            ->map(fn (GroupMember $membership) => $membership->group)
            ->filter(fn (Group $group) => $group->has_scheduling && $group->isActive())
            ->unique('id')
            ->sortBy('name')
            ->map(fn (Group $group) => [
                'name' => $group->name,
                'href' => LocalizedUrl::path('groups.show', ['group' => $group->slug, 'section' => $section]),
            ])
            ->values()
            ->all();
    }

    /**
     * The newest Posts the Member can read (#1025): All Members Posts and their Groups' Posts
     * mixed by date, under the News feed's read rule ({@see PostFeed::query()}). Pinned Posts
     * get no special place. The Group is its program-qualified label, as on the feed.
     *
     * @return list<array{id: int, title: string, group: string|null, created_at: string}>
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
                'created_at' => $post->created_at->toIso8601String(),
            ])
            ->all();
    }
}
