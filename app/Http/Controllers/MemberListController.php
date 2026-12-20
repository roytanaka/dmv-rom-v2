<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\MemberList;
use App\Features\PeopleRecords;
use App\Http\Resources\MemberResource;
use App\Models\Member;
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

        return Inertia::render('officer/members/Index', [
            'list' => $memberList->value,
            'tabs' => MemberList::tabs(),
            'actions' => $memberList->rowActions(),
            'canSendEmail' => $memberList->offersSendEmail(),
            // Add member (#1215): on the Current list, behind PeopleRecords.
            'canAddMember' => $memberList === MemberList::Current
                && PeopleRecords::isOnFor($request->user())
                && $request->user()->can('create', Member::class),
            'categories' => array_map(fn (Category $category) => $category->value, Category::cases()),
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
}
