<?php

use App\Enums\MembershipStatus;
use App\Models\GroupMemberRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;

/**
 * Departure ends authority (#1011, ADR-0011 §1): a Resigned or Deceased membership holds no
 * role. From now on leaving removes the roles as it happens; this clears the rows an earlier
 * departure left behind. Present memberships, on leave and inactive included, keep theirs.
 * Staging reseeds, so this matters only to a long-lived database. Nothing to restore on the
 * way down: the rows granted nothing once the authority checks ignored departed memberships.
 *
 * The legacy import (not built yet) must follow the same rule: it imports no role onto a
 * Resigned or Deceased membership.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        GroupMemberRole::query()
            ->whereHas('groupMember', fn (Builder $membership) => $membership->whereIn('status', MembershipStatus::departedValues()))
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
