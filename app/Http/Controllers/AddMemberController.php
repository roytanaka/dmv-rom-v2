<?php

namespace App\Http\Controllers;

use App\Actions\AddMember;
use App\Enums\Category;
use App\Http\Requests\StoreMemberRequest;
use App\Support\LocalizedUrl;
use Illuminate\Http\RedirectResponse;

/**
 * Add member (#1215, ADR-0038 §5), from the Current Member list. The form first shows the existing
 * records that match the names or email (the list page's `memberMatches`, {@see MemberListController});
 * a save opens the new Member's record so the office fills in the rest.
 */
class AddMemberController extends Controller
{
    public function store(StoreMemberRequest $request, AddMember $action): RedirectResponse
    {
        $member = $action->add(
            $request->safe()->only(['first_name', 'last_name', 'email']),
            Category::from($request->validated('category')),
            $request->user(),
        );

        return redirect(LocalizedUrl::path('officer.members.record', ['member' => $member->id]));
    }
}
