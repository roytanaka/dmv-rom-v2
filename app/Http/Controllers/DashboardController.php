<?php

namespace App\Http\Controllers;

use App\Enums\RenewalEligibility;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Post;
use App\Models\RenewalSetting;
use App\Models\SignUp;
use App\Support\Invitations\WaitingInvitations;
use App\Support\Posts\PostAudienceOption;
use App\Support\Posts\PostFeed;
use App\Support\Scheduling\MemberSignUps;
use App\Support\Scheduling\ScheduleLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Dashboard (PRD #814): a Renewal card while the Member must renew, then four fixed panels,
 * top to bottom — Invitations waiting for a reply, My next Shifts, Recent News, My Groups. Each of the first three gets one list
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
            'renewalCard' => $this->renewalCard($member),
            'invitations' => $this->invitations($member),
            'nextShifts' => $this->nextShifts($member),
            'shiftScheduleLinks' => ScheduleLinks::for($member),
            'recentPosts' => $this->recentPosts($member),
        ]);
    }

    /**
     * The Renewal card at the top (#939 follow-up): only for a Member who sees the Renew link, so it
     * goes when Records types the paid-through year. `submitted` says the form is saved for the year
     * the Renewal serves and only the payment is left; `provisional` picks the Provisional to Active
     * text.
     *
     * @return array{year: int, submitted: bool, provisional: bool}|null
     */
    private function renewalCard(Member $member): ?array
    {
        $settings = RenewalSetting::current();
        $eligibility = $member->renewalEligibility($settings);

        if (! $eligibility->eligible()) {
            return null;
        }

        $year = $member->renewalServedYear($settings);

        return [
            'year' => $year,
            'submitted' => (int) $member->renewal_year === $year,
            'provisional' => $eligibility === RenewalEligibility::ProvisionalToActive,
        ];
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
     * first (#1026, {@see MemberSignUps::upcoming()}). A seat the Member can't open (scheduling
     * turned off, an inactive Group, a draft Schedule) is left out, so every entry's Schedule link
     * works. Times are instants; the client reads them on the org wall clock.
     *
     * @return list<array{starts_at: string, ends_at: string, group: string, kind: string|null, href: string}>
     */
    private function nextShifts(Member $member): array
    {
        return MemberSignUps::upcoming($member, self::NEXT_SHIFTS)
            ->map(fn (SignUp $signUp) => [
                'starts_at' => $signUp->shift->starts_at->toIso8601String(),
                'ends_at' => $signUp->shift->ends_at->toIso8601String(),
                'group' => $signUp->shift->schedule->group->name,
                'kind' => $signUp->shift->kind?->name,
                'href' => ScheduleLinks::toSchedule($signUp),
            ])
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
