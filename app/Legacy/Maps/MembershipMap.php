<?php

namespace App\Legacy\Maps;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Legacy\Importers\MembershipImporter;

/**
 * How Legacy's membership tables read as v2 memberships and roles (spec #1114, #1124). Read by
 * {@see MembershipImporter}.
 *
 * Legacy keeps one roster table per committee, named by the committee's symbol (`dmv_docent`),
 * and a `<symbol>Exec` table of free-text positions that point at a roster row. The standing is
 * a `StatusID` from one vocabulary that every committee shares (`committeeToStatus`); the roles
 * are tinyint bits on the roster row, set (1) or set for an assistant (2), both the same power.
 */
final class MembershipMap
{
    /**
     * The committees with a roster table, by symbol, with the `<symbol>Exec` column that holds
     * the roster row's ID. The DMV root has none: its membership is the Member's Category
     * (ADR-0036 §9). `bio` has no tables.
     *
     * @var array<string, string>
     */
    public const ROSTERS = [
        'bw' => 'commID',
        'docent' => 'DocentID',
        'famis' => 'commID',
        'fcc' => 'commID',
        'fes' => 'commID',
        'fop' => 'commID',
        'fsa' => 'commID',
        'ftc' => 'commID',
        'gdr' => 'GDRID',
        'gi' => 'GIID',
        'hot' => 'commID',
        'invitation' => 'commID',
        'outreach' => 'ORMemberID',
        'project' => 'commID',
        'reception' => 'commID',
        'rombus' => 'RombusID',
        'romtravel' => 'commID',
        'special' => 'commID',
        'vg' => 'VgID',
        'walker' => 'WalkerID',
    ];

    /** Les Amis Francophiles: its membership follows Guides du ROM's, as Legacy writes it. */
    public const FOLLOWER = 'famis';

    public const LEADER = 'gdr';

    /**
     * Legacy's role bits and the v2 role each one is. Docents call the vetting power Education,
     * GDR Evaluation; GenInfo edits the General Info library; GroupTour adds group tours.
     * Every other bit (isPrimary, Trainer, ShortNotice, Leader, the Outreach type bits) is not
     * a role and is left out.
     *
     * @var array<string, Role>
     */
    public const ROLE_BITS = [
        'Chair' => Role::Chair,
        'isChair' => Role::Chair,
        'Secretary' => Role::Secretary,
        'Treasurer' => Role::Treasurer,
        'Statistician' => Role::Statistician,
        'Scheduler' => Role::Scheduler,
        'Vetting' => Role::Vetting,
        'Education' => Role::Vetting,
        'Evaluation' => Role::Vetting,
        'Librarian' => Role::Librarian,
        'GenInfo' => Role::Librarian,
        'GroupTour' => Role::Booker,
    ];

    /**
     * Legacy's Admin `StatusID`: a roster row that gives someone access to a committee without
     * membership, often with role bits set. Legacy leaves these rows out of every roster, picker
     * and mailing list. They are an access workaround, so the import skips them and their roles
     * (#1224): v2 grants that access through its own tiers.
     */
    public const ADMIN = 0;

    /**
     * The v2 standing of a Legacy `StatusID`, or null for one Legacy does not have.
     * {@see ADMIN} is not a standing. `5` is Provisional or Transitional, `110` is the Resigned
     * GDR writes into Les Amis.
     */
    public static function status(int $statusId): ?MembershipStatus
    {
        return match ($statusId) {
            8 => MembershipStatus::Inactive,
            1 => MembershipStatus::Full,
            2 => MembershipStatus::Loa,
            3 => MembershipStatus::Emeritus,
            4 => MembershipStatus::Trainee,
            5 => MembershipStatus::Transitional,
            6 => MembershipStatus::Auxiliary,
            7 => MembershipStatus::Projects,
            9 => MembershipStatus::Donor,
            10, 110 => MembershipStatus::Resigned,
            99 => MembershipStatus::Deceased,
            default => null,
        };
    }
}
