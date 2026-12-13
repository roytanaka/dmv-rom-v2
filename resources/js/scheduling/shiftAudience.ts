// The "Who can sign up" rules the Shift forms share (#1012, ADR-0021 §4). The server re-checks
// every write; these only decide what the form offers.

export type ShiftAudienceValue = 'group' | 'open' | 'chosen';

/**
 * The audience options: Group and Open always; Chosen groups while the Group has "Choose who can
 * sign up" on, or on the edit of a Shift that is already Chosen, so the server's "pick Group or
 * Open" error lands on a choice the Scheduler can see.
 */
export function shiftAudienceOptions(settingOn: boolean, editingChosen: boolean): ShiftAudienceValue[] {
    return settingOn || editingChosen ? ['group', 'open', 'chosen'] : ['group', 'open'];
}

/** A Chosen pick with nothing ticked starts from the owning Group, which can be unticked. */
export function seededChosenGroups(audience: string, picked: number[], ownerId: number | null): number[] {
    return audience === 'chosen' && picked.length === 0 && ownerId !== null ? [ownerId] : picked;
}
