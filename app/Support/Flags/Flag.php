<?php

namespace App\Support\Flags;

use App\Models\Member;
use App\Policies\MeetingPolicy;

/**
 * A Feature flag (ADR-0042 §10–§12): a Pennant class-based feature, resolved for the signed-in
 * Member. Each flag lives in `app/Features`, sets its `$name`, and names its cleanup issue in
 * CLEANUP_ISSUE (§12; FlagCleanupIssueTest fails CI on a flag without one).
 *
 * Pennant stores one value per flag, under the rollout scope: the flag's {@see Rollout}, who it
 * is on for. A Member's answer is worked out from that Rollout in {@see before()}, so it is never
 * stored per Member and a switch takes effect on the next request. Check a flag the Pennant way,
 * `Feature::active(SomeFlag::class)`, or gate a route with `EnsureFeaturesAreActive`.
 *
 * A flag only hides; it never grants. Authorization runs as normal behind it. One documented
 * exception: the `meetings` flag also widens who sees a Group's Meetings list, from its members
 * to every signed-in Member (ADR-0044 §3, {@see MeetingPolicy::viewAny()}).
 */
abstract class Flag
{
    /** The flag's name in commands, props and the switch log (kebab-case). */
    public string $name;

    /** The issue that removes this flag once it is on for everyone (ADR-0042 §12). */
    public const ?int CLEANUP_ISSUE = null;

    /**
     * Pennant's resolver, reached only for the rollout scope: the Rollout a flag starts with
     * before anyone switches it. Every flag is on for everyone on staging, off elsewhere.
     *
     * @return array<string, mixed>
     */
    public function resolve(mixed $scope): array
    {
        return Rollout::default()->toArray();
    }

    /**
     * Pennant's before hook. The rollout scope falls through to storage; a Member is on when
     * the Rollout includes them; anything else (a guest) is off.
     */
    public function before(mixed $scope): ?bool
    {
        if ($scope === Rollout::SCOPE) {
            return null;
        }

        return $scope instanceof Member && Rollout::of($this->name)->includes($scope);
    }
}
