<?php

namespace App\Http\Controllers;

use App\Actions\AddMember;
use App\Enums\Category;
use App\Http\Requests\StoreMemberRequest;
use App\Models\Member;
use App\Support\LocalizedUrl;
use App\Support\PersonMatches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Add member (#1215, ADR-0038 §5), from the Current Member list. The form first asks for the
 * existing records that match the names or email ({@see PersonMatches}), each linking its Member
 * record; a save opens the new Member's record so the office fills in the rest.
 */
class AddMemberController extends Controller
{
    public function matches(Request $request): JsonResponse
    {
        Gate::authorize('create', Member::class);

        $matches = PersonMatches::for(
            $request->string('first_name')->toString(),
            $request->string('last_name')->toString(),
            $request->string('email')->toString(),
        );

        return response()->json([
            'matches' => $matches->map(fn (Member $member): array => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'email' => $member->email,
                'standing' => $member->category->value,
                'href' => LocalizedUrl::path('officer.members.record', ['member' => $member->id]),
            ])->values(),
        ]);
    }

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
