/**
 * The roster's DMV-wide standing marker (#877). A Group roster shows each Member's standing
 * in that Group; a viewer who manages the roster also sees the Member's DMV-wide standing
 * (Category) when it is not Active — the legacy "DMV Status" column, Chair and Secretary only.
 * The two standings stay separate: a Category change never touches the Group standing.
 *
 * Pure over the delivered row: `standing` already rides on it (`MemberResource`), and the
 * manager hint is the server's `can.manageRoster`, off on the root DMV Group.
 */

/** The DMV-wide standing to mark on the row, or null when there is nothing to mark. */
export function dmvStandingMarker(standing: string, canManage: boolean): string | null {
    return canManage && standing !== 'active' ? standing : null;
}

/**
 * Which membership actions a roster manager's row menu offers for a within-Group standing
 * (#1011 follow-up). A departed membership (Resigned, Deceased) has no standing or roles left
 * to manage and cannot be resigned again: a Resigned row offers Reinstate instead, which
 * returns it to Full with no roles. Deceased is never reinstated from the roster.
 */
export function rosterMembershipActions(groupStanding: string): { manage: boolean; resign: boolean; reinstate: boolean } {
    const departed = groupStanding === 'resigned' || groupStanding === 'deceased';

    return { manage: !departed, resign: !departed, reinstate: groupStanding === 'resigned' };
}
