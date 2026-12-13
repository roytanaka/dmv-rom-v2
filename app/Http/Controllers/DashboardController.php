<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Shift;
use App\Models\SignUp;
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
     * Invitations waiting for the Member's reply (filled by #1025).
     *
     * @return list<array<string, mixed>>
     */
    private function invitations(Member $member): array
    {
        return [];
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
     * The newest Posts the Member can read (filled by #1027).
     *
     * @return list<array<string, mixed>>
     */
    private function recentPosts(Member $member): array
    {
        return [];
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
