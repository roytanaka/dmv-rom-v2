<?php

namespace App\Policies;

use App\Features\Meetings;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Member;
use App\Support\Meetings\MeetingParticipants;

/**
 * Authorization for a Group's meetings (#190, #193, PRD #186; #1193, #1195, ADR-0044). Managing
 * meetings (create / update / publish / unpublish / copy / delete, and uploadFile / removeFile
 * for its files) is for a Secretary or Chair of the Group (plus the super-tier), never a parent
 * Group's officers.
 *
 * Behind the `meetings` flag (ADR-0044 §3): any signed-in Member sees the list, drafts stay with
 * those who manage, only a draft may be deleted, and a meeting's papers (description, video
 * link, files) open for its Participants, those who manage, and the super-tier. Flag off, the
 * list is members-only as before ({@see viewAny()}).
 *
 * The super-tier short-circuit lives in a single `Gate::before` (AppServiceProvider) and is never
 * re-checked here — so rules that must hold for the super-tier too (`has_meetings`, delete only
 * drafts) are also enforced in the Form Requests and controller.
 */
class MeetingPolicy
{
    /**
     * Who may see a Group's meetings list, only while the Group's meetings capability is on.
     * Flag on, any signed-in Member (ADR-0044 §3, amending ADR-0037 §2). Flag off, a member of
     * the Group; on the root DMV Group membership is derived from Category (ADR-0036 §9).
     */
    public function viewAny(Member $actor, Group $group): bool
    {
        if (! $group->has_meetings) {
            return false;
        }

        return Meetings::isOnFor($actor) || $actor->isMemberOf($group);
    }

    /**
     * Who may open a meeting's papers — its description, video link and files (ADR-0044 §3): a
     * Participant of a published meeting, or whoever manages the meeting's Group. A draft opens
     * only to those who manage it.
     */
    public function viewFiles(Member $actor, Meeting $meeting): bool
    {
        if ($this->canManageMeetingsFor($actor, $meeting->group)) {
            return true;
        }

        return $meeting->group->has_meetings
            && $meeting->is_published
            && MeetingParticipants::includes($meeting, $actor);
    }

    /**
     * Who may add a meeting to a Group: a Secretary or Chair of that Group, and only while its
     * meetings capability is on.
     */
    public function create(Member $actor, Group $group): bool
    {
        return $this->canManageMeetingsFor($actor, $group);
    }

    /**
     * Who may edit a meeting: an officer of the Group that owns it.
     */
    public function update(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may publish a draft (ADR-0044 §5): those who manage the Group.
     */
    public function publish(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may move a published meeting back to draft (ADR-0044 §5): those who manage the Group.
     */
    public function unpublish(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may copy a meeting into a new draft (ADR-0044 §5): those who manage the Group.
     */
    public function copy(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may upload a file to a meeting, or replace its agenda or minutes (ADR-0044 §4): those
     * who manage the Group.
     */
    public function uploadFile(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may remove a meeting's file (ADR-0044 §4): those who manage the Group.
     */
    public function removeFile(Member $actor, Meeting $meeting): bool
    {
        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * Who may delete a meeting: those who manage the Group. Flag on, only while it is a draft
     * (ADR-0044 §5) — DeleteMeetingRequest holds the super-tier to that too.
     */
    public function delete(Member $actor, Meeting $meeting): bool
    {
        if (Meetings::isOnFor($actor) && $meeting->is_published) {
            return false;
        }

        return $this->canManageMeetingsFor($actor, $meeting->group);
    }

    /**
     * 404 unless the meeting's Group still runs meetings, as its Meetings tab answers. Every
     * meeting route calls it before the policy: the super-tier's `Gate::before` grant skips the
     * policy's capability guard.
     */
    public static function abortUnlessGroupRunsMeetings(Meeting $meeting): void
    {
        abort_unless($meeting->group->has_meetings, 404);
    }

    /**
     * The shared predicate: the actor {@see Member::administers()} the Group (its Secretary or
     * Chair, Chair-implication folded in) *and* the Group's meetings capability is on. The
     * capability guard keeps a Chair of a non-meetings Group from gaining meeting powers.
     */
    private function canManageMeetingsFor(Member $actor, Group $group): bool
    {
        return $group->has_meetings
            && $actor->administers($group);
    }
}
