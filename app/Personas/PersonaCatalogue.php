<?php

namespace App\Personas;

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Group;
use Database\Seeders\DemoSeeder;

/**
 * The persona catalogue (ADR-0009 dev half, PRD #220 / #221): the single source
 * of truth for the curated dev/QA Personas the role-switcher operates on. A code
 * artifact by design — not a DB column, not the dropped `is_persona` flag — since
 * staging never holds real data, curation belongs in code where it can't drift.
 *
 * Three consumers read from here, so all three stay in sync by construction:
 *   1. {@see DemoSeeder} seeds exactly these Personas.
 *   2. the switcher's grouped picker (its list, labels and functional grouping).
 *   3. the impersonation allowlist ({@see emails()} / {@see has()}) — the switcher
 *      refuses to become any account not catalogued here.
 *
 * Group slugs below match the curated tree in {@see DemoSeeder}
 * (a slug that fails to resolve surfaces loudly when the seeder runs). Emails are
 * realistic `first.last@dmv.test` with a known dev password.
 */
final class PersonaCatalogue
{
    // Group slugs the placements target — kept in step with the curated tree.
    private const EXECUTIVE = 'executive';

    private const COMMUNICATIONS = 'communications';

    private const RECORDS = 'records';

    private const DOCENTS = 'docents';

    private const DOCENTS_SECTIONS = 'docents-sections';

    private const RECEPTION = 'reception';

    // Program slugs the enrichment placements target — so the impersonated execs and
    // officers read as working volunteers (a President who is also a docent), not as
    // people who belong to a single committee. Kept in step with the curated tree.
    private const GALLERY_INTERPRETERS = 'gallery-interpreters';

    private const VISITOR_GUIDES = 'visitor-guides';

    private const ROMWALKS = 'romwalks';

    private const ROMFORYOU = 'romforyou';

    private const TEXTILES = 'friends-of-textiles-costume';

    // Stable email handles the seeder re-exports for its historical constants.
    public const CHAIR_EMAIL = 'oliver.bennett@dmv.test';

    public const SCHEDULER_EMAIL = 'james.tremblay@dmv.test';

    // The Member-tasks Persona: the plain Docents Member the help screenshots and a
    // walkthrough of a Member's day are shot as, so the seed keeps her in the states those
    // walk (a seat to drop, a past Shift still owed a visitor count).
    public const MEMBER_EMAIL = 'amara.abara@dmv.test';

    // The Document library Personas (#718, ADR-0030): the Docents Librarian who manages the
    // seeded Docents library, and a Member outside Docents who reads only its Folders shared
    // with every Member.
    public const LIBRARIAN_EMAIL = 'hannah.schmidt@dmv.test';

    public const LIBRARY_READER_EMAIL = 'felix.andersson@dmv.test';

    // The sub-group Chair Persona (#882): chairs Docents › Sections without holding office
    // in Docents, so the sub-group's own Chair view sits beside the Docents Chair's
    // parent-officer view (ADR-0036 §11).
    public const SUBGROUP_CHAIR_EMAIL = 'rosa.delgado@dmv.test';

    // The Records Chair Persona: the bulk-roster member who already chairs Records on
    // staging, so her email keeps the roster's index suffix (DemoSeeder::memberPool()).
    public const RECORDS_CHAIR_EMAIL = 'leila.dubois42@dmv.test';

    // People records (#1206, spec #1205): the Donor in Friends of Textiles & Costume, and the
    // Security desk account that reads Emergency information.
    public const DONOR_EMAIL = 'harriet.osei@dmv.test';

    public const SECURITY_EMAIL = 'desmond.clarke@dmv.test';

    /**
     * Every catalogued Persona, in picker order (grouped by function).
     *
     * @return list<Persona>
     */
    public static function all(): array
    {
        return [
            // Operator — the maintainer identity the switcher runs from (the canonical
            // dev/QA login). Holds support-operator access, NOT super-tier: operating
            // the switcher is a maintainer power, deliberately split from org authority
            // so the President no longer doubles as the engineer. Force-filled
            // support_operator; no Group placement — operator reach is out-of-band.
            new Persona('operator@dmv.test', 'Support', 'Operator', PersonaGroup::Operator, 'Support Operator · Maintainer', operator: true),

            // Super-tier — org authority (President / VPs). No longer the switcher's
            // runner; these are fixtures you impersonate INTO to exercise org-wide
            // reach. Force-filled super_tier, in the Executive Group — plus the program
            // memberships a real exec carries (they came up through the programs), so
            // an impersonated President's My-Groups reads believably. These extra
            // placements hold no roles, so they add no authority beyond super_tier.
            new Persona('margaret.chen@dmv.test', 'Margaret', 'Chen', PersonaGroup::SuperTier, 'President · Executive', superTier: true, placements: [
                new PersonaPlacement(self::EXECUTIVE),
                new PersonaPlacement(self::DOCENTS),
                new PersonaPlacement(self::GALLERY_INTERPRETERS),
            ]),
            new Persona('david.okafor@dmv.test', 'David', 'Okafor', PersonaGroup::SuperTier, 'Vice-President · Executive', superTier: true, placements: [
                new PersonaPlacement(self::EXECUTIVE),
                new PersonaPlacement(self::VISITOR_GUIDES),
                new PersonaPlacement(Group::WAYFINDERS_SLUG),
            ]),
            new Persona('susan.wong@dmv.test', 'Susan', 'Wong', PersonaGroup::SuperTier, 'Vice-President · Executive', superTier: true, placements: [
                new PersonaPlacement(self::EXECUTIVE),
                // The docents-who-also-walk overlap, carried by an exec so the pattern
                // is guaranteed present on a named account you can impersonate.
                new PersonaPlacement(self::DOCENTS),
                new PersonaPlacement(self::ROMWALKS),
            ]),

            // Officers — the core roles that attach to any Group regardless of flags.
            // The DMV root has no Chair (its leadership is the executive), so the Chair
            // Persona chairs a real program and, like a real chair, also volunteers in
            // another — here Docents (chaired) plus Gallery Interpreters.
            new Persona(self::CHAIR_EMAIL, 'Oliver', 'Bennett', PersonaGroup::Officers, 'Chair · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, roles: [Role::Chair]),
                new PersonaPlacement(self::GALLERY_INTERPRETERS),
            ]),
            new Persona(self::SUBGROUP_CHAIR_EMAIL, 'Rosa', 'Delgado', PersonaGroup::Officers, 'Chair · Docents › Sections', placements: [
                new PersonaPlacement(self::DOCENTS),
                new PersonaPlacement(self::DOCENTS_SECTIONS, roles: [Role::Chair]),
            ]),
            // The Records Chair (Feedback item 105): Chair of the Group that stewards member
            // administration, so Records testers can see its Chair view. Catalogued under her
            // bulk-roster email, so the roster draw reuses this row: she keeps the name and
            // the other Groups testers already know her by, and stays the only Leila Dubois.
            new Persona(self::RECORDS_CHAIR_EMAIL, 'Leila', 'Dubois', PersonaGroup::Officers, 'Chair · Records', placements: [
                new PersonaPlacement(self::RECORDS, roles: [Role::Chair]),
            ]),
            // Secretary and Treasurer sit on the Executive committee — a real Group —
            // alongside the President / VPs. Governance & Operations is now a page-less
            // container (PRD #289), so officers no longer attach to the section itself.
            new Persona('elena.rossi@dmv.test', 'Elena', 'Rossi', PersonaGroup::Officers, 'Secretary · Executive', placements: [
                new PersonaPlacement(self::EXECUTIVE, roles: [Role::Secretary]),
                new PersonaPlacement(self::RECEPTION),
            ]),
            new Persona('marcus.patel@dmv.test', 'Marcus', 'Patel', PersonaGroup::Officers, 'Treasurer · Executive', placements: [
                new PersonaPlacement(self::EXECUTIVE, roles: [Role::Treasurer]),
                new PersonaPlacement(self::ROMFORYOU),
            ]),

            // Stewards — authority via membership in the stewarding Group (ADR-0011);
            // Records stewards member administration.
            new Persona('priya.nair@dmv.test', 'Priya', 'Nair', PersonaGroup::Stewards, 'Member Admin · Records', placements: [
                new PersonaPlacement(self::RECORDS),
                new PersonaPlacement(self::VISITOR_GUIDES),
            ]),

            // Roles — capability-backed roles, each on a Group whose flag is on.
            new Persona(self::SCHEDULER_EMAIL, 'James', 'Tremblay', PersonaGroup::Roles, 'Scheduler · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, roles: [Role::Scheduler]),
            ]),
            new Persona(self::LIBRARIAN_EMAIL, 'Hannah', 'Schmidt', PersonaGroup::Roles, 'Librarian · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, roles: [Role::Librarian]),
            ]),
            new Persona('ravi.singh@dmv.test', 'Ravi', 'Singh', PersonaGroup::Roles, 'Statistician · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, roles: [Role::Statistician]),
            ]),
            // A Group Officer who posts to her Group's News (ADR-0040).
            new Persona('nadia.haddad@dmv.test', 'Nadia', 'Haddad', PersonaGroup::Roles, 'Secretary · Communications', placements: [
                new PersonaPlacement(self::COMMUNICATIONS, roles: [Role::Secretary]),
            ]),

            // Standings — varied within-Group standings on no-office memberships.
            new Persona('tomas.novak@dmv.test', 'Tomas', 'Novak', PersonaGroup::Standings, 'Trainee · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, MembershipStatus::Trainee),
            ]),
            new Persona('clara.moreau@dmv.test', 'Clara', 'Moreau', PersonaGroup::Standings, 'On Leave · Docents', placements: [
                new PersonaPlacement(self::DOCENTS, MembershipStatus::Loa),
            ]),
            // Also the Document library reader outside Docents (LIBRARY_READER_EMAIL).
            new Persona(self::LIBRARY_READER_EMAIL, 'Felix', 'Andersson', PersonaGroup::Standings, 'Full Member · Reception', placements: [
                new PersonaPlacement(self::RECEPTION),
            ]),
            new Persona('ingrid.lindqvist@dmv.test', 'Ingrid', 'Lindqvist', PersonaGroup::Standings, 'Emeritus · Reception', placements: [
                new PersonaPlacement(self::RECEPTION, MembershipStatus::Emeritus),
            ]),
            new Persona('diego.costa@dmv.test', 'Diego', 'Costa', PersonaGroup::Standings, 'Transitional · Reception', placements: [
                new PersonaPlacement(self::RECEPTION, MembershipStatus::Transitional),
            ]),

            // Members — plain Full memberships with no roles and no super-tier, each
            // spanning several top-level Groups the way a real volunteer does (Leah also
            // holds the Secretary role in Textiles, for Add donor and Donations, #1206). The
            // descriptor lists every top-level Group (abbreviated) so a tester can find
            // "a Visitor Guides member" in the picker; each Persona also holds all
            // sub-groups beneath those Groups. Between them they cover every active Group
            // except Executive (the super-tier trio and officers cover it) and Records
            // (the Records steward covers it); archived cohorts are left out. Awards confers org-wide mail by membership
            // (ADR-0024 §5), so it sits on Julien, keeping Amara (the help-shoot
            // Member) a plain member.
            new Persona(self::MEMBER_EMAIL, 'Amara', 'Abara', PersonaGroup::Members, 'Docents, Reception', placements: self::plain([
                self::DOCENTS, self::RECEPTION,
            ])),
            new Persona('julien.gagnon@dmv.test', 'Julien', 'Gagnon', PersonaGroup::Members, 'GDR, LAF, Hands-on Tours, Comms, Membership, Chairs\' Corner, Sys Services, Awards', placements: self::plain([
                'guides-du-rom', 'les-amis-francophiles',
                'dmv-hands-on-tours', 'hands-on-tours-social', 'hands-on-tours-training', 'vetting',
                self::COMMUNICATIONS, 'membership', 'chairs-corner', 'system-services', 'awards',
            ])),
            new Persona('mei.lin@dmv.test', 'Mei', 'Lin', PersonaGroup::Members, 'GI, Visitor Guides, Visitor Wayfinders, Reception', placements: self::plain([
                self::GALLERY_INTERPRETERS, 'gallery-interpreters-events',
                self::VISITOR_GUIDES,
                Group::WAYFINDERS_SLUG, 'documentation', 'shadow-shift-vetting-volunteers', 'social-committee', 'osiris-rex-volunteers',
                self::RECEPTION, 'library',
            ])),
            new Persona('fiona.macleod@dmv.test', 'Fiona', 'MacLeod', PersonaGroup::Members, 'ROMWalks, ROMForYou, Social, DEI, Health & Safety', placements: self::plain([
                self::ROMWALKS, 'brochure-committee', 'education', 'pr-committee', 'script-vetting',
                'statistical', 'romwalks-training', 'walker-vetting',
                self::ROMFORYOU, 'content-development', 'team-leads-adult-presentations', 'outreach', 'adapted-presentations',
                'social', 'dei-committee', 'health-safety',
            ])),
            new Persona('beatriz.silva@dmv.test', 'Beatriz', 'Silva', PersonaGroup::Members, 'ROMTravel, ROMBus, Special Projects, Governance, Nominations, Endowments', placements: self::plain([
                'romtravel', 'admin-committee', 'feasibility-committee', 'support-roles', 'rombus',
                'special-projects', 'auschwitz-exhibition-tours', 'burton-lim-fieldnotes', 'dmv-archive-inventory',
                'lady-bird-beetle', 'osiris-rex-return', 'palaeo-field-notes', 'rom-ebird-records', 'transcribe-interview-tapes',
                'governance', 'nominations', 'endowments',
            ])),
            new Persona('leah.friedman@dmv.test', 'Leah', 'Friedman', PersonaGroup::Members, 'Secretary · Textiles; FEA, FSA, FOP, FES, Assoc. Friends, First Magnitude', placements: [
                new PersonaPlacement(self::TEXTILES, roles: [Role::Secretary]),
                ...self::plain([
                    'bishop-white-fea', 'friends-of-global-south-asia-fsa',
                    'adopt-a-journal', 'donor-friends', 'education-subcommittee',
                    'newsletter-subcommittee', 'programs-events',
                    'friends-of-palaeontology-fop', 'vertebrate-palaeontology', 'friends-of-earth-space-fes',
                    'associated-friends', 'first-magnitude',
                ]),
            ]),
            // Negative — no-authority accounts. The departed Persona is Resigned
            // both DMV-wide (Category) and within its Group (standing), exercising
            // both exclusion axes (Directory keys on Category; My-Groups on standing).
            new Persona('sven.larsson@dmv.test', 'Sven', 'Larsson', PersonaGroup::Negative, 'Resigned · Docents', category: Category::Resigned, placements: [
                new PersonaPlacement(self::DOCENTS, MembershipStatus::Resigned),
            ]),
            // A non-member standing: no access tier, no Directory listing, reached through the
            // "one Category" Audience (ADR-0038 §4). Her one Group is a Friends Group she
            // gives to, with Donor standing (ADR-0038 §16, #1206).
            new Persona(self::DONOR_EMAIL, 'Harriet', 'Osei', PersonaGroup::Negative, 'Donor · Friends of Textiles & Costume', category: Category::Donor, placements: [
                new PersonaPlacement(self::TEXTILES, MembershipStatus::Donor),
            ]),
            // The ROM security desk (#1206, ADR-0038 §4): Category Security, Limited, no Group.
            // Its emergency contact comes from the seeded record like every Member's.
            new Persona(self::SECURITY_EMAIL, 'Desmond', 'Clarke', PersonaGroup::Negative, 'Security desk · no Group', category: Category::Security),

            // First sign-in — no v2 password yet (#1177, ADR-0035 §7). Sign in at /login with the
            // email and the last 4 characters of the Membership number (any letter case), then
            // Set password. Every reseed takes the password away again. Ruth's number ends in
            // letters (type "07ab"); Kenji's has spaces around it in the record (type "4321");
            // Agnes's is too short, so only "Forgot password" gets her in.
            new Persona('ruth.ibrahim@dmv.test', 'Ruth', 'Ibrahim', PersonaGroup::FirstSignIn, 'First sign-in · number ends in letters', placements: [
                new PersonaPlacement(self::RECEPTION),
            ], membershipNumber: 'R5507AB'),
            new Persona('kenji.watanabe@dmv.test', 'Kenji', 'Watanabe', PersonaGroup::FirstSignIn, 'First sign-in · digits, padded', placements: [
                new PersonaPlacement(self::DOCENTS),
            ], membershipNumber: '  R0984321  '),
            new Persona('agnes.mercier@dmv.test', 'Agnes', 'Mercier', PersonaGroup::FirstSignIn, 'First sign-in · number too short', placements: [
                new PersonaPlacement(self::RECEPTION),
            ], membershipNumber: 'R12'),
        ];
    }

    /**
     * Plain Full placements, no roles, in each of the given Groups.
     *
     * @param  list<string>  $slugs
     * @return list<PersonaPlacement>
     */
    private static function plain(array $slugs): array
    {
        return array_map(fn (string $slug) => new PersonaPlacement($slug), $slugs);
    }

    /**
     * The impersonation allowlist: the emails the switcher may become. Sourced
     * from {@see all()} so list and allowlist can never drift.
     *
     * @return list<string>
     */
    public static function emails(): array
    {
        return array_map(fn (Persona $persona) => $persona->email, self::all());
    }

    /** Whether the given email is a catalogued Persona (the allowlist check). */
    public static function has(string $email): bool
    {
        return in_array($email, self::emails(), true);
    }
}
