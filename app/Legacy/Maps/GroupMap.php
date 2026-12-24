<?php

namespace App\Legacy\Maps;

use App\Enums\GroupLogo;
use App\Enums\Kind;
use App\Legacy\Importers\GroupImporter;
use App\Models\Group;

/**
 * Where each Legacy committee sits in v2's Group tree (spec #1114). Read by
 * {@see GroupImporter}.
 *
 * Legacy's `Committee` table is flat and names each committee by a short symbol. v2 has a tree:
 * the DMV root, three section Containers under it, and the committees under those. The slugs
 * are the ones the seeded org tree uses, so a Group that v2 already has is matched by its slug
 * and keeps its v2 settings.
 *
 * The slug, kind and place of a section are only used when the import first makes the Group.
 */
final class GroupMap
{
    /** The pseudo-committee every Member belongs to: v2's root Group. Symbols are lowercase here. */
    public const ROOT = 'members';

    /** Legacy's landing page and tree root: rows in `Committee`, but not committees. */
    public const SKIPPED = ['home', 'root'];

    /**
     * Committees v2 has no Group for. Legacy's `invitation` committee is a workaround: a page that
     * carried the e-Vite Hosting and RSVP menus, its roster and its how-to library. In v2
     * Invitations are a feature of their own (ADR-0034), so the committee, its roster, its library
     * and an Applicant's placement in it are left out without a warning.
     */
    public const DROPPED = ['invitation'];

    public const GOVERNANCE = 'governance-operations';

    public const PROGRAMS = 'programs';

    public const FRIENDS = 'friends';

    /**
     * The section Containers, by slug. Legacy has no row for them and v2 cannot make one in the
     * app, so the import makes them. The root's own sub-committees go under Governance.
     *
     * @var array<string, array{name: string, display_order: int}>
     */
    public const SECTIONS = [
        self::GOVERNANCE => ['name' => 'Governance & Operations', 'display_order' => 0],
        self::PROGRAMS => ['name' => 'Programs', 'display_order' => 1],
        self::FRIENDS => ['name' => 'Friends', 'display_order' => 3],
    ];

    /**
     * Each committee by symbol: its slug, its Kind, its section (null: under the root) and its logo.
     * The logo is named here, not worked out from the slug (see {@see GroupLogo}); a committee with
     * no artwork has none, and shows the generic mark (#1243).
     *
     * @var array<string, array{slug: string, kind: Kind, section: string|null, display_order?: int, logo?: GroupLogo}>
     */
    public const COMMITTEES = [
        'docent' => ['slug' => 'docents', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::Docents],
        'gdr' => ['slug' => 'guides-du-rom', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::GuidesDuRom],
        'famis' => ['slug' => 'les-amis-francophiles', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::LesAmisFrancophiles],
        'hot' => ['slug' => 'dmv-hands-on-tours', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::DmvHandsOnTours],
        'gi' => ['slug' => 'gallery-interpreters', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::GalleryInterpreters],
        'outreach' => ['slug' => 'romforyou', 'kind' => Kind::Program, 'section' => self::PROGRAMS],
        'vg' => ['slug' => 'visitor-guides', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::VisitorGuides],
        'special' => ['slug' => Group::WAYFINDERS_SLUG, 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::VisitorWayfinders],
        'walker' => ['slug' => 'romwalks', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::Romwalks],
        'reception' => ['slug' => 'reception', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::Reception],
        'rombus' => ['slug' => 'rombus', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::Rombus],
        'romtravel' => ['slug' => 'romtravel', 'kind' => Kind::Program, 'section' => self::PROGRAMS, 'logo' => GroupLogo::Romtravel],
        'bw' => ['slug' => 'bishop-white-fea', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS, 'logo' => GroupLogo::BishopWhiteFea],
        'fsa' => ['slug' => 'friends-of-global-south-asia-fsa', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS, 'logo' => GroupLogo::FriendsOfGlobalSouthAsiaFsa],
        'ftc' => ['slug' => 'friends-of-textiles-costume', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS, 'logo' => GroupLogo::FriendsOfTextilesCostume],
        'fcc' => ['slug' => 'friends-of-the-canadian-collections', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS],
        'fop' => ['slug' => 'friends-of-palaeontology-fop', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS, 'logo' => GroupLogo::FriendsOfPalaeontologyFop],
        'fes' => ['slug' => 'friends-of-earth-space-fes', 'kind' => Kind::StandingCommittee, 'section' => self::FRIENDS, 'logo' => GroupLogo::FriendsOfEarthSpaceFes],
        // Special Projects sits between Programs and Friends.
        'project' => ['slug' => 'special-projects', 'kind' => Kind::StandingCommittee, 'section' => null, 'display_order' => 2],
        'bio' => ['slug' => 'biodiversity', 'kind' => Kind::StandingCommittee, 'section' => null],
    ];

    /** The slug of a committee the map names, the root included; null for a symbol it does not know. */
    public static function slug(string $symbol): ?string
    {
        return $symbol === self::ROOT ? Group::ROOT_SLUG : (self::COMMITTEES[$symbol]['slug'] ?? null);
    }

    /**
     * The Kind a new sub-group gets, from the committee it is under: the root's sub-committees
     * are standing committees, Special Projects holds projects, and the rest are working groups.
     */
    public static function subGroupKind(string $symbol): Kind
    {
        return match ($symbol) {
            self::ROOT => Kind::StandingCommittee,
            'project' => Kind::Project,
            default => Kind::WorkingGroup,
        };
    }
}
