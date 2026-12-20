<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\MemberList;
use App\Features\PeopleRecords;
use App\Http\Resources\MemberResource;
use App\Models\Member;
use App\Support\LocalizedUrl;
use App\Support\PersonMatches;
use App\Support\RouteSegments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Member lists (#919, ADR-0038 §5): Officer Tools → Members. One route with a {list} word,
 * in the page's language; a bare /officer/members opens Current. Sorted by last name, searched by
 * its start, as the Legacy app's "Search for Last Name". Applicants is its own page (#928).
 */
class MemberListController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request, ?string $list = null): Response
    {
        Gate::authorize('administer-members');

        $memberList = $list === null
            ? MemberList::Current
            : MemberList::tryFrom(RouteSegments::canonical($list, app()->getLocale()));

        abort_if($memberList === null, 404);

        $members = $memberList->members();

        // The Applicants word belongs to the Applicants page, registered ahead of this route.
        abort_if($members === null, 404);

        $query = $request->query('q');
        $search = is_string($query) && trim($query) !== '' ? trim($query) : null;

        // Add member (#1215): on the Current list, behind PeopleRecords.
        $canAddMember = $memberList === MemberList::Current
            && PeopleRecords::isOnFor($request->user())
            && $request->user()->can('create', Member::class);

        return Inertia::render('officer/members/Index', [
            'list' => $memberList->value,
            'tabs' => MemberList::tabs(),
            'actions' => $memberList->rowActions(),
            'canSendEmail' => $memberList->offersSendEmail(),
            'canAddMember' => $canAddMember,
            'categories' => $canAddMember ? array_map(fn (Category $category) => $category->value, Category::cases()) : [],
            // The Add member search's matches, asked for by the dialog as the names and email are
            // typed (a partial reload, ADR-0005). Empty where there is no Add member.
            'memberMatches' => Inertia::optional(fn (): array => $canAddMember ? self::matches($request) : []),
            'search' => $search,
            'members' => $members
                ->when($search, fn ($rows, string $term) => $rows->whereLike('last_name', addcslashes($term, '%_\\').'%'))
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->orderBy('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(fn (Member $member) => (new MemberResource($member))->recordsListRow()),
        ]);
    }

    /**
     * The existing records that match the typed names or email ({@see PersonMatches}), each
     * linking its Member record.
     *
     * @return list<array{id: int, first_name: string, last_name: string, email: string|null, standing: string, href: string}>
     */
    private static function matches(Request $request): array
    {
        return PersonMatches::for(
            $request->string('match_first_name')->toString(),
            $request->string('match_last_name')->toString(),
            $request->string('match_email')->toString(),
        )
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'email' => $member->email,
                'standing' => $member->category->value,
                'href' => LocalizedUrl::path('officer.members.record', ['member' => $member->id]),
            ])
            ->values()
            ->all();
    }
}
