<?php

namespace App\Http\Controllers;

use App\Enums\Reply;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Post;
use App\Models\Shift;
use App\Models\SignUp;
use App\Support\Posts\PostAudienceOption;
use App\Support\Posts\PostFeed;
use App\Support\RouteSegments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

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
            'shiftScheduleLinks' => $this->shiftScheduleLinks($member),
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
     * The Member's next 3 Sign-ups on Shifts that haven't started, across every Group, soonest
     * first (#1026). A Shift leaves once it starts, the same bound {@see Shift::hasStarted()}
     * reads. A seat on a Schedule the Member can't open (a draft, or scheduling turned off) is
     * left out, so every entry's Schedule link works. Times are instants; the client reads them
     * on the org wall clock.
     *
     * @return list<array{starts_at: string, ends_at: string, group: string, kind: string|null, href: string}>
     */
    private function nextShifts(Member $member): array
    {
        return SignUp::query()
            ->where('member_id', $member->getKey())
            ->whereHas('shift', fn (Builder $shift) => $shift->where('starts_at', '>', CarbonImmutable::now()))
            ->with(['shift.kind', 'shift.schedule.group'])
            ->get()
            ->sortBy(fn (SignUp $signUp) => $signUp->shift->starts_at)
            ->filter(fn (SignUp $signUp) => $member->can('view', $signUp->shift->schedule))
            ->take(3)
            ->map(fn (SignUp $signUp) => [
                'starts_at' => $signUp->shift->starts_at->toIso8601String(),
                'ends_at' => $signUp->shift->ends_at->toIso8601String(),
                'group' => $signUp->shift->schedule->group->name,
                'kind' => $signUp->shift->kind?->name,
                'href' => $this->localizedPath('routes.groups.scheduling.show', [
                    'group' => $signUp->shift->schedule->group->slug,
                    'schedule' => $signUp->shift->schedule->id,
                ]),
            ])
            ->values()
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
        $section = RouteSegments::table()[app()->getLocale()]['scheduling'] ?? 'scheduling';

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
                'href' => $this->localizedPath('routes.groups.show', ['group' => $group->slug, 'section' => $section]),
            ])
            ->values()
            ->all();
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

    /**
     * The active locale's path for a translated route (ADR-0008), so a French reader's links stay
     * under /fr/.
     *
     * @param  array<string, mixed>  $params
     */
    private function localizedPath(string $routeKey, array $params): string
    {
        $url = LaravelLocalization::getURLFromRouteNameTranslated(app()->getLocale(), $routeKey, $params);

        return parse_url($url, PHP_URL_PATH) ?: $url;
    }
}
