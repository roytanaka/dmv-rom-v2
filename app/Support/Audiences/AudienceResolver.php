<?php

namespace App\Support\Audiences;

use App\Enums\AudienceKey;
use App\Enums\Category;
use App\Enums\CategoryGroup;
use App\Enums\ContextType;
use App\Enums\Kind;
use App\Enums\MembershipStatus;
use App\Enums\Reply;
use App\Enums\Role;
use App\Models\Applicant;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Shift;
use App\Models\SignUp;
use App\Support\SavedQueries\SavedQueryRunner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Resolves every Broadcast/Direct-message Audience (ADR-0024 §5) on the server, at
 * pick time. The browser names an {@see AudienceKey} in an {@see AudienceContext};
 * it never posts a recipient list, a From alias, or an exclusion — the fix for the
 * largest legacy defect. Two entry points: {@see available()} lists the Audiences an
 * actor may pick in a context (the composer menu), and {@see resolve()} turns one
 * into its recipients, honouring the picker rule, the per-Member edits, the
 * de-duplication, and the no-email flag.
 *
 * The picker rule (§5): any member of a Group gets its roster sets; the Group's
 * officers get the officer set and a child Group's roster; a Chair or Scheduler gets
 * the Sign-up sets; any Member gets the three leadership Audiences on the Directory;
 * the remaining org-wide Audiences and the Directory hand-pick need an org-wide
 * sender ({@see Member::isOrgWideSender()}); a Records office Member list or Saved query
 * needs member administration (ADR-0038 §5, §7). Super-tier inherits everything.
 */
class AudienceResolver
{
    public function __construct(private readonly SavedQueryRunner $queries) {}

    /**
     * The Audiences an actor may pick in a context, each with the label the menu
     * shows and the record stores. Parameterised Audiences (one status, one
     * category, a child roster) are expanded to one entry per value present, so the
     * menu can show each with its own count.
     *
     * @return Collection<int, Audience>
     */
    public function available(Member $actor, AudienceContext $context): Collection
    {
        return collect($this->keysFor($context->type))
            ->filter(fn (AudienceKey $key): bool => $this->canPick($actor, $context, $key))
            ->flatMap(fn (AudienceKey $key): array => array_map(
                fn (?string $parameter): Audience => new Audience(
                    $key,
                    $parameter,
                    $this->label($context, $key, $parameter),
                ),
                $this->parametersFor($context, $key),
            ))
            ->values();
    }

    /**
     * The empty-state reason for the Email control in a Group-scoped context (#513) — why
     * the actor can pick no Audience here, or null when at least one is pickable. The root
     * is the exception: its roster is derived from Category — every listed Member, never a
     * stored row (ADR-0036 §9) — so its Audiences are org-wide by definition and the only
     * way in is the org-wide-sender gate; every other Group's empty
     * state means the actor has not joined it. Only meaningful for a Group-scoped context
     * (Group, Schedule, Shift) — the Directory never empties and a Member profile always
     * offers the one Direct-message Audience — so a context with no owning Group gets null.
     */
    public function emptyReason(Member $actor, AudienceContext $context): ?string
    {
        // The Records office's lists and queries are member administration's alone (ADR-0038 §5, §7).
        if (in_array($context->type, [ContextType::MemberList, ContextType::SavedQuery], true)) {
            return $this->available($actor, $context)->isEmpty() ? 'not_member_admin' : null;
        }

        $group = $context->owningGroup();

        if ($group === null || $this->available($actor, $context)->isNotEmpty()) {
            return null;
        }

        return $group->isRoot() ? 'not_org_wide_sender' : 'not_member';
    }

    /**
     * Resolve one Audience to its recipients. Enforces the picker rule (a 403 when
     * the actor may not pick it here), validates the edits (removed ids must be
     * inside the resolved Audience; added ids inside the page's roster), then returns
     * the label, the recipients de-duplicated by Member, and the Members skipped for
     * the no-email flag — checked once, here (§9).
     *
     * @param  list<int|string>  $removed
     * @param  list<int|string>  $added
     */
    public function resolve(
        Member $actor,
        AudienceContext $context,
        AudienceKey $key,
        ?string $parameter = null,
        array $removed = [],
        array $added = [],
    ): ResolvedAudience {
        if (! in_array($key, $this->keysFor($context->type), true)) {
            throw new AuthorizationException('That audience is not available from here.');
        }

        if (! $this->canPick($actor, $context, $key)) {
            throw new AuthorizationException('You may not send to that audience.');
        }

        $base = $this->base($context, $key, $parameter)
            ->unique(fn (Member|Applicant $recipient): int => $recipient->getKey())
            ->values();

        $roster = $this->pageRoster($context)
            ->unique(fn (Member|Applicant $recipient): int => $recipient->getKey())
            ->keyBy(fn (Member|Applicant $recipient): int => $recipient->getKey());

        $removedIds = collect($removed)->map(fn ($id): int => (int) $id)->unique()->values();
        $addedIds = collect($added)->map(fn ($id): int => (int) $id)->unique()->values();

        $this->assertEditsInBounds($base, $roster, $removedIds, $addedIds);

        $recipients = $base
            ->reject(fn (Member|Applicant $recipient): bool => $removedIds->contains($recipient->getKey()))
            ->concat($addedIds->map(fn (int $id): Member|Applicant => $roster->get($id)))
            ->unique(fn (Member|Applicant $recipient): int => $recipient->getKey())
            ->values();

        // An Applicant has no no-email flag (#929): only a Member is skipped.
        [$skipped, $reachable] = $recipients->partition(
            fn (Member|Applicant $recipient): bool => $recipient instanceof Member && $recipient->no_email,
        );

        return new ResolvedAudience(
            $this->editedLabel($context, $key, $parameter, $removedIds->count()),
            $removedIds->isNotEmpty() || $addedIds->isNotEmpty(),
            $reachable->values(),
            $skipped->values(),
        );
    }

    /**
     * The bulk picks a Host may make for a guest list (ADR-0034 §3): All Members, the Active
     * Members, and the Provisional Members for an org-wide sender (#960), and the live Groups
     * they may pick. The Broadcast rule gives a Group's members its roster; an org-wide sender
     * also gets every Group, which the Broadcast rule does not grant, so it is added here and
     * Broadcasts stay as they are. The root stores no roster and a Container holds none, and
     * All Members already covers the root.
     *
     * @return Collection<int, Audience>
     */
    public function guestAudiences(Member $actor): Collection
    {
        $directory = AudienceContext::directory();

        $categories = collect($this->canPick($actor, $directory, AudienceKey::OneCategory)
            ? [Category::Active, Category::Provisional]
            : [])
            ->map(fn (Category $category): Audience => new Audience(
                AudienceKey::OneCategory,
                $category->value,
                $this->label($directory, AudienceKey::OneCategory, $category->value),
            ));

        $groups = Group::query()->active()
            ->where('slug', '!=', Group::ROOT_SLUG)
            ->where('kind', '!=', Kind::Container)
            ->orderBy('name')
            ->get()
            ->filter(fn (Group $group): bool => $actor->isOrgWideSender()
                || $this->canPick($actor, AudienceContext::group($group), AudienceKey::WholeGroup))
            ->map(fn (Group $group): Audience => new Audience(AudienceKey::WholeGroup, $group->slug, $group->name));

        return collect($this->canPick($actor, $directory, AudienceKey::AllMembers)
            ? [new Audience(AudienceKey::AllMembers, null, $this->label($directory, AudienceKey::AllMembers, null))]
            : [])
            ->concat($categories)
            ->concat($groups)
            ->values();
    }

    /**
     * Resolve a bulk pick to the Members it puts on a guest list, or a 403 when the actor
     * may not pick it. Unlike {@see resolve()} this keeps no-email Members: the flag stops
     * mail, not an Invitation. It keeps only the Members who may be Guests, the same standing
     * a single pick needs ({@see Category::canBeGuest()}).
     *
     * @return Collection<int, Member>
     */
    public function resolveGuests(Member $actor, AudienceKey $key, ?string $parameter = null): Collection
    {
        $picked = $this->guestAudiences($actor)->contains(
            fn (Audience $audience): bool => $audience->key === $key && $audience->parameter === $parameter,
        );

        if (! $picked) {
            throw new AuthorizationException(__('invitations.guests.audience_refused'));
        }

        $context = $key === AudienceKey::WholeGroup
            ? AudienceContext::group(Group::where('slug', $parameter)->firstOrFail())
            : AudienceContext::directory();

        return $this->base($context, $key, $key === AudienceKey::OneCategory ? $parameter : null)
            ->filter(fn (Member $member): bool => $member->category->canBeGuest())
            ->unique(fn (Member $member): int => $member->getKey())
            ->values();
    }

    /**
     * The Members an org-wide or leadership Audience holds — the base set alone, with
     * no picker rule, edits, or no-email skip. The Directory's Who's who list (#699)
     * reads it, so the Directory and email agree on who is in each set. The caller
     * enforces who may see the list.
     *
     * @return Collection<int, Member>
     */
    public function directoryMembers(AudienceKey $key, ?string $parameter = null): Collection
    {
        if ($key === AudienceKey::HandPicked || ! in_array($key, $this->keysFor(ContextType::Directory), true)) {
            throw new InvalidArgumentException("{$key->value} is not a Directory set.");
        }

        return $this->base(AudienceContext::directory(), $key, $parameter)
            ->unique(fn (Member $member): int => $member->getKey())
            ->values();
    }

    /**
     * The structural catalog of Audience keys a context offers, before the picker
     * rule narrows it to a given actor. A Schedule also offers the owning Group's
     * Audiences (§6.3); a Shift offers its Sign-ups alone.
     *
     * @return list<AudienceKey>
     */
    private function keysFor(ContextType $type): array
    {
        $group = [
            AudienceKey::WholeGroup,
            AudienceKey::WholeGroupOnLeave,
            AudienceKey::OneStatus,
            AudienceKey::GroupActive,
            AudienceKey::GroupOfficers,
            AudienceKey::ChildRoster,
            AudienceKey::HandPicked,
        ];

        return match ($type) {
            ContextType::Group => $group,
            ContextType::Schedule => [AudienceKey::SignUpsSchedule, ...$group],
            ContextType::Shift => [AudienceKey::SignUpsShift],
            ContextType::Directory => [
                AudienceKey::AllMembers,
                AudienceKey::AllMembersOnLeave,
                AudienceKey::ActiveProvisional,
                AudienceKey::OneCategory,
                AudienceKey::BoardOfDirectors,
                AudienceKey::CommitteeChairs,
                AudienceKey::AllChairs,
                AudienceKey::HandPicked,
            ],
            ContextType::Member => [AudienceKey::OneMember],
            ContextType::Invitation => [AudienceKey::InvitationGuests, AudienceKey::InvitationNoReply, AudienceKey::InvitationAccepted],
            ContextType::MemberList => [AudienceKey::MemberList],
            ContextType::SavedQuery => [AudienceKey::SavedQuery],
            ContextType::Applicants => [AudienceKey::Applicants],
        };
    }

    /**
     * Whether the actor may pick the Audience in the context — the picker rule.
     * Super-tier inherits everything.
     */
    private function canPick(Member $actor, AudienceContext $context, AudienceKey $key): bool
    {
        if ($actor->isAllDmv()) {
            return true;
        }

        return match ($context->type) {
            ContextType::Directory => match ($key) {
                AudienceKey::BoardOfDirectors,
                AudienceKey::CommitteeChairs,
                AudienceKey::AllChairs => true,
                default => $actor->isOrgWideSender(),
            },
            ContextType::Member => true,
            ContextType::Invitation => $actor->can('send', $context->subject),
            ContextType::MemberList, ContextType::SavedQuery => $actor->hasMemberAdminAuthority(),
            ContextType::Applicants => $actor->hasApplicantAuthority(),
            // Group, Schedule, and Shift are all scoped to a Group.
            default => $this->canPickGroupScoped($actor, $context->owningGroup(), $key),
        };
    }

    /**
     * The picker rule inside a Group-scoped context (§5). The root is the exception:
     * its roster is derived from Category and never stored (ADR-0036 §9) — every listed
     * Member belongs — so its Audiences are org-wide by definition and every one needs an
     * org-wide sender, never the bare "any member of the Group" rule (#506). Super-tier
     * is already handled by the caller.
     */
    private function canPickGroupScoped(Member $actor, Group $group, AudienceKey $key): bool
    {
        if ($group->isRoot()) {
            return $actor->isOrgWideSender();
        }

        return match ($key) {
            AudienceKey::GroupOfficers,
            AudienceKey::ChildRoster => $actor->isOfficerOf($group),
            AudienceKey::SignUpsSchedule,
            AudienceKey::SignUpsShift => $actor->canActAs(Role::Scheduler, $group),
            default => $actor->membershipIn($group) !== null,
        };
    }

    /**
     * The base recipient set an Audience resolves to, before edits and the no-email
     * skip. Duplicates are removed by the caller.
     *
     * @return Collection<int, Member>
     */
    private function base(AudienceContext $context, AudienceKey $key, ?string $parameter): Collection
    {
        return match ($key) {
            AudienceKey::WholeGroup => $this->rosterMembers($context->owningGroup(), onLeave: false),
            AudienceKey::WholeGroupOnLeave => $this->rosterMembers($context->owningGroup(), onLeave: true),
            AudienceKey::GroupActive => $this->membersWithStatus($context->owningGroup(), MembershipStatus::Full),
            AudienceKey::OneStatus => $this->membersWithStatus($context->owningGroup(), $this->status($parameter)),
            AudienceKey::GroupOfficers => $this->officerMembers($context->owningGroup()),
            AudienceKey::ChildRoster => $this->rosterMembers($this->requireChild($context->owningGroup(), $parameter), onLeave: false),
            AudienceKey::SignUpsSchedule => $this->scheduleSignUps($context),
            AudienceKey::SignUpsShift => $this->shiftSignUps($context),
            AudienceKey::AllMembers => $this->membersInCategories($this->currentCategories(withLoa: false)),
            AudienceKey::AllMembersOnLeave => $this->membersInCategories($this->currentCategories(withLoa: true)),
            AudienceKey::ActiveProvisional => $this->membersInCategories([Category::Active, Category::Provisional]),
            AudienceKey::OneCategory => $this->membersInCategories([$this->category($parameter)]),
            AudienceKey::BoardOfDirectors => $this->boardOfDirectors(),
            AudienceKey::CommitteeChairs => $this->chairMembers(topLevelOnly: true),
            AudienceKey::AllChairs => $this->chairMembers(topLevelOnly: false),
            AudienceKey::OneMember => collect([$context->subject]),
            AudienceKey::HandPicked => collect(),
            AudienceKey::InvitationGuests => $this->guestMembers($context->subject),
            AudienceKey::InvitationNoReply => $this->guestMembers($context->subject, Reply::NoReply),
            AudienceKey::InvitationAccepted => $this->guestMembers($context->subject, Reply::Accepted),
            AudienceKey::MemberList, AudienceKey::SavedQuery => $this->recordsMembers($context),
            AudienceKey::Applicants => $this->filteredApplicants($context),
        };
    }

    /**
     * The set an added id must belong to — the page's roster (§5). For a Group (and
     * a Schedule/Shift scoped to one) that is the Group's whole membership; on the
     * Directory, any listed Member; for a Direct message, the one recipient.
     *
     * @return Collection<int, Member>
     */
    private function pageRoster(AudienceContext $context): Collection
    {
        return match ($context->type) {
            ContextType::Directory => Member::query()->inDirectory()->get(),
            ContextType::Member => collect([$context->subject]),
            ContextType::Invitation => $this->guestMembers($context->subject),
            // One Audience and no hand-pick: the list or the run is the whole page.
            ContextType::MemberList, ContextType::SavedQuery => $this->recordsMembers($context),
            ContextType::Applicants => $this->filteredApplicants($context),
            default => $context->owningGroup()->memberships()->with('member')->get()
                ->map(fn (GroupMember $membership): Member => $membership->member),
        };
    }

    /**
     * The Members of a Records office list or Saved query run (ADR-0038 §5, §7): the one Audience
     * such a page offers, and its whole roster.
     *
     * @return Collection<int, Member>
     */
    private function recordsMembers(AudienceContext $context): Collection
    {
        return $context->type === ContextType::MemberList
            ? $context->subject->members()->get()
            : $this->queries->query($context->subject)->get();
    }

    /**
     * The Applicants the list's status filter shows (#929), in the list's order — the one Audience
     * the Applicants list offers, and its whole roster. Applicants, not Members: the send path
     * mails them by the address on the record.
     *
     * @return Collection<int, Applicant>
     */
    private function filteredApplicants(AudienceContext $context): Collection
    {
        return $context->subject->query()->get();
    }

    /**
     * The Invitation's Guests who may still be Guests, optionally only those with one Reply. A Guest
     * whose standing stops qualifying stays on the list and gets no more mail (spec #901).
     *
     * @return Collection<int, Member>
     */
    private function guestMembers(Invitation $invitation, ?Reply $reply = null): Collection
    {
        return $invitation->guests()
            ->when($reply !== null, fn ($query) => $query->where('reply', $reply))
            ->whereHas('member', fn ($query) => $query->canBeGuest())
            ->with('member')
            ->get()
            ->map(fn (Guest $guest): Member => $guest->member)
            ->values();
    }

    /**
     * The Group's memberships in present standing (§5) — `canSignUp()` true — as
     * Members; with `onLeave`, the LOA memberships join them.
     *
     * @return Collection<int, Member>
     */
    private function rosterMembers(Group $group, bool $onLeave): Collection
    {
        return $group->memberships()->with('member')->get()
            ->filter(fn (GroupMember $membership): bool => $membership->status->canSignUp()
                || ($onLeave && $membership->status === MembershipStatus::Loa))
            ->map(fn (GroupMember $membership): Member => $membership->member)
            ->values();
    }

    /**
     * The Group's memberships with exactly the given within-Group standing.
     *
     * @return Collection<int, Member>
     */
    private function membersWithStatus(Group $group, MembershipStatus $status): Collection
    {
        return $group->memberships()->with('member')->get()
            ->filter(fn (GroupMember $membership): bool => $membership->status === $status)
            ->map(fn (GroupMember $membership): Member => $membership->member)
            ->values();
    }

    /**
     * The Group's officers — memberships holding at least one Role (§5).
     *
     * @return Collection<int, Member>
     */
    private function officerMembers(Group $group): Collection
    {
        return $group->memberships()->with(['member', 'roles'])->get()
            ->filter(fn (GroupMember $membership): bool => $membership->roles->isNotEmpty())
            ->map(fn (GroupMember $membership): Member => $membership->member)
            ->values();
    }

    /**
     * Distinct Members with a Sign-up on any Shift of the context's Schedule that
     * ends now or later (§5).
     *
     * @return Collection<int, Member>
     */
    private function scheduleSignUps(AudienceContext $context): Collection
    {
        return $context->subject->shifts()
            ->where('ends_at', '>=', now())
            ->with('signUps.member')
            ->get()
            ->flatMap(fn (Shift $shift): Collection => $shift->signUps
                ->map(fn (SignUp $signUp): Member => $signUp->member))
            ->values();
    }

    /**
     * Distinct Members with a Sign-up on the context's Shift (§5).
     *
     * @return Collection<int, Member>
     */
    private function shiftSignUps(AudienceContext $context): Collection
    {
        return $context->subject->signUps()->with('member')->get()
            ->map(fn (SignUp $signUp): Member => $signUp->member)
            ->values();
    }

    /**
     * The DMV Executive Group's roster in present standing — the Board of Directors
     * (§5). Empty when no Executive Group is seeded.
     *
     * @return Collection<int, Member>
     */
    private function boardOfDirectors(): Collection
    {
        $executive = Group::executive();

        return $executive !== null ? $this->rosterMembers($executive, onLeave: false) : collect();
    }

    /**
     * The Chair-role holders across active Groups (§5): every active Group at any
     * depth for All Chairs; only the top-level Groups — those whose nearest
     * non-container ancestor is the root — for Committee Chairs.
     *
     * @return Collection<int, Member>
     */
    private function chairMembers(bool $topLevelOnly): Collection
    {
        $groups = Group::query()->active()->with(['memberships.roles', 'memberships.member'])->get();

        if ($topLevelOnly) {
            $topLevel = $this->topLevelGroupIds();
            $groups = $groups->filter(fn (Group $group): bool => $topLevel->contains($group->getKey()));
        }

        return $groups
            ->flatMap(fn (Group $group): Collection => $group->memberships
                ->filter(fn (GroupMember $membership): bool => $membership->roles->contains('role', Role::Chair))
                ->map(fn (GroupMember $membership): Member => $membership->member))
            ->values();
    }

    /**
     * The ids of the top-level Groups — those a legacy top-level committee maps to:
     * a Group whose nearest non-container ancestor is the root (§5). Walked in memory
     * over one lightweight query so the ancestor climb is not N+1.
     *
     * @return Collection<int, int>
     */
    private function topLevelGroupIds(): Collection
    {
        $all = Group::query()->get(['id', 'parent_id', 'kind', 'slug'])->keyBy('id');

        return $all
            ->filter(function (Group $group) use ($all): bool {
                $ancestor = $group->parent_id !== null ? $all->get($group->parent_id) : null;

                while ($ancestor !== null) {
                    if ($ancestor->kind !== Kind::Container) {
                        return $ancestor->slug === Group::ROOT_SLUG;
                    }

                    $ancestor = $ancestor->parent_id !== null ? $all->get($ancestor->parent_id) : null;
                }

                return false;
            })
            ->keys();
    }

    /**
     * Members whose DMV-wide Category is one of the given set.
     *
     * @param  list<Category>  $categories
     * @return Collection<int, Member>
     */
    private function membersInCategories(array $categories): Collection
    {
        return Member::query()
            ->whereIn('category', array_map(fn (Category $category): string => $category->value, $categories))
            ->get();
    }

    /**
     * The current DMV-wide Categories — the Current Category group (§5). Without LOA
     * for "All Members"; with it for "All Members and on leave", the six current
     * Categories. Not "any access tier": Admin, Security and Volunteer have one since
     * #1176, and an all-Members send must not reach them.
     *
     * @return list<Category>
     */
    private function currentCategories(bool $withLoa): array
    {
        return array_values(array_filter(
            Category::inGroup(CategoryGroup::Current),
            fn (Category $category): bool => $withLoa || $category !== Category::Loa,
        ));
    }

    /**
     * The parameter values to expand a key into for the menu — the distinct statuses
     * present in the Group, the Categories present among Members other than the
     * departed (the non-member standings stay reachable, ADR-0038 §4), or the Group's
     * children. Non-parameterised keys expand to a single null.
     *
     * @return list<?string>
     */
    private function parametersFor(AudienceContext $context, AudienceKey $key): array
    {
        return match ($key) {
            AudienceKey::OneStatus => $context->owningGroup()->memberships()->get()
                ->map(fn (GroupMember $membership): string => $membership->status->value)
                ->unique()->sort()->values()->all(),
            AudienceKey::OneCategory => Member::query()->get(['category'])
                ->map(fn (Member $member): Category => $member->category)
                ->unique()
                ->reject(fn (Category $category): bool => $category->isDeparted())
                ->map(fn (Category $category): string => $category->value)
                ->sort()->values()->all(),
            AudienceKey::ChildRoster => $context->owningGroup()->children()->orderBy('display_order')
                ->pluck('slug')->all(),
            default => [null],
        };
    }

    /**
     * The label the menu shows and the record stores. Chrome for the fixed
     * Audiences; content — passed through as authored — for the parameterised ones.
     */
    private function label(AudienceContext $context, AudienceKey $key, ?string $parameter): string
    {
        return match ($key) {
            AudienceKey::OneStatus => (string) __('group.standing.'.$this->status($parameter)->value),
            AudienceKey::OneCategory => (string) __('member.standing.'.$this->category($parameter)->value),
            AudienceKey::ChildRoster => $this->requireChild($context->owningGroup(), $parameter)->name,
            AudienceKey::OneMember => $this->memberName($context->subject),
            AudienceKey::SignUpsSchedule => (string) __('audience.sign_ups_schedule', ['schedule' => $context->subject->name]),
            AudienceKey::MemberList => (string) __('audience.member_list', ['list' => __('records.list.'.$context->subject->value)]),
            AudienceKey::SavedQuery => $context->subject->name,
            AudienceKey::Applicants => (string) __('audience.applicants', [
                'status' => __('applicants.status.'.$context->subject->statusWord()),
            ]),
            default => (string) __('audience.'.$key->value),
        };
    }

    /**
     * The stored label with the "N removed" suffix when the picker removed anyone
     * (§6); the plain label otherwise.
     */
    private function editedLabel(AudienceContext $context, AudienceKey $key, ?string $parameter, int $removed): string
    {
        $label = $this->label($context, $key, $parameter);

        return $removed > 0
            ? (string) __('audience.edited', ['label' => $label, 'count' => $removed])
            : $label;
    }

    /**
     * Reject edits that reach outside their bounds (§5): a removed id not in the
     * resolved Audience, or an added id not on the page's roster.
     *
     * @param  Collection<int, Member>  $base
     * @param  Collection<int, Member>  $roster
     * @param  Collection<int, int>  $removedIds
     * @param  Collection<int, int>  $addedIds
     */
    private function assertEditsInBounds(Collection $base, Collection $roster, Collection $removedIds, Collection $addedIds): void
    {
        $baseIds = $base->map(fn (Member|Applicant $recipient): int => $recipient->getKey());

        if ($removedIds->diff($baseIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'removed' => __('validation.in', ['attribute' => 'removed']),
            ]);
        }

        if ($addedIds->diff($roster->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'added' => __('validation.in', ['attribute' => 'added']),
            ]);
        }
    }

    /**
     * The child Group named by the parameter, or a 422 when the parameter names no
     * child of the context Group.
     */
    private function requireChild(Group $parent, ?string $slug): Group
    {
        $child = $parent->children()->where('slug', $slug)->first();

        if ($child === null) {
            throw ValidationException::withMessages([
                'parameter' => __('validation.exists', ['attribute' => 'parameter']),
            ]);
        }

        return $child;
    }

    /**
     * The MembershipStatus named by the parameter, or a 422 when it names none.
     */
    private function status(?string $parameter): MembershipStatus
    {
        $status = $parameter !== null ? MembershipStatus::tryFrom($parameter) : null;

        if ($status === null) {
            throw ValidationException::withMessages([
                'parameter' => __('validation.in', ['attribute' => 'parameter']),
            ]);
        }

        return $status;
    }

    /**
     * The Category named by the parameter, or a 422 when it names none.
     */
    private function category(?string $parameter): Category
    {
        $category = $parameter !== null ? Category::tryFrom($parameter) : null;

        if ($category === null) {
            throw ValidationException::withMessages([
                'parameter' => __('validation.in', ['attribute' => 'parameter']),
            ]);
        }

        return $category;
    }

    private function memberName(Member $member): string
    {
        return trim($member->first_name.' '.$member->last_name);
    }
}
