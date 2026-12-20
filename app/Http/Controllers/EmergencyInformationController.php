<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\CategoryGroup;
use App\Http\Resources\MemberResource;
use App\Models\Member;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Emergency information page (#1208, ADR-0038 §4): every Member in the Current Category
 * group, sorted by last name, with their phones, emergency contact and home address, so the
 * Security desk can reach a Member's family. Read-only and unpaged; the page searches and prints on the client.
 */
class EmergencyInformationController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('viewEmergencyInformation', Member::class);

        return Inertia::render('officer/members/EmergencyInformation', [
            'members' => Member::query()
                ->whereIn('category', Category::inGroup(CategoryGroup::Current))
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->orderBy('id')
                ->get()
                ->map(fn (Member $member) => (new MemberResource($member))->emergencyInformationRow())
                ->values(),
        ]);
    }
}
