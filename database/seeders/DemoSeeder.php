<?php

namespace Database\Seeders;

use App\Enums\ApplicantStatus;
use App\Enums\Category;
use App\Enums\CategoryGroup;
use App\Enums\DepartureReason;
use App\Enums\DocumentKind;
use App\Enums\DocumentVisibility;
use App\Enums\GroupLogo;
use App\Enums\InvitationState;
use App\Enums\Kind;
use App\Enums\LifecycleState;
use App\Enums\ListingVisibility;
use App\Enums\MeetingLinkKind;
use App\Enums\MembershipStatus;
use App\Enums\ObjectStatus;
use App\Enums\ParticipantType;
use App\Enums\PostAudience;
use App\Enums\Reply;
use App\Enums\Role;
use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Enums\StewardshipFunction;
use App\Models\Applicant;
use App\Models\ApplicantCode;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\Donation;
use App\Models\ExhibitionRevenue;
use App\Models\Favourite;
use App\Models\FlashMessage;
use App\Models\Group;
use App\Models\GroupList;
use App\Models\GroupMember;
use App\Models\GroupStewardship;
use App\Models\Guest;
use App\Models\HandlingObject;
use App\Models\HoursAdjustment;
use App\Models\HoursRecord;
use App\Models\Invitation;
use App\Models\Meeting;
use App\Models\MeetingLink;
use App\Models\MeetingParticipant;
use App\Models\Member;
use App\Models\Post;
use App\Models\Qualification;
use App\Models\RenewalSetting;
use App\Models\SavedQuery;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Models\Tour;
use App\Personas\Persona;
use App\Personas\PersonaCatalogue;
use App\Support\DocumentStorage;
use App\Support\OrgTime;
use App\Support\ProfilePhotoStorage;
use App\Support\SafeFilename;
use App\Support\Scheduling\GroupTourSchedule;
use Carbon\CarbonImmutable;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The curated demo data (PRD #139): a believable slice of the real DMV org used
 * to populate staging by hand before a board pitch. Unlike {@see OrgTreeSeeder}
 * — the test-only fixture built from per-slice factories — this seeder is
 * faker-free: every row is created with plain Eloquent, because the factories
 * call `fake()`, a dev-only dependency absent from the `--no-dev` staging build
 * (mirroring how {@see DatabaseSeeder} creates its known login directly).
 *
 * The curated org tree below is the single source of truth (PRD #139): the real
 * DMV committees, programs, working groups, cohorts and projects, transcribed
 * once from the maintainer's handoff comment and living here and nowhere else —
 * not in any markdown doc, GLOSSARY.md, or data file. Changing the org means
 * editing this seeder. Each node is created with `firstOrCreate` keyed on its
 * slug, so re-running heals rather than duplicates.
 *
 * Mapping notes for the transcription:
 * - The source groups its top level into four sections: Governance &
 *   Operations, Programs, Special Projects, and Friends. Three are page-less
 *   container sections (Governance & Operations, Programs, Friends), modelled
 *   as {@see Kind::Container} (PRD #289). Special Projects is a real
 *   coordinating Group, modelled as {@see Kind::StandingCommittee}.
 * - The capability flags are derived from each node's Kind to match the
 *   conventions encoded in {@see GroupFactory}.
 * - Archived exhibition cohorts carry {@see LifecycleState::Archived}; the
 *   active-but-stale event pool (OSIRIS REX VOLUNTEERS, never closed out) stays
 *   lifecycle-Active but its time-boxed window has lapsed, so the lifecycle
 *   filter ({@see Group::scopeActive()}) still catches it as a dead pool.
 * - ROMWalks appears twice in the source comment with differing children; it is
 *   transcribed once as the union of both listings (the second is a superset of
 *   the first plus "Brochure Committee").
 *
 * It is the curated payload of {@see DatabaseSeeder}: every `db:seed` (local
 * `db:fresh` and the staging deploy's `migrate:fresh --seed`) runs it after the
 * ordinary-member login. The super-tier trio the role-switcher operates from
 * lives in the {@see PersonaCatalogue} and is seeded here (#221). The public
 * constants below are stable handles for tests, mirroring {@see OrgTreeSeeder}.
 */
class DemoSeeder extends Seeder
{
    public const ROOT = 'dmv';

    public const COMMITTEE = 'governance-operations';

    public const RECORDS = 'records';

    public const PROGRAM = 'docents';

    public const RECEPTION = 'reception';

    public const GALLERY_INTERPRETERS = 'gallery-interpreters';

    // Historical stable handles, now sourced from the persona catalogue (the
    // single source of truth for persona identities) so list and seed can't drift.
    public const CHAIR_EMAIL = PersonaCatalogue::CHAIR_EMAIL;

    public const COORDINATOR_EMAIL = PersonaCatalogue::SCHEDULER_EMAIL;

    /**
     * The base for the synthetic `meeting_id` on a seeded meeting-hours row. High enough
     * that it can never collide with a real `meetings` id, and non-zero so the row reads
     * as a meeting row rather than the no-meeting sentinel
     * ({@see HoursRecord::NO_MEETING}). Nothing joins to it — see {@see meetingHours()}.
     */
    private const MEETING_ID_BASE = 900000;

    /**
     * How many of a Group's living roster record hours. A handful, so the fiscal-year
     * matrix prints on a page rather than running to twenty rows a Group.
     */
    private const HOURS_RECORDERS = 6;

    /**
     * Rows an Hours insert statement. Large enough that the whole seed is a handful of
     * statements, small enough to stay well inside the placeholder limit.
     */
    private const HOURS_CHUNK = 500;

    /** The Docents' daily tour labels and the booked one, named as the Docents program names them. */
    private const HIGHLIGHTS_TOUR = 'Museum Highlights';

    private const GALLERY_TOUR = 'Gallery/Theme';

    private const GROUP_TOUR = 'Group Tour';

    /**
     * The Docents' daily roster, start hour => tour label: five one-hour tours from 11:00,
     * one Docent each, every day of the week, the label alternating by hour. This is the
     * legacy weekly template every Docents month is generated from.
     *
     * @var array<int, string>
     */
    private const TOUR_HOURS = [
        11 => self::HIGHLIGHTS_TOUR,
        12 => self::GALLERY_TOUR,
        13 => self::HIGHLIGHTS_TOUR,
        14 => self::GALLERY_TOUR,
        15 => self::HIGHLIGHTS_TOUR,
    ];

    /**
     * A month's Docents group tours (#795, ADR-0032 §1), as day-offsets from the first (all ≤ 24,
     * inside even February). Shaped on a year of legacy bookings: school groups at 10:00 with
     * three or four Docents, paid evening tours with two, a free late-morning member tour with
     * one, and a Spot Paid afternoon, two Docents stationed in a gallery and paid by the
     * docent-hour. Each is a Booking with its client, Tour, booking type and expected visitors; the order
     * number and date are drawn per month in {@see bookings()}.
     *
     * @var list<array{day: int, start: array{int, int}, minutes: int, docents: int, client: string, tour: string, type: string, visitors: int, leader: ?string, comments: ?string}>
     */
    private const DOCENT_BOOKINGS = [
        ['day' => 3, 'start' => [10, 0], 'minutes' => 60, 'docents' => 3, 'client' => 'Bayview Public School', 'tour' => 'Dinosaurs', 'type' => 'Tour Paid', 'visitors' => 64, 'leader' => 'Ms. Okafor', 'comments' => 'Grade 4, three classes.'],
        ['day' => 8, 'start' => [18, 0], 'minutes' => 60, 'docents' => 2, 'client' => 'Collette Tours', 'tour' => 'Museum Highlights', 'type' => 'Tour Paid', 'visitors' => 30, 'leader' => 'Hiro Tanabe', 'comments' => null],
        ['day' => 14, 'start' => [11, 30], 'minutes' => 45, 'docents' => 1, 'client' => 'ROM Members', 'tour' => 'Custom (Group)', 'type' => 'Tour Internal', 'visitors' => 15, 'leader' => null, 'comments' => 'Member preview. Meet at the Weston Entrance.'],
        ['day' => 19, 'start' => [18, 0], 'minutes' => 60, 'docents' => 2, 'client' => 'University of Toronto Alumni', 'tour' => 'Ancient Egypt', 'type' => 'Tour Paid', 'visitors' => 25, 'leader' => 'Dr. Amara Lewis', 'comments' => null],
        ['day' => 24, 'start' => [10, 0], 'minutes' => 75, 'docents' => 4, 'client' => 'Toronto District School Board', 'tour' => 'Family', 'type' => 'Tour Free', 'visitors' => 90, 'leader' => 'Mr. Singh', 'comments' => 'Grade 2. Lunch room booked for 11:30.'],
        ['day' => 11, 'start' => [13, 0], 'minutes' => 120, 'docents' => 2, 'client' => 'Ontario Science Centre Teachers', 'tour' => 'Dinosaurs', 'type' => 'Spot Paid', 'visitors' => 40, 'leader' => null, 'comments' => 'Two Docents stationed in the Dinosaur gallery.'],
    ];

    /**
     * The Statistician's correction to one of last month's Docents group tours (#797, ADR-0032 §7):
     * the school's Tour Paid tour, worked out at 64 visitors × $5, billed at a negotiated $300.
     */
    private const DOCENT_EARNED_CORRECTION = ['client' => 'Bayview Public School', 'amount' => '300.00'];

    /** The Docents' exhibition revenue for last month (#800, ADR-0032 §12), entered on Tour Summary. */
    private const DOCENT_EXHIBITION_REVENUE = '1250.00';

    /**
     * A sample of the Docents' Tour list (#788, ADR-0033 §1): name => [open to all, kinds it is
     * given on]. Museum Highlights and the old app's other hard-coded open tours need no
     * qualification; the trainee Tour is given on the Highlights slot; every gallery theme maps
     * onto Gallery/Theme (the "pick your tour" slot) and the booked Group Tour.
     */
    private const DOCENT_TOURS = [
        'Museum Highlights' => [true, [self::HIGHLIGHTS_TOUR, self::GROUP_TOUR]],
        'Museum Highlights – New Docents' => [false, [self::HIGHLIGHTS_TOUR]],
        'Custom (Group)' => [true, [self::GROUP_TOUR]],
        'Family' => [true, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'ROMCAP' => [true, [self::GROUP_TOUR]],
        'Dinosaurs' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Ancient Egypt' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'First Peoples Art and Culture' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Chinese Architecture' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Gems and Minerals' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Greece and Rome' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Life in Crisis: Biodiversity' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Korea' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Japan' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Textiles and Costume' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Byzantium' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
        'Bat Cave' => [false, [self::GALLERY_TOUR, self::GROUP_TOUR]],
    ];

    public const VISITOR_GUIDES = 'visitor-guides';

    /** The Visitor Guides' two shift types, named as legacy names them. Desk is the watched one. */
    private const DESK = 'Desk';

    private const SHADOW = 'Shadow';

    /**
     * The Visitor Guides' daily desk roster, read off the legacy weekly template and a summer of
     * legacy months: a one-hour Desk shift on every hour from 10:00 to 15:00 with two guides,
     * and a one-seat Shadow shift beside it for a trainee.
     *
     * @var array<int, array{kind: string, capacity: int}>
     */
    private const DESK_ROSTER = [
        ['kind' => self::DESK, 'capacity' => 2],
        ['kind' => self::SHADOW, 'capacity' => 1],
    ];

    /** @var list<int> */
    private const DESK_HOURS = [10, 11, 12, 13, 14, 15];

    /** Months the Visitor Guides also staff Mondays (legacy "2 Week Pattern Summer"). */
    private const DESK_SUMMER_MONTHS = [7, 8];

    public const GUIDES_DU_ROM = 'guides-du-rom';

    /**
     * A sample of GDR's Tour list (#788, ADR-0033 §1), in the shape of {@see DOCENT_TOURS}.
     * Le choix du guide and Les trésors are open to all; every theme maps onto the guide's-choice
     * slot and the booked group visit.
     */
    private const GDR_TOURS = [
        'Le choix du guide' => [true, [self::GUIDES_CHOICE_TOUR]],
        'Les trésors' => [true, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'Les dinosaures' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'L’Égypte ancienne' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'Les Premiers Peuples' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'La Chine' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'Minéraux et pierres précieuses' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
        'La Grèce et Rome' => [false, [self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR]],
    ];

    /**
     * The Docents' booking types (#794, ADR-0032 §6): name => [rate per visitor, rate per
     * docent-hour], in list order. A Tour Paid client pays per visitor; a Spot Paid one pays per
     * docent-hour stationed in a gallery.
     */
    private const DOCENT_BOOKING_TYPES = [
        'Tour Paid' => [5, 0],
        'Tour Free' => [0, 0],
        'Tour Internal' => [0, 0],
        'Spot Paid' => [0, 25],
        'Spot Free' => [0, 0],
    ];

    /** GDR's booking types, the Docents' five named in French ({@see DOCENT_BOOKING_TYPES}). */
    private const GDR_BOOKING_TYPES = [
        'Visite payante' => [5, 0],
        'Visite gratuite' => [0, 0],
        'Visite interne' => [0, 0],
        'Poste payant' => [0, 25],
        'Poste gratuit' => [0, 0],
    ];

    /** The Guides du ROM daily tour and the monthly group tour, named as legacy names them. */
    private const GUIDES_CHOICE_TOUR = 'Le choix du guide';

    private const GDR_GROUP_TOUR = 'Visite de groupe';

    /**
     * The monthly free group tour, read off a year of legacy bookings: one guide, 11:30 to 12:15,
     * on a Saturday late in the month (the fourth Saturday here).
     */
    private const GDR_GROUP_TOUR_SATURDAY = 4;

    /** GDR's monthly group tour as a Booking (#795), in the shape of {@see DOCENT_BOOKINGS}. */
    private const GDR_BOOKING = ['start' => [11, 30], 'minutes' => 45, 'docents' => 1, 'client' => 'École Sainte-Marguerite-Bourgeoys', 'tour' => 'Les trésors', 'type' => 'Visite gratuite', 'visitors' => 22, 'leader' => 'Mme Tremblay', 'comments' => 'Classe de 3e année.'];

    /**
     * The Reception roster, read off the legacy weekly template: three-hour shifts, one volunteer
     * each, from 09:30 and 12:30 Tuesday to Friday, and the morning alone on the weekend. No
     * shift on Monday. Keyed by ISO weekday, 1 (Monday) to 7 (Sunday).
     *
     * @var array<int, list<array{int, int}>>
     */
    private const RECEPTION_ROSTER = [
        2 => [[9, 30], [12, 30]],
        3 => [[9, 30], [12, 30]],
        4 => [[9, 30], [12, 30]],
        5 => [[9, 30], [12, 30]],
        6 => [[9, 30]],
        7 => [[9, 30]],
    ];

    /**
     * The Reception shifts a regular volunteer holds every week, as `ISO weekday-hour`. Legacy
     * fills these near always and leaves the rest mostly open, which puts a month near half full.
     *
     * @var list<string>
     */
    private const RECEPTION_REGULARS = ['2-12', '3-9', '4-9', '5-9', '5-12'];

    /** The Wayfinders' daytime label and their event stations, named as legacy names them. */
    private const WAYFINDING = 'Wayfinding';

    private const MAIN_INFO_DESK = 'Main Info Desk';

    private const LEVEL_1_WAYFINDING = 'Level 1 Wayfinding';

    private const LEVEL_2_MAIN_ELEVATOR = 'Level 2 Main Elevator';

    private const LEVEL_3_WAYFINDING = 'Level 3 Wayfinding';

    private const LEVEL_1_TOTEM_POLES = 'Level 1 Totem Poles';

    private const LEVEL_3_ROTUNDA = 'Level 3 Rotunda/Europe';

    /**
     * The Wayfinders' evening events, read off a year of legacy events. Each is its own one-day
     * Schedule, as legacy runs it: one-hour shifts at a few stations, one to three volunteers a
     * station. `week` and `weekday` place the event in its month (the nth weekday; 0 is the
     * last), and `past` marks the two that also run last month.
     *
     * @var list<array{name: string, week: int, weekday: int, hours: list<array{int, int}>, stations: array<string, int>, past: bool}>
     */
    private const WAYFINDER_EVENTS = [
        [
            'name' => 'Wayfinding - TTNF',
            'week' => 3,
            'weekday' => CarbonImmutable::TUESDAY,
            'hours' => [[16, 0], [17, 0], [18, 0], [19, 0]],
            'stations' => [self::MAIN_INFO_DESK => 2, self::LEVEL_1_WAYFINDING => 3, self::LEVEL_2_MAIN_ELEVATOR => 3, self::LEVEL_3_WAYFINDING => 3],
            'past' => true,
        ],
        [
            'name' => 'ROM After Dark',
            'week' => 0,
            'weekday' => CarbonImmutable::FRIDAY,
            'hours' => [[19, 30], [20, 30], [21, 30]],
            'stations' => [self::MAIN_INFO_DESK => 2, self::LEVEL_1_WAYFINDING => 3, self::LEVEL_2_MAIN_ELEVATOR => 3],
            'past' => true,
        ],
        [
            'name' => 'Members Evening',
            'week' => 2,
            'weekday' => CarbonImmutable::WEDNESDAY,
            'hours' => [[18, 30], [19, 30], [20, 30]],
            'stations' => [self::LEVEL_1_TOTEM_POLES => 1, self::LEVEL_2_MAIN_ELEVATOR => 1, self::LEVEL_3_ROTUNDA => 1],
            'past' => false,
        ],
    ];

    /** @var list<int> */
    private const WAYFINDING_HOURS = [10, 11, 12, 13, 14, 15, 16];

    /** Volunteers on each daytime Wayfinding hour. */
    private const WAYFINDING_SEATS = 5;

    /**
     * The nine Gallery Interpreters stations (ADR-0026 §2), busiest five first. The month weights
     * toward the front five, exactly as the legacy season leans on Teck Earth Sciences, China,
     * Dawn of Life, Egypt and Age of Dinosaurs.
     *
     * @var list<string>
     */
    public const GI_STATIONS = [
        'Teck Earth Sciences',
        'China',
        'Dawn of Life',
        'Egypt',
        'Age of Dinosaurs',
        'Bat Cave',
        'Mammals',
        'Mesoamerica',
        'Textiles & Fashions',
    ];

    /** How many of the nine stations carry the bulk of the roster — the weighted-toward front five. */
    private const GI_BUSY_STATIONS = 5;

    /** The weight a busy station's pick carries over a quiet one, so the front five fill more often. */
    private const GI_BUSY_WEIGHT = 3;

    /** The off-site event station (ADR-0026 §4): an off-site kind whose Objects hold a day either side. */
    private const GI_OFF_SITE_STATION = 'CNE';

    /** Day-offset of the off-site event's first day, and how many consecutive days it runs. */
    private const GI_EVENT_DAY = 15;

    public const GI_EVENT_DAYS = 3;

    /** The off-site event's daily seats: one shift a start, back-to-back so the station never clashes. */
    private const GI_EVENT_STARTS = [[10, 0], [13, 0]];

    private const GI_EVENT_MINUTES = 180;

    /** A GI unit is 45 minutes, one to three of them a shift, weighted about 50 / 27 / 7. */
    private const GI_UNIT_MINUTES = 45;

    /** Objects a self-serve GI shift reserves — three, as the legacy season's rows do. */
    private const GI_OBJECTS_PER_SHIFT = 3;

    /** About four and a half self-serve shifts a GI day: four or five, drawn even, average 4.5. */
    private const GI_SHIFTS_PER_DAY = [4, 5];

    /** Tours that ended within this many days stay unrecorded: the sign-outs still to come. */
    private const UNRECORDED_DAYS = 2;

    /** The name of the recent, all-past Schedule each collecting Group gets its sign-out seats on. */
    public const RECENT_SCHEDULE_NAME = 'Recent shifts';

    /** How far back the recent Schedule opens — comfortably past the last of its Shifts. */
    private const RECENT_SPAN_DAYS = 30;

    /** Seats on each recent Shift (also its capacity, so the roster reads as fully worked). */
    private const RECENT_SEATS = 3;

    /**
     * Day-offsets before now for the recent Shifts — all ended, all inside the outstanding window
     * ({@see SignUp::OUTSTANDING_WINDOW_DAYS}), so the counts land in the current fiscal year and
     * the first Shift's null seats show up on the outstanding-shifts panel.
     */
    private const RECENT_SHIFT_OFFSETS = [3, 10, 17, 24];

    /**
     * The Groups whose only route into Summary Visitor Interactions is hand-typed
     * `extra_interactions` on the Hours tab (ADR-0023 §6): the ones with no per-shift visitor
     * data at all. ROM Travel runs no scheduling, Hands-on Tours and ROMBus have no visitor
     * table, and two Friends committees never staffed a desk. Every one of them needs a row
     * here or it drops out of the report entirely. The DMV root is absent: it stores no
     * memberships (ADR-0036 §9), so {@see hoursRecorders} finds nobody to record on it and its
     * report figures are the subtree roll-up alone.
     *
     * @var list<string>
     */
    private const EXTRA_INTERACTION_GROUPS = [
        'romtravel',
        'dmv-hands-on-tours',
        'rombus',
        'friends-of-palaeontology-fop',
        'friends-of-global-south-asia-fsa',
    ];

    /**
     * The Groups that take donors (#1206, ADR-0038 §16): the seeded Friends Groups and Les Amis,
     * as the import marks them on Beta. The demo tree has no Canadian Collections.
     *
     * @var list<string>
     */
    private const TAKES_DONORS_GROUPS = [
        'bishop-white-fea',
        'friends-of-global-south-asia-fsa',
        'friends-of-textiles-costume',
        'friends-of-palaeontology-fop',
        'friends-of-earth-space-fes',
        'les-amis-francophiles',
    ];

    /**
     * Slugs created so far this run — a guard so two curated nodes that slugify
     * to the same value fail loudly instead of silently merging via firstOrCreate.
     *
     * @var array<string, true>
     */
    private array $seenSlugs = [];

    /**
     * Real "About Us" text by Group slug, copied from legacy (data/group-about-us.php).
     *
     * @var array<string, string>
     */
    private array $aboutUs = [];

    public function run(): void
    {
        $this->seenSlugs = [];
        $this->aboutUs = require __DIR__.'/data/group-about-us.php';
        $this->build($this->tree(), null, 0);

        $unused = array_diff_key($this->aboutUs, $this->seenSlugs);
        if ($unused !== []) {
            throw new RuntimeException('About Us text for unknown demo Group slugs: '.implode(', ', array_keys($unused)));
        }

        $this->roster();
        $this->bulkRoster();
        $this->memberRecords();
        $this->firstSignInPersonas();
        $this->personaRecordLists();
        $this->savedQueries();
        $this->departedMembers();
        $this->applicants();
        $this->applicantCode();
        $this->renewalSettings();
        $this->renewalPersona();
        $this->prunePhotoFiles();
        $this->objects();
        $this->groupLists();
        $this->scheduling();
        $this->afterShiftRecords();
        $this->hours();
        $this->donations();
        $this->posts();
        $this->flashMessages();
        $this->meetings();
        $this->invitations();
        $this->documentLibraries();
        $this->objectDetails();
        $this->favourites();
    }

    /**
     * The curated persona roster (PRD #220 / #221): every catalogued Persona from
     * {@see PersonaCatalogue}, seeded into its Group placements. The catalogue is
     * the single source of truth — this method computes no identities, standings
     * or roles of its own, so the seeded set and the switcher's picker can never
     * drift. It spans the support operator (the switcher's runner), the super-tier
     * trio, the core officer roles, the
     * capability-backed roles (each on a Group whose flag is on), varied membership
     * standings, and the no-authority negatives.
     *
     * Like the rest of this seeder it is faker-free (plain Eloquent) and
     * idempotent: members key on email, memberships on the (Group, Member) pair,
     * and roles/stewardships heal rather than duplicate on re-run.
     */
    private function roster(): void
    {
        foreach (PersonaCatalogue::all() as $persona) {
            $member = $this->personaMember($persona);

            foreach ($persona->placements as $placement) {
                $group = Group::where('slug', $placement->groupSlug)->firstOrFail();

                if ($placement->status === MembershipStatus::Loa) {
                    $this->loaMembership($group, $member);
                } else {
                    $this->membership($group, $member, $placement->status, $placement->roles);
                }
            }
        }

        // The Records Group stewards member administration (ADR-0011): authority
        // is membership in it, not a standalone flag. Org structure, not a Persona.
        $records = Group::where('slug', self::RECORDS)->firstOrFail();
        $this->steward($records, StewardshipFunction::MemberAdmin);

        // The Membership Group runs intake (ADR-0038 §2): it stewards `applicants`. Skips a
        // trimmed tree without it rather than failing.
        if (($membership = $this->findGroup('membership')) !== null) {
            $this->steward($membership, StewardshipFunction::Applicants);
        }

        // The org-wide mail franchise (ADR-0024 §5): the Executive, Records, and
        // Awards Groups may send the org-wide Broadcast Audiences. A member of any of
        // them is an org-wide sender. Org structure, not a Persona; skips a Group
        // absent from a trimmed tree rather than failing.
        foreach ([Group::EXECUTIVE_SLUG, self::RECORDS, 'awards'] as $slug) {
            if (($group = $this->findGroup($slug)) !== null) {
                $this->steward($group, StewardshipFunction::OrgMail);
            }
        }
    }

    /**
     * Create (or heal) the Member behind a catalogued Persona. category is fillable
     * but re-set here so a catalogue change lands on re-seed; super_tier,
     * support_operator and email_verified_at are non-fillable (#153, ADR-0017 §1),
     * force-filled the same way {@see DatabaseSeeder} grants them so neither the
     * super-tier trio nor the operator marker can be set through any form.
     */
    private function personaMember(Persona $persona): Member
    {
        $member = Member::firstOrCreate(['email' => $persona->email], [
            'first_name' => $persona->firstName,
            'last_name' => $persona->lastName,
            'category' => $persona->category,
            'password' => Hash::make('password'),
        ]);

        $member->category = $persona->category;
        $member->forceFill([
            'super_tier' => $persona->superTier,
            'support_operator' => $persona->operator,
            'email_verified_at' => $member->email_verified_at ?? now(),
        ])->save();

        // Named personas always get a photo so the Directory and Roster show faces.
        $this->seedPhoto($member);

        return $member;
    }

    /**
     * Fetch a stable DiceBear avatar for the Member and store it via the ordinary
     * public-disk/UUID pipeline, setting `photo_path`. The seed is the email, so the
     * same persona always gets the same face across reseeds.
     *
     * Best-effort: a network failure, timeout, or rate-limit falls back to no photo
     * (initials) and never fails the seed. Idempotent — skips already-photographed
     * members so a reseed neither refetches nor orphans a second file.
     */
    private function seedPhoto(Member $member): void
    {
        if ($member->photo_path !== null) {
            return;
        }

        try {
            $response = Http::timeout(self::PHOTO_TIMEOUT)
                ->get(sprintf(self::DICEBEAR_URL, rawurlencode($member->email)));
        } catch (Throwable) {
            return;
        }

        if (! $response->successful() || $response->body() === '') {
            return;
        }

        $member->photo_path = (new ProfilePhotoStorage)->putWebp($response->body());
        $member->save();
    }

    /**
     * Delete each photo under profile-photos/ that no Member points at. `migrate:fresh --seed`
     * (every staging deploy) drops the Members but not their photos, so without this each
     * reseed leaves the last set of avatars behind. Photos a Member still points at stay, so
     * a reseed on a live database loses nothing. Same rule as {@see pruneDocumentFiles()}.
     */
    private function prunePhotoFiles(): void
    {
        $storage = new ProfilePhotoStorage;
        $referenced = Member::whereNotNull('photo_path')->pluck('photo_path')->flip();

        collect(Storage::disk('public')->files(ProfilePhotoStorage::DIRECTORY))
            ->reject(fn (string $path) => $referenced->has($path))
            ->each(fn (string $path) => $storage->delete($path));
    }

    /** How many generated volunteers populate the bulk roster. */
    private const POOL_SIZE = 90;

    /**
     * Photograph 1-in-N generated volunteers: a realistic mix that shows the
     * initials fallback, and modest request volume so the endpoint isn't hammered
     * on each staging deploy's `migrate:fresh --seed`.
     */
    private const PHOTO_EVERY = 3;

    /**
     * The DiceBear HTTP avatar endpoint (v10.x): a stable, per-seed WebP. DiceBear
     * core is MIT; the "lorelei" style is CC BY 4.0 — attribution "Avatars by
     * DiceBear, Lorelei by Lisa Wischofsky, CC BY 4.0" — fine for internal demo seed
     * data. `%s` is the URL-encoded seed (the email), `size=512` matches the photo
     * pipeline's square target so the bytes drop in without re-processing.
     */
    private const DICEBEAR_URL = 'https://api.dicebear.com/10.x/lorelei/webp?size=512&seed=%s';

    /** Seconds to wait on each best-effort avatar fetch before giving up to initials. */
    private const PHOTO_TIMEOUT = 5;

    /**
     * A populated demo roster on top of the curated handful above: ~90 generated
     * volunteers spread across every Group by the affinity model in {@see distribute}
     * so each Group page shows a believable roster whose overlaps a DMV member would
     * recognise. The root DMV Group gets no rows: its membership is derived from each
     * Member's Category and never stored (ADR-0020 §B, ADR-0036 §9) — the Directory is
     * its roster. Like the rest of this seeder it is faker-free (a deterministic curated
     * name pool, not fake()) so it runs under the --no-dev staging build, and idempotent
     * (members key on email, memberships on the (Group, Member) pair), so re-seeding
     * heals not duplicates.
     */
    private function bulkRoster(): void
    {
        $pool = $this->memberPool();
        $this->distribute($pool);
    }

    /**
     * Fill the Member record's fields (#917, ADR-0038 §3) on every Member, personas and bulk
     * roster alike, so the Records pages are never empty. Derived from the email hash, so a
     * reseed lands the same values.
     */
    private function memberRecords(): void
    {
        $year = (int) now()->year;
        $fees = ['Active', 'Active-SR', 'Active-ST', 'Sust', 'LOA'];
        $mentors = ['Alex Morgan', 'Sam Chen', 'Priya Nair', 'Louise Tremblay'];
        // A home address, so the Saved query labels (#924) print a full address.
        $streets = ['Bloor Street West', 'Avenue Road', 'Queen Street East', 'Dundas Street West', 'Yonge Street'];
        // City and the first letters of its postal codes.
        $cities = [['Toronto', 'M5R'], ['Toronto', 'M4K'], ['Toronto', 'M6P'], ['Mississauga', 'L5B'], ['Markham', 'L3R']];

        Member::query()->orderBy('id')->each(function (Member $member) use ($year, $fees, $mentors, $streets, $cities): void {
            $hash = $this->hash((string) $member->email);
            $entryYear = $year - 2 - $hash % 26;
            // Awards up to last year, so this year's are still to come and the next award year
            // lands this year for about one Member in five (the Saved query demo, #923).
            $awards = (int) floor(($year - 1 - $entryYear) / 5);
            $lastAwardYear = $awards > 0 ? $entryYear + $awards * 5 : null;
            $paidThrough = $hash % 4 === 0 ? $year - 1 : $year;
            $lifetime = $hash % 13 === 0;

            [$city, $postalArea] = $cities[($hash >> 3) % count($cities)];

            $member->forceFill([
                'address_street' => sprintf('%d %s', 10 + $hash % 990, $streets[$hash % count($streets)]),
                'address_city' => $city,
                'address_province' => 'ON',
                'address_postal_code' => sprintf('%s %dA%d', $postalArea, $hash % 10, ($hash >> 4) % 10),
                'membership_number' => sprintf('R%06d', $hash % 1000000),
                'membership_expiry' => $lifetime ? null : sprintf('%d-%02d-01', $year + 1 + $hash % 2, 1 + $hash % 12),
                'membership_lifetime' => $lifetime,
                'amount_paid' => 25,
                'paid_through_year' => $paidThrough,
                'fee_category' => $fees[$hash % count($fees)],
                'entry_year' => $entryYear,
                'service_awards' => array_map(fn (int $step) => ($step * 5).' yr', $awards > 0 ? range(1, min($awards, 12)) : []),
                'last_award_year' => $lastAwardYear,
                'next_award_year' => ($lastAwardYear ?? $entryYear) + 5,
                'emergency_contact' => $mentors[($hash + 1) % count($mentors)],
                'emergency_contact_number' => sprintf('416-555-%04d', $hash % 10000),
                'newsletter_opt_in' => $hash % 5 !== 0,
                'status_date' => sprintf('%d-09-01', $entryYear),
                'code_of_conduct_year' => $paidThrough,
                'renewal_year' => $paidThrough,
                'renewal_status' => 'Active',
                'renewal_placements' => 'Current Group placements confirmed.',
                'mentor_name' => $mentors[$hash % count($mentors)],
                'volunteer_experience' => 'Community museum guide and school library helper.',
                'past_experience' => 'Retired from a career in teaching.',
                'education' => 'BA, University of Toronto.',
                'notes' => sprintf("%d-03-15 DMV Records: Renewal received.\n%d-09-01 DMV Records: Welcome package sent.", $paidThrough, $entryYear),
            ])->saveQuietly();

            $this->categoryHistory($member, $entryYear);
        });
    }

    /**
     * Write a Category history (#920, ADR-0038 §4) that ends at the Member's seeded Category, so
     * the record is never empty: Provisional on entry, Active a year on, then the current
     * standing when it is neither. The newest entry sets the status date, as the action would.
     * Rewritten on each seed, so a reseed lands the same rows.
     */
    private function categoryHistory(Member $member, int $entryYear): void
    {
        $entries = [[Category::Provisional, sprintf('%d-09-01', $entryYear)]];

        if (! in_array($member->category, [Category::Provisional, Category::PreActive], true)) {
            $entries[] = [Category::Active, sprintf('%d-09-01', $entryYear + 1)];
        }

        if (! in_array($member->category, [Category::Active, Category::Provisional], true)) {
            $entries[] = [$member->category, OrgTime::now()->subMonth()->toDateString()];
        }

        $reason = in_array($member->category, [Category::Resigned, Category::Withdrawn], true)
            ? DepartureReason::Moved
            : null;

        $member->categoryChanges()->delete();

        foreach ($entries as [$category, $date]) {
            $member->categoryChanges()->create([
                'category' => $category->value,
                'date' => $date,
                'departure_reason' => $category === $member->category ? $reason : null,
            ]);
        }

        $member->forceFill(['status_date' => end($entries)[1], 'departure_reason' => $reason])->saveQuietly();
    }

    /**
     * The First sign-in Personas (#1177, ADR-0035 §7): no password and the catalogued Membership
     * number, set after {@see memberRecords()} deals every Member a number. Every reseed takes the
     * password away again, so the First sign-in and Set password can be tried once more.
     */
    private function firstSignInPersonas(): void
    {
        foreach (PersonaCatalogue::all() as $persona) {
            if (! $persona->isFirstSignIn()) {
                continue;
            }

            Member::where('email', $persona->email)->firstOrFail()->forceFill([
                'password' => null,
                'membership_number' => $persona->membershipNumber,
            ])->save();
        }
    }

    /**
     * Give a few Personas the Member record's structured lists (#918, ADR-0038 §3, §10):
     * languages, a Service award and a board position, whatever the hash dealt them above.
     */
    private function personaRecordLists(): void
    {
        $year = (int) now()->year;

        $lists = [
            PersonaCatalogue::CHAIR_EMAIL => [
                'languages' => [['en', true, true, true], ['fr', true, true, false]],
                'position' => ['Past President', sprintf('%d-%d', $year - 6, $year - 4)],
            ],
            PersonaCatalogue::SCHEDULER_EMAIL => [
                'languages' => [['en', true, true, true], ['asl', true, false, false]],
                'position' => ['Treasurer', sprintf('%d-%d', $year - 3, $year - 1)],
            ],
            PersonaCatalogue::MEMBER_EMAIL => [
                'languages' => [['en', true, true, true], ['Italian', true, false, false]],
                'position' => ['Member at Large', (string) ($year - 2)],
            ],
        ];

        foreach ($lists as $email => $list) {
            $member = Member::where('email', $email)->firstOrFail();

            foreach ($list['languages'] as [$code, $speaks, $reads, $writes]) {
                $member->languages()->updateOrCreate(
                    ['language_code' => $code],
                    ['speaks' => $speaks, 'reads' => $reads, 'writes' => $writes],
                );
            }

            [$position, $years] = $list['position'];
            $member->boardPositions()->updateOrCreate(['position' => $position], ['years' => $years]);

            $member->forceFill([
                'entry_year' => $year - 11,
                'service_awards' => ['5 yr', '10 yr'],
                'last_award_year' => $year - 1,
                'next_award_year' => $year + 4,
            ])->saveQuietly();
        }
    }

    /**
     * Three Saved queries (#923, ADR-0038 §7) as the Records office keeps them, and the two Members
     * that give the second and third a row: a Current Member with no email and one who resigned
     * last year. Keyed on the query name and the Member's name, so a reseed heals them.
     */
    private function savedQueries(): void
    {
        $year = (int) OrgTime::now()->year;

        $this->recordsDemoMember('Marguerite', 'Okonkwo-Bell', Category::Active, [
            [Category::Provisional, sprintf('%d-09-01', $year - 8)],
            [Category::Active, sprintf('%d-09-01', $year - 7)],
        ]);
        $this->recordsDemoMember('Theodore', 'Vasquez-Lin', Category::Resigned, [
            [Category::Provisional, sprintf('%d-09-01', $year - 12)],
            [Category::Active, sprintf('%d-09-01', $year - 11)],
            [Category::Resigned, sprintf('%d-06-15', $year - 1)],
        ], 'theodore.vasquez-lin@dmv.test');

        $queries = [
            'Service awards this year' => [
                'clauses' => [['source' => 'member', 'field' => 'next_award_year', 'operator' => 'is', 'value' => (string) $year]],
                'output_columns' => ['first_name', 'last_name', 'entry_year', 'last_award_year', 'next_award_year', 'service_awards'],
            ],
            'Active with no email' => [
                'clauses' => [
                    ['source' => 'member', 'field' => 'category', 'operator' => 'is', 'value' => Category::Active->value],
                    ['source' => 'member', 'field' => 'email', 'operator' => 'is', 'value' => ''],
                ],
                'output_columns' => ['first_name', 'last_name', 'phone', 'address_city'],
            ],
            'Resigned last year' => [
                'clauses' => [
                    ['source' => 'member', 'field' => 'category_group', 'operator' => 'is', 'value' => CategoryGroup::Resigned->value],
                    ['source' => 'member', 'field' => 'status_date', 'operator' => 'greater_than', 'value' => sprintf('%d-12-31', $year - 2)],
                    ['source' => 'member', 'field' => 'status_date', 'operator' => 'less_than', 'value' => sprintf('%d-01-01', $year)],
                ],
                'output_columns' => ['first_name', 'last_name', 'category', 'departure_reason', 'status_date', 'category_history'],
            ],
        ];

        foreach ($queries as $name => $query) {
            SavedQuery::updateOrCreate(['name' => $name], [...$query, 'conjunction' => 'and', 'sort' => 'last_name']);
        }
    }

    /**
     * Two Members who left long ago (#921, ADR-0038 §6), so the Deceased list and the Remove
     * personal data preview are not empty: both status dates fall before the page's default
     * year. Keyed on the Member's name, so a reseed heals them.
     */
    private function departedMembers(): void
    {
        $year = (int) OrgTime::now()->year;

        $this->recordsDemoMember('Winifred', 'Ashdown', Category::Resigned, [
            [Category::Provisional, sprintf('%d-09-01', $year - 20)],
            [Category::Active, sprintf('%d-09-01', $year - 19)],
            [Category::Resigned, sprintf('%d-05-31', $year - 10)],
        ], 'winifred.ashdown@dmv.test');
        $this->recordsDemoMember('Bartholomew', 'Iqbal-Reyes', Category::Deceased, [
            [Category::Provisional, sprintf('%d-09-01', $year - 30)],
            [Category::Active, sprintf('%d-09-01', $year - 29)],
            [Category::Deceased, sprintf('%d-02-14', $year - 9)],
        ]);
    }

    /**
     * A dozen Applicants (#928, ADR-0038 §8) across the seven statuses, mentored by the Membership
     * Group's roster: some entered by the office, one by the applicant and still unassigned, one
     * placed, one closed as Incomplete. Keyed on email, so a reseed heals them. Skips a trimmed
     * tree without Membership.
     */
    private function applicants(): void
    {
        $membership = $this->findGroup('membership');

        if ($membership === null) {
            return;
        }

        $roster = GroupMember::where('group_id', $membership->id)
            ->whereIn('status', MembershipStatus::belongingValues())
            ->with(['member', 'roles'])
            ->get();
        $chair = $roster->first(fn (GroupMember $row) => $row->roles->contains('role', Role::Chair))?->member;
        $mentors = $roster->map(fn (GroupMember $row) => $row->member)->values();

        if ($mentors->isEmpty()) {
            return;
        }

        $placement = $this->findGroup(self::GALLERY_INTERPRETERS) ?? $membership;
        $today = OrgTime::today();

        // first, last, status, days ago, mentor index (null: unassigned), languages
        $rows = [
            ['Amara', 'Okeke', ApplicantStatus::New, 3, null, ['en', 'fr']],
            ['Benoît', 'Lavoie', ApplicantStatus::New, 6, 0, ['fr']],
            ['Chen', 'Wei', ApplicantStatus::New, 10, 1, ['en']],
            ['Dalia', 'Haddad', ApplicantStatus::AssignedForInterview, 18, 0, ['en', 'Arabic']],
            ['Ethan', 'Brooks', ApplicantStatus::AssignedForInterview, 25, 2, ['en', 'asl']],
            ['Farah', 'Siddiqui', ApplicantStatus::Accepted, 40, 1, ['en', 'Urdu']],
            ['Gabriel', 'Moreau', ApplicantStatus::Accepted, 45, 0, ['fr', 'en']],
            ['Hana', 'Kobayashi', ApplicantStatus::Placed, 60, 2, ['en', 'Japanese']],
            ['Isaac', 'Mensah', ApplicantStatus::YellowCardCompleted, 75, 1, ['en']],
            ['Julia', 'Rossi', ApplicantStatus::ReadyToGoActive, 90, 0, ['en', 'Italian']],
            ['Kofi', 'Asante', ApplicantStatus::Incomplete, 120, 2, ['en']],
            ['Léa', 'Gagnon', ApplicantStatus::AssignedForInterview, 15, 3, ['fr', 'lsq']],
        ];

        foreach ($rows as $index => [$first, $last, $status, $daysAgo, $mentorIndex, $languages]) {
            $email = Str::ascii(mb_strtolower("{$first}.{$last}")).'@applicant.test';
            $mentor = $mentorIndex === null ? null : $mentors[$mentorIndex % $mentors->count()];
            $enteredBy = $mentorIndex === null ? null : ($chair ?? $mentor);
            $applied = $today->subDays($daysAgo);

            $applicant = Applicant::firstOrNew(['email' => $email]);
            $applicant->forceFill([
                'first_name' => $first,
                'last_name' => $last,
                'phone' => sprintf('416-555-%04d', 2000 + $index),
                'address_street' => sprintf('%d Bloor Street West', 100 + $index * 7),
                'address_city' => 'Toronto',
                'address_province' => 'ON',
                'address_postal_code' => 'M5S 1V'.($index % 10),
                'membership_number' => sprintf('R7%05d', $this->hash($email) % 100000),
                'membership_expiry' => $today->addYear()->toDateString(),
                'emergency_contact' => 'Sam '.$last,
                'emergency_contact_number' => sprintf('416-555-%04d', 3000 + $index),
                'status' => $status,
                'status_date' => $applied->addDays(min($daysAgo, 7))->toDateString(),
                'departure_reason' => $status === ApplicantStatus::Incomplete ? DepartureReason::Schedule : null,
                'placement_group_id' => $status === ApplicantStatus::Placed ? $placement->id : null,
                'mentor_id' => $mentor?->id,
                'entered_by_applicant' => $enteredBy === null,
                'applied_on' => $applied->toDateString(),
                'notes' => $mentor === null ? null : sprintf('%s %s: Application received.', $applied->toDateString(), $mentor->fullName()),
                'created_by' => $enteredBy?->id,
                'updated_by' => $enteredBy?->id,
            ])->save();

            $applicant->languages()->delete();
            foreach ($languages as $code) {
                $applicant->languages()->create(['language_code' => $code, 'speaks' => true, 'reads' => true, 'writes' => $code !== 'asl']);
            }

            if (in_array($status, [ApplicantStatus::Accepted, ApplicantStatus::Placed, ApplicantStatus::YellowCardCompleted, ApplicantStatus::ReadyToGoActive], true)) {
                $this->acceptedApplicantMember($applicant, $mentor);
            }
        }
    }

    /**
     * A published Applicant code (#930), open for a year from the seed, so staging testers reach the
     * public application form after every reseed. One settings row, healed on a reseed.
     */
    private function applicantCode(): void
    {
        $code = ApplicantCode::current();
        $code->forceFill([
            'code' => 'APPLY2026',
            'published' => true,
            'expires_on' => OrgTime::today()->addYear()->toDateString(),
        ])->save();
    }

    /**
     * This year's Renewal, turned on (#937, ADR-0038 §9), with both send dates in the past and
     * placeholder texts, so staging testers see the Renew link and the reminders. No external
     * addresses and no attachment. One settings row, healed on a reseed.
     */
    private function renewalSettings(): void
    {
        $today = OrgTime::today();

        RenewalSetting::current()->forceFill([
            'show_renewal' => true,
            'renewal_year' => $today->year,
            'active_send_date' => $today->copy()->subMonths(3)->toDateString(),
            'sustaining_send_date' => $today->copy()->subMonths(3)->addWeek()->toDateString(),
            'active_message_1' => 'Your DMV renewal for this year is open. Please sign in and choose Renew. (Demo text.)',
            'active_message_2' => 'A last reminder: your DMV renewal is still open. Please sign in and choose Renew. (Demo text.)',
            'sustaining_message_1' => 'Your Sustaining renewal for this year is open. The form is attached. (Demo text.)',
            'sustaining_message_2' => 'A last reminder: your Sustaining renewal is still open. The form is attached. (Demo text.)',
            'external_addresses' => [],
        ])->save();
    }

    /**
     * The member Persona still has this year's Renewal to do (#953), whatever the hash dealt the
     * record above: paid through last year, so the Renew link shows, with last year's code of conduct
     * and form, so step 1 opens. An Active fee, so the Renewal walks every step. The help
     * screenshots for `renewing-your-membership` start from this state.
     */
    private function renewalPersona(): void
    {
        $lastYear = RenewalSetting::current()->renewal_year - 1;

        Member::where('email', PersonaCatalogue::MEMBER_EMAIL)->firstOrFail()->forceFill([
            'paid_through_year' => $lastYear,
            'code_of_conduct_year' => $lastYear,
            'renewal_year' => $lastYear,
            'fee_category' => 'Active',
        ])->saveQuietly();
    }

    /**
     * The Provisional Member an accepted Applicant became (#931), as Accept would have made it on
     * the status date, linked back. Keyed on the Applicant's email, so a reseed reuses it.
     */
    private function acceptedApplicantMember(Applicant $applicant, ?Member $mentor): void
    {
        $member = Member::firstOrNew(['email' => $applicant->email]);
        $statusDate = $applicant->status_date->toDateString();
        $entryYear = (int) substr($statusDate, 0, 4);

        $member->forceFill([
            ...$applicant->only([
                'first_name', 'last_name', 'phone', 'address_street', 'address_city', 'address_province',
                'address_postal_code', 'membership_number', 'membership_expiry', 'emergency_contact', 'emergency_contact_number',
            ]),
            'password' => $member->password ?? Hash::make('password'),
            'category' => Category::Provisional,
            'mentor_name' => $mentor?->fullName(),
            'notes' => $applicant->notes,
            'entry_year' => $entryYear,
            'status_date' => $statusDate,
        ])->save();

        $member->categoryChanges()->delete();
        $member->categoryChanges()->create(['category' => Category::Provisional->value, 'date' => $statusDate]);

        $applicant->forceFill(['member_id' => $member->id, 'entry_year' => $entryYear])->save();
    }

    /**
     * A Member the Saved query demo needs, with a Category history ending at their Category.
     *
     * @param  list<array{0: Category, 1: string}>  $history
     */
    private function recordsDemoMember(string $first, string $last, Category $category, array $history, ?string $email = null): void
    {
        $member = Member::firstOrNew(['first_name' => $first, 'last_name' => $last]);
        $statusDate = end($history)[1];
        $entryYear = (int) substr($history[0][1], 0, 4);
        $reason = $category === Category::Resigned ? DepartureReason::Moved : null;

        $member->forceFill([
            'email' => $email,
            'password' => $member->password ?? Hash::make('password'),
            'category' => $category,
            'phone' => '416-555-0199',
            'address_city' => 'Toronto',
            'membership_number' => sprintf('R9%05d', $this->hash($first.$last) % 100000),
            'entry_year' => $entryYear,
            'paid_through_year' => (int) substr($statusDate, 0, 4),
            'fee_category' => 'Active',
            'next_award_year' => $entryYear + 10,
            'emergency_contact' => 'Sam Chen',
            'emergency_contact_number' => '416-555-0198',
            'notes' => sprintf('%s DMV Records: Category history entered.', $statusDate),
            'status_date' => $statusDate,
            'departure_reason' => $reason,
        ])->save();

        $member->categoryChanges()->delete();

        foreach ($history as [$entry, $date]) {
            $member->categoryChanges()->create([
                'category' => $entry->value,
                'date' => $date,
                'departure_reason' => $entry === $category ? $reason : null,
            ]);
        }
    }

    /**
     * Create (or load) the generated volunteer pool — deterministic so re-running
     * lands the same people. Names pair the two curated lists so every full name is
     * unique across the pool: the first name cycles each lap while the last name is
     * bumped one step per lap, so a second lap never repeats a first-lap pairing
     * (the pool is larger than either list). Email carries the index for stability.
     *
     * @return list<Member>
     */
    private function memberPool(): array
    {
        $first = $this->firstNames();
        $last = $this->lastNames();

        $pool = [];

        for ($i = 0; $i < self::POOL_SIZE; $i++) {
            $lap = intdiv($i, count($first));
            $name = $first[$i % count($first)].' '.$last[($i * 7 + $lap) % count($last)];
            $email = sprintf('%s.%s%02d@dmv.test', Str::lower(Str::before($name, ' ')), Str::lower(Str::after($name, ' ')), $i);

            $member = $this->member($email, $name);

            // A spread of DMV-wide Categories for directory/standing variety; most
            // are Active. forceFill: phone is fillable but only ever set here for the
            // pool, so heal it on the same idempotent pass as the category.
            $member->forceFill([
                'phone' => sprintf('416-555-%04d', $i),
                'category' => $this->categoryFor($i),
            ])->save();

            if ($i % self::PHOTO_EVERY === 0) {
                $this->seedPhoto($member);
            }

            $pool[] = $member;
        }

        return $pool;
    }

    /**
     * The slugs that get no roster and no leadership: the org root (its membership is
     * derived from Category and never stored — ADR-0036 §9; its roster is the Directory
     * and its leadership the super-tier executive) and the
     * {@see Kind::Container} section peers, which are pure scaffolding nobody belongs
     * to — clicking one shows the sub-Groups it organises, not people. Derived from
     * `Kind::Container` (PRD #289), not a hand-listed slug set, so a new container is
     * skipped automatically. `special-projects`, now a real Group, is deliberately
     * absent — it gets a roster and leadership like any coordinating committee.
     *
     * @return list<string>
     */
    private function structuralSlugs(): array
    {
        return array_merge(
            [self::ROOT],
            Group::where('kind', Kind::Container)->pluck('slug')->all(),
        );
    }

    /**
     * Populate every real Group with a believable roster, transcribed in shape (not
     * row-for-row) from the legacy per-program membership tables (dmv_docent,
     * dmv_walker, dmv_gi …). The old spread grabbed people by a blind coprime stride,
     * so rosters were noise; this reproduces the patterns a DMV member would
     * recognise, because they were measured from the live data:
     *
     * - Most volunteers are in one program, a quarter in two, tapering off — and the
     *   pairs that recur cluster (the visitor-facing trio; docents who also walk; the
     *   francophone pair). {@see assignProgramPortfolios}.
     * - A minority carry a Friends-of supporter membership on top {@see assignSupporterMemberships}.
     * - Working groups and cohorts draw from their parent program's roster — a
     *   sub-team volunteer is, in real life, also in the program {@see populateSubteams}.
     * - Committees and special projects staff from the pool {@see populateCommittees}, {@see populateProjects}.
     * - Finally every Group is floored to a small roster and given a Chair + Secretary
     *   so the Overview's "leadership at a glance" populates {@see ensureLeadership}.
     *
     * Committees are populated before their sub-teams so a Friends-of working group
     * draws from a parent that already has members. Every step is deterministic
     * (crc32 of the member email / Group slug — no fake()) and idempotent (memberships
     * key on the (Group, Member) pair, roles on the role), so re-seeding heals.
     *
     * @param  list<Member>  $pool
     */
    private function distribute(array $pool): void
    {
        $this->assignProgramPortfolios($pool);
        $this->guaranteeFrancophoneOverlap($pool);
        $this->assignSupporterMemberships($pool);
        $this->populateCommittees($pool);
        $this->populateSubteams($pool);
        $this->populateProjects($pool);
        $this->ensureLeadership($pool);
    }

    /**
     * Program relative sizes and co-membership clusters, transcribed from the legacy
     * active-membership counts: Gallery Interpreters is the largest, the visitor-
     * facing programs overlap heavily, docents also walk, and the two francophone
     * programs pair up. `weight` biases which program a volunteer calls home; adding
     * further programs prefers the home's cluster, so the overlaps land where they do
     * in real life rather than at random.
     *
     * @return array<string, array{weight: int, cluster: string}>
     */
    private function programAffinities(): array
    {
        return [
            'gallery-interpreters' => ['weight' => 9, 'cluster' => 'visitor'],
            Group::WAYFINDERS_SLUG => ['weight' => 6, 'cluster' => 'visitor'],
            'visitor-guides' => ['weight' => 6, 'cluster' => 'visitor'],
            'docents' => ['weight' => 4, 'cluster' => 'docent'],
            'romforyou' => ['weight' => 3, 'cluster' => 'visitor'],
            'romwalks' => ['weight' => 3, 'cluster' => 'docent'],
            'reception' => ['weight' => 2, 'cluster' => 'visitor'],
            'dmv-hands-on-tours' => ['weight' => 2, 'cluster' => 'docent'],
            'guides-du-rom' => ['weight' => 2, 'cluster' => 'french'],
            'les-amis-francophiles' => ['weight' => 2, 'cluster' => 'french'],
            'rombus' => ['weight' => 2, 'cluster' => 'standalone'],
            'romtravel' => ['weight' => 2, 'cluster' => 'standalone'],
        ];
    }

    /**
     * Give each generated volunteer a realistic program portfolio: a weighted "home"
     * program, then a portfolio size drawn from the real overlap curve (≈57% one
     * program, 25% two, then a tapering tail), filled with programs that prefer the
     * home's affinity cluster. The docents↔ROMWalks overlap the maintainer called out
     * lives here and in {@see PersonaCatalogue} (Susan Wong), so it always shows.
     *
     * @param  list<Member>  $pool
     */
    private function assignProgramPortfolios(array $pool): void
    {
        $affinities = $this->programAffinities();
        $weights = array_map(fn (array $a) => $a['weight'], $affinities);

        foreach ($pool as $member) {
            $seed = $member->email;
            $home = $this->weightedPick($weights, $this->hash("home:{$seed}"));
            $size = $this->portfolioSizeFor($this->hash("size:{$seed}") % 100);

            $chosen = [$home => true];
            $candidates = $this->orderedCandidates($home, $affinities);

            for ($step = 0; count($chosen) < $size && $candidates !== []; $step++) {
                $idx = $this->hash("add:{$seed}:{$step}") % count($candidates);
                $chosen[$candidates[$idx]] = true;
                array_splice($candidates, $idx, 1);
            }

            foreach (array_keys($chosen) as $slug) {
                if (($group = $this->findGroup($slug)) !== null) {
                    $this->membership($group, $member, $this->membershipStatusFor("{$seed}:{$slug}"));
                }
            }
        }
    }

    /**
     * Guarantee the francophone signature overlap — volunteers in both Guides du ROM
     * and Les Amis Francophiles — the strongest small-program pair in the legacy data,
     * which the weighted draw can miss on so few members. Two deterministic pool
     * members are placed in both, mirroring the docents↔ROMWalks pair the weighting
     * already yields (and that Susan Wong carries among the Personas).
     *
     * @param  list<Member>  $pool
     */
    private function guaranteeFrancophoneOverlap(array $pool): void
    {
        $gdr = $this->findGroup('guides-du-rom');
        $famis = $this->findGroup('les-amis-francophiles');
        if ($gdr === null || $famis === null) {
            return;
        }

        $n = count($pool);
        $start = $this->hash('francophone') % $n;
        for ($k = 0; $k < 2; $k++) {
            $member = $pool[($start + $k * 11) % $n];
            $this->membership($gdr, $member, MembershipStatus::Full);
            $this->membership($famis, $member, MembershipStatus::Full);
        }
    }

    /**
     * Lay a Friends-of supporter membership on roughly a fifth of the pool, on top of
     * their program work — the layered "supporter" pattern the legacy data shows
     * (Friends-of members are overwhelmingly also active in a program).
     *
     * @param  list<Member>  $pool
     */
    private function assignSupporterMemberships(array $pool): void
    {
        $friends = [
            'bishop-white-fea',
            'friends-of-palaeontology-fop',
            'friends-of-earth-space-fes',
            'friends-of-global-south-asia-fsa',
            'friends-of-textiles-costume',
        ];

        foreach ($pool as $member) {
            if ($this->hash("friend:{$member->email}") % 100 >= 22) {
                continue;
            }

            $slug = $friends[$this->hash("friendpick:{$member->email}") % count($friends)];
            if (($group = $this->findGroup($slug)) !== null) {
                $this->membership($group, $member, MembershipStatus::Full);
            }
        }
    }

    /**
     * Staff every real standing committee (Governance & Operations children plus the
     * Friends-of committees — not the structural section containers) with a small
     * deterministic slice of the pool.
     *
     * @param  list<Member>  $pool
     */
    private function populateCommittees(array $pool): void
    {
        $committees = Group::where('kind', Kind::StandingCommittee)
            ->whereNotIn('slug', $this->structuralSlugs())
            ->orderBy('id')
            ->get();

        foreach ($committees as $group) {
            $size = 3 + ($this->hash("cmte:{$group->slug}") % 3);
            $this->drawInto($group, $pool, $size, "cmte:{$group->slug}");
        }
    }

    /**
     * Fill each working group and cohort from its parent's roster — a sub-team
     * volunteer belongs to the program (or committee) above it, so its members are
     * drawn from there, falling back to the pool only if the parent is somehow empty.
     *
     * @param  list<Member>  $pool
     */
    private function populateSubteams(array $pool): void
    {
        $subteams = Group::whereIn('kind', [Kind::WorkingGroup, Kind::Cohort])
            ->with('parent')
            ->orderBy('id')
            ->get();

        foreach ($subteams as $group) {
            $parentMembers = $group->parent ? $this->poolMembersIn($group->parent, $pool) : [];
            $source = $parentMembers !== [] ? $parentMembers : $pool;
            $size = 2 + ($this->hash("sub:{$group->slug}") % 3);
            $this->drawInto($group, $source, $size, "sub:{$group->slug}");
        }
    }

    /**
     * Staff each special project with a small slice of the pool.
     *
     * @param  list<Member>  $pool
     */
    private function populateProjects(array $pool): void
    {
        foreach (Group::where('kind', Kind::Project)->orderBy('id')->get() as $group) {
            $size = 2 + ($this->hash("proj:{$group->slug}") % 3);
            $this->drawInto($group, $pool, $size, "proj:{$group->slug}");
        }
    }

    /**
     * Floor every real Group to a small roster and give it a Chair and Secretary so
     * the Overview leadership list is never empty. Officers are only ever drawn from
     * the generated pool (Full standing), never the curated Personas, and a role is
     * assigned only when the Group has none yet — so a Persona-curated Chair (e.g.
     * Oliver Bennett on Docents) is left in place and never doubled. The root and its
     * section containers are skipped: the root's leadership is the executive, surfaced
     * separately, and the sections belong to no one.
     *
     * @param  list<Member>  $pool
     */
    private function ensureLeadership(array $pool): void
    {
        $groups = Group::whereNotIn('slug', $this->structuralSlugs())->orderBy('id')->get();

        foreach ($groups as $group) {
            $this->topUp($group, $pool, 3);

            $officers = $this->poolMembersIn($group, $pool, onlyFull: true);
            if (count($officers) < 2) {
                continue;
            }

            $this->ensureRole($group, $officers[0], Role::Chair);
            $this->ensureRole($group, $officers[1], Role::Secretary);
        }
    }

    /**
     * Add `size` deterministically-chosen members from `source` into the Group. A
     * prime stride from a slug-seeded start spreads the pick across the source so
     * rosters overlap without collapsing onto the same few people; membership()'s
     * firstOrCreate absorbs any repeat, keeping the draw idempotent.
     *
     * @param  list<Member>  $source
     */
    private function drawInto(Group $group, array $source, int $size, string $seed): void
    {
        $n = count($source);
        if ($n === 0) {
            return;
        }

        $start = $this->hash($seed) % $n;
        for ($k = 0, $size = min($size, $n); $k < $size; $k++) {
            $member = $source[($start + $k * 7) % $n];
            $this->membership($group, $member, $this->membershipStatusFor("{$seed}:{$member->email}"));
        }
    }

    /**
     * Ensure the Group has at least `min` living members, adding pool members not
     * already in it (deterministically, by a slug-seeded walk) until the floor is met.
     *
     * @param  list<Member>  $pool
     */
    private function topUp(Group $group, array $pool, int $min): void
    {
        $present = [];
        foreach ($this->poolMembersIn($group, $pool) as $member) {
            $present[$member->id] = true;
        }

        $count = count($present);
        $n = count($pool);
        $start = $this->hash("top:{$group->slug}") % $n;

        for ($k = 0; $k < $n && $count < $min; $k++) {
            $member = $pool[($start + $k) % $n];
            if (isset($present[$member->id])) {
                continue;
            }

            $this->membership($group, $member, MembershipStatus::Full);
            $present[$member->id] = true;
            $count++;
        }
    }

    /**
     * The pool members currently in the Group (living — Resigned/Deceased excluded),
     * in pool order so downstream picks are deterministic. `onlyFull` narrows to Full
     * standing, the set eligible to hold an officer role.
     *
     * @param  list<Member>  $pool
     * @return list<Member>
     */
    private function poolMembersIn(Group $group, array $pool, bool $onlyFull = false): array
    {
        $query = GroupMember::where('group_id', $group->id);

        if ($onlyFull) {
            $query->where('status', MembershipStatus::Full);
        } else {
            $query->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased]);
        }

        $ids = array_flip($query->pluck('member_id')->all());

        return array_values(array_filter($pool, fn (Member $member) => isset($ids[$member->id])));
    }

    /** Attach the role to the member's membership only if no one in the Group holds it. */
    private function ensureRole(Group $group, Member $member, Role $role): void
    {
        $held = GroupMember::where('group_id', $group->id)
            ->whereHas('roles', fn ($query) => $query->where('role', $role))
            ->exists();

        if ($held) {
            return;
        }

        GroupMember::where('group_id', $group->id)
            ->where('member_id', $member->id)
            ->first()
            ?->roles()->firstOrCreate(['role' => $role]);
    }

    /** A Group by slug, or null — lets callers skip a node absent from the tree. */
    private function findGroup(string $slug): ?Group
    {
        return Group::where('slug', $slug)->first();
    }

    /** crc32 of the key — the deterministic, fake()-free source of every pseudo-random pick. */
    private function hash(string $key): int
    {
        return crc32($key);
    }

    /**
     * Pick a slug from a weighted map by walking the cumulative weights to the point
     * the hash lands on.
     *
     * @param  array<string, int>  $weights
     */
    private function weightedPick(array $weights, int $hash): string
    {
        $point = $hash % array_sum($weights);

        foreach ($weights as $slug => $weight) {
            if ($point < $weight) {
                return $slug;
            }
            $point -= $weight;
        }

        return array_key_first($weights);
    }

    /**
     * How many programs a volunteer belongs to, from a 0–99 roll shaped to the real
     * overlap curve: most in one, a quarter in two, a tapering tail up to five.
     */
    private function portfolioSizeFor(int $roll): int
    {
        return match (true) {
            $roll < 57 => 1,
            $roll < 82 => 2,
            $roll < 92 => 3,
            $roll < 96 => 4,
            default => 5,
        };
    }

    /**
     * The programs to consider adding after the home program, ordered by affinity:
     * same cluster first, then the cluster that most overlaps it in the legacy data
     * (docents and the visitor programs cross-pollinate), then the rest.
     *
     * @param  array<string, array{weight: int, cluster: string}>  $affinities
     * @return list<string>
     */
    private function orderedCandidates(string $home, array $affinities): array
    {
        $cluster = $affinities[$home]['cluster'];
        $secondary = match ($cluster) {
            'docent' => 'visitor',
            default => 'docent',
        };

        $same = $sec = $rest = [];
        foreach ($affinities as $slug => $affinity) {
            if ($slug === $home) {
                continue;
            }
            match (true) {
                $affinity['cluster'] === $cluster => $same[] = $slug,
                $affinity['cluster'] === $secondary => $sec[] = $slug,
                default => $rest[] = $slug,
            };
        }

        return array_merge($same, $sec, $rest);
    }

    private function categoryFor(int $i): Category
    {
        return match ($i % 8) {
            5 => Category::Honourary,
            6 => Category::Sustaining,
            7 => Category::Loa,
            default => Category::Active,
        };
    }

    /**
     * A within-Group standing for a generated membership: mostly Full, with a modest
     * spread of Trainee / Inactive / Emeritus so rosters aren't uniform. Seeded on the
     * (member, Group) key so a member's standing in a Group is stable across reseeds.
     * (Full LOA windows are a Persona concern — {@see PersonaCatalogue} — not the pool.)
     */
    private function membershipStatusFor(string $key): MembershipStatus
    {
        return match ($this->hash($key) % 12) {
            3 => MembershipStatus::Trainee,
            7 => MembershipStatus::Inactive,
            10 => MembershipStatus::Emeritus,
            default => MembershipStatus::Full,
        };
    }

    /** @return list<string> */
    private function firstNames(): array
    {
        return [
            'Ava', 'Liam', 'Priya', 'Chen', 'Sofia', 'Omar', 'Maya', 'Noah', 'Aisha', 'Diego',
            'Hannah', 'Kenji', 'Leila', 'Marcus', 'Nadia', 'Oliver', 'Fatima', 'Ravi', 'Elena', 'Jamal',
            'Grace', 'Sven', 'Yuki', 'Tomas', 'Amara', 'Felix', 'Ingrid', 'Hassan', 'Clara', 'Mateo',
        ];
    }

    /** @return list<string> */
    private function lastNames(): array
    {
        return [
            'Bennett', 'Okafor', 'Nguyen', 'Rossi', 'Khan', 'Andersson', 'Tremblay', 'Singh', 'Costa', 'Yamamoto',
            'Garcia', 'Murphy', 'Patel', 'Kowalski', 'Haddad', 'Schmidt', 'Lefebvre', 'Wong', 'Ferreira', 'Novak',
            'Reyes', 'Lindqvist', 'Abara', 'Park', 'Moreau', 'Dubois', 'Ivanova', 'Tan', 'Brar', 'Silva',
        ];
    }

    /**
     * Scheduling goes live (#364, PRD #352, ADR-0021), shaped like the real Docents roster.
     * Seeded last, after every Member and membership exists, so Sign-ups can seat real
     * Docents volunteers.
     *
     * Docents is the intended demo Group: the only demo Group carrying a Scheduler Persona
     * (James Tremblay), so the drop-a-Shift cancellation email (#373) has a real recipient,
     * and a kinded Group. It gets three published month Schedules, named for their month as
     * legacy names them: last month, worked and signed out, this month, part-way through, and
     * next month, open for sign-up. The month after follows as an empty draft.
     *
     * Each month is the roster Docents actually run, read off the legacy weekly template:
     * five one-hour tours every day from 11:00 to 15:00, one Docent each, the label
     * alternating by hour ({@see TOUR_HOURS}). A few group tours sit beside them, each a Booking
     * on its month's group-tour Schedule ({@see DOCENT_BOOKINGS}), the only Shifts with more than
     * one seat.
     *
     * Faker-free and idempotent: Schedules and kinds key on (Group, name), Shifts on
     * (Schedule, start), and Sign-ups on the (Shift, Member) pair.
     */
    private function scheduling(): void
    {
        $docents = Group::where('slug', self::PROGRAM)->firstOrFail();

        $month = CarbonImmutable::instance(now())->startOfMonth();
        $lastMonth = $month->subMonth();
        $nextMonth = $month->addMonth();

        $kinds = $this->shiftKinds($docents);
        $this->tours($docents, self::DOCENT_TOURS, $kinds);
        $this->tourRules($docents, 'Museum Highlights – New Docents', ['Museum Highlights'], false);
        $this->qualifications($docents, 'Museum Highlights – New Docents');
        $this->bookingTypes($docents, self::DOCENT_BOOKING_TYPES, $kinds[self::GROUP_TOUR], 'Group tours');

        $previous = $this->monthSchedule($docents, $lastMonth, 'Last month\'s docent tour roster, worked and signed out.');
        $current = $this->monthSchedule($docents, $month, 'The current-month docent tour roster — sign up for a tour below.');
        $upcoming = $this->monthSchedule($docents, $nextMonth, 'Next month\'s docent tour roster, open for sign-up.');

        $this->tourShifts($previous, $lastMonth, $kinds);
        $this->tourShifts($current, $month, $kinds);
        $this->tourShifts($upcoming, $nextMonth, $kinds);

        $this->seatTours($docents, [$previous, $current, $upcoming]);

        $lastGroupTours = $this->bookings($docents, $lastMonth, self::DOCENT_BOOKINGS, 'en');
        $this->seatBookings($docents, [
            $lastGroupTours,
            $this->bookings($docents, $month, self::DOCENT_BOOKINGS, 'en'),
            $this->bookings($docents, $nextMonth, self::DOCENT_BOOKINGS, 'en'),
        ], [10, 25]);
        $this->bookingFigures($docents, $lastGroupTours, $lastMonth);
        $this->ensureBooker($docents);

        $this->draftAhead($docents, $month->addMonths(2));

        $this->visitorGuidesScheduling($lastMonth, $month, $nextMonth);

        $this->guidesDuRomScheduling($lastMonth, $month, $nextMonth);

        $this->receptionScheduling($lastMonth, $month, $nextMonth);

        $this->wayfindersScheduling($lastMonth, $month, $nextMonth);

        $this->galleryInterpretersScheduling($lastMonth, $month, $nextMonth);
    }

    /**
     * The Visitor Guides desk roster, on the same three published months as Docents. Each open day
     * has a Desk and a Shadow shift on every hour from 10:00 to 15:00 ({@see DESK_ROSTER}). The
     * desk closes on Mondays except in summer, as legacy runs it.
     *
     * Desk is the one watched kind (#487, ADR-0024 §7): the Group runs the empty-desk alert, and
     * an upcoming Desk shift nobody has taken is what it reports. Skipped silently if the Group
     * is absent.
     */
    private function visitorGuidesScheduling(CarbonImmutable $lastMonth, CarbonImmutable $month, CarbonImmutable $nextMonth): void
    {
        $group = Group::where('slug', self::VISITOR_GUIDES)->first();

        if ($group === null) {
            return;
        }

        $kinds = [
            self::DESK => ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => self::DESK],
                ['active' => true, 'alert_when_empty' => true, 'sort_order' => 0],
            ),
            self::SHADOW => ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => self::SHADOW],
                ['active' => true, 'sort_order' => 1],
            ),
        ];

        $previous = $this->monthSchedule($group, $lastMonth, 'Last month\'s Visitor Guides desk roster, worked and signed out.');
        $current = $this->monthSchedule($group, $month, 'The current-month desk roster. Sign up for a desk hour below.');
        $upcoming = $this->monthSchedule($group, $nextMonth, 'Next month\'s desk roster. Sign up for a desk hour below.');

        foreach ([[$previous, $lastMonth], [$current, $month], [$upcoming, $nextMonth]] as [$schedule, $start]) {
            $specs = [];
            for ($day = 0; $day < $start->daysInMonth; $day++) {
                $date = $start->addDays($day);
                if ($date->isMonday() && ! in_array($date->month, self::DESK_SUMMER_MONTHS, true)) {
                    continue;
                }
                foreach (self::DESK_HOURS as $hour) {
                    foreach (self::DESK_ROSTER as $slot) {
                        $specs[] = ['day' => $day, 'start' => [$hour, 0], 'minutes' => 60, ...$slot];
                    }
                }
            }
            $this->writeShifts($schedule, $start, $specs, $kinds);
        }

        $this->seatRoster(
            $group,
            [$previous, $current, $upcoming],
            fn (Shift $shift) => $this->deskSeats($shift),
            fn (Shift $shift) => [10, 70],
        );
    }

    /**
     * How many seats on a Visitor Guides shift are taken, drawn per seat. Legacy summer months
     * filled about 75% of Desk seats: Saturday most, Sunday least, 15:00 last. Shadow seats
     * almost never fill. The same odds hold before and after the shift, since legacy desk
     * hours are not always worked.
     */
    private function deskSeats(Shift $shift): int
    {
        $wallClock = $shift->starts_at->copy()->setTimezone(config('app.org_timezone'));

        $chance = match (true) {
            $shift->kind?->name === self::SHADOW => 5,
            $wallClock->isSaturday() => 80,
            $wallClock->isSunday() => 55,
            $wallClock->isMonday() => 65,
            default => 75,
        };
        if ($wallClock->hour >= 15) {
            $chance -= 25;
        }

        return $this->drawSeats($shift, $chance);
    }

    /**
     * How many of the Shift's seats are taken when each is taken at `$chance` percent. The draw
     * keys on the start, the kind and the seat, so Shifts at the same hour draw apart.
     */
    private function drawSeats(Shift $shift, int $chance): int
    {
        $taken = 0;
        for ($seat = 0; $seat < $shift->capacity; $seat++) {
            if ($this->spread($shift->starts_at->timestamp + (int) $shift->shift_kind_id * 104729 + $seat * 7919, 0, 99) < $chance) {
                $taken++;
            }
        }

        return $taken;
    }

    /**
     * The Visitor Wayfinders roster: a month Schedule each for last, this and next month, named
     * as legacy names them ("Wayfinding - September 2026"), and the evening events around them
     * ({@see WAYFINDER_EVENTS}).
     *
     * The month has a five-seat Wayfinding shift on every hour from 10:00 to 17:00. The daytime
     * roster closes on Mondays except in summer, as for Visitor Guides. Legacy fills only about
     * one daytime seat in seven, most at midday. Events fill well, about three seats in four.
     * Skipped silently if the Group is absent.
     */
    private function wayfindersScheduling(CarbonImmutable $lastMonth, CarbonImmutable $month, CarbonImmutable $nextMonth): void
    {
        $group = Group::where('slug', Group::WAYFINDERS_SLUG)->first();

        if ($group === null) {
            return;
        }

        $kinds = [];
        foreach ([self::WAYFINDING, self::MAIN_INFO_DESK, self::LEVEL_1_WAYFINDING, self::LEVEL_2_MAIN_ELEVATOR, self::LEVEL_3_WAYFINDING, self::LEVEL_1_TOTEM_POLES, self::LEVEL_3_ROTUNDA] as $order => $name) {
            $kinds[$name] = ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['active' => true, 'sort_order' => $order],
            );
        }

        $schedules = [];
        foreach ([$lastMonth, $month, $nextMonth] as $start) {
            $schedule = $this->daySchedule($group, 'Wayfinding - '.$start->format('F Y'), $start, $start->endOfMonth(), 'Daytime wayfinding across the galleries. Sign up for an hour below.');

            $specs = [];
            for ($day = 0; $day < $start->daysInMonth; $day++) {
                $date = $start->addDays($day);
                if ($date->isMonday() && ! in_array($date->month, self::DESK_SUMMER_MONTHS, true)) {
                    continue;
                }
                foreach (self::WAYFINDING_HOURS as $hour) {
                    $specs[] = ['day' => $day, 'start' => [$hour, 0], 'minutes' => 60, 'capacity' => self::WAYFINDING_SEATS, 'kind' => self::WAYFINDING];
                }
            }
            $this->writeShifts($schedule, $start, $specs, $kinds);
            $schedules[] = $schedule;

            foreach (self::WAYFINDER_EVENTS as $event) {
                if ($start->lessThan($month) && ! $event['past']) {
                    continue;
                }

                $date = $event['week'] === 0
                    ? $start->lastOfMonth($event['weekday'])
                    : $start->nthOfMonth($event['week'], $event['weekday']);
                $schedule = $this->daySchedule($group, $event['name'].' '.$date->format('F j, Y'), $date, $date, 'Evening event. Sign up for a station below.');

                $specs = [];
                foreach ($event['hours'] as $time) {
                    foreach ($event['stations'] as $station => $capacity) {
                        $specs[] = ['day' => $date->day - 1, 'start' => $time, 'minutes' => 60, 'capacity' => $capacity, 'kind' => $station];
                    }
                }
                $this->writeShifts($schedule, $start, $specs, $kinds);
                $schedules[] = $schedule;
            }
        }

        $this->seatRoster(
            $group,
            $schedules,
            function (Shift $shift) {
                if ($shift->kind?->name !== self::WAYFINDING) {
                    return $this->drawSeats($shift, 75);
                }

                $hour = $shift->starts_at->copy()->setTimezone(config('app.org_timezone'))->hour;

                return $this->drawSeats($shift, match (true) {
                    $hour >= 11 && $hour <= 13 => 22,
                    $hour >= 16 => 3,
                    default => 12,
                });
            },
            fn (Shift $shift) => $shift->kind?->name === self::WAYFINDING ? [15, 90] : [30, 150],
        );
    }

    /**
     * A published Schedule on the Group spanning the given days, keyed on (Group, name) so a
     * reseed heals rather than duplicates.
     */
    private function daySchedule(Group $group, string $name, CarbonImmutable $from, CarbonImmutable $to, string $description): Schedule
    {
        return Schedule::firstOrCreate(
            ['group_id' => $group->id, 'name' => $name],
            [
                'starts_on' => $from->toDateString(),
                'ends_on' => $to->toDateString(),
                'state' => ScheduleState::Published,
                'description' => $description,
            ],
        );
    }

    /**
     * The Guides du ROM tour roster, on the same three published months as Docents. Legacy runs one
     * French tour a day at 14:00, one guide, every day but Monday, labelled "Le choix du guide".
     * One free group tour a month sits beside them, a Booking on a Saturday at 11:30
     * ({@see GDR_GROUP_TOUR_SATURDAY}, {@see GDR_BOOKING}).
     *
     * Ended tours are full. About nine upcoming tours in ten are already taken, as in the legacy
     * months open for sign-up. Counts are small, often zero, and split into five origins.
     * Skipped silently if the Group is absent.
     */
    private function guidesDuRomScheduling(CarbonImmutable $lastMonth, CarbonImmutable $month, CarbonImmutable $nextMonth): void
    {
        $group = Group::where('slug', self::GUIDES_DU_ROM)->first();

        if ($group === null) {
            return;
        }

        $kinds = [];
        foreach ([self::GUIDES_CHOICE_TOUR, self::GDR_GROUP_TOUR] as $order => $name) {
            $kinds[$name] = ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['active' => true, 'sort_order' => $order],
            );
        }
        $this->tours($group, self::GDR_TOURS, $kinds);
        $this->tourRules($group, null, ['Le choix du guide', 'Les trésors'], true);
        $this->qualifications($group);
        $this->bookingTypes($group, self::GDR_BOOKING_TYPES, $kinds[self::GDR_GROUP_TOUR], 'Visites de groupe');

        $previous = $this->monthSchedule($group, $lastMonth, 'Le calendrier des visites du mois dernier, données et signées.');
        $current = $this->monthSchedule($group, $month, 'Les visites du mois. Inscrivez-vous à une visite ci-dessous.');
        $upcoming = $this->monthSchedule($group, $nextMonth, 'Les visites du mois prochain. Inscrivez-vous à une visite ci-dessous.');

        foreach ([[$previous, $lastMonth], [$current, $month], [$upcoming, $nextMonth]] as [$schedule, $start]) {
            $specs = [];
            for ($day = 0; $day < $start->daysInMonth; $day++) {
                if (! $start->addDays($day)->isMonday()) {
                    $specs[] = ['day' => $day, 'start' => [14, 0], 'minutes' => 60, 'capacity' => 1, 'kind' => self::GUIDES_CHOICE_TOUR];
                }
            }
            $this->writeShifts($schedule, $start, $specs, $kinds);
        }

        $this->seatRoster(
            $group,
            [$previous, $current, $upcoming],
            fn (Shift $shift) => $shift->ends_at->isPast() || $this->spread($shift->starts_at->timestamp, 0, 99) < 90 ? 1 : 0,
            fn (Shift $shift) => [0, 6],
        );

        $groupTours = [];
        foreach ([$lastMonth, $month, $nextMonth] as $start) {
            $saturday = $start->nthOfMonth(self::GDR_GROUP_TOUR_SATURDAY, CarbonImmutable::SATURDAY);
            $groupTours[] = $this->bookings($group, $start, [['day' => $saturday->day - 1, ...self::GDR_BOOKING]], 'fr');
        }
        $this->seatBookings($group, $groupTours, [15, 25]);
        $this->ensureBooker($group);
    }

    /**
     * The Reception roster, on the same three published months as Docents ({@see RECEPTION_ROSTER}).
     * The shifts carry no kind, as legacy Reception has no shift labels. A regular holds the same
     * few shifts each week ({@see RECEPTION_REGULARS}); the others are mostly open, before and
     * after the day alike. Reception collects no visitor count, so no seat carries one.
     * Skipped silently if the Group is absent.
     */
    private function receptionScheduling(CarbonImmutable $lastMonth, CarbonImmutable $month, CarbonImmutable $nextMonth): void
    {
        $group = Group::where('slug', self::RECEPTION)->first();

        if ($group === null) {
            return;
        }

        $previous = $this->monthSchedule($group, $lastMonth, 'Last month\'s Reception roster.');
        $current = $this->monthSchedule($group, $month, 'The current-month Reception roster. Sign up for a shift below.');
        $upcoming = $this->monthSchedule($group, $nextMonth, 'Next month\'s Reception roster. Sign up for a shift below.');

        foreach ([[$previous, $lastMonth], [$current, $month], [$upcoming, $nextMonth]] as [$schedule, $start]) {
            $specs = [];
            for ($day = 0; $day < $start->daysInMonth; $day++) {
                foreach (self::RECEPTION_ROSTER[$start->addDays($day)->dayOfWeekIso] ?? [] as $time) {
                    $specs[] = ['day' => $day, 'start' => $time, 'minutes' => 180, 'capacity' => 1, 'kind' => null];
                }
            }
            $this->writeShifts($schedule, $start, $specs, []);
        }

        $this->seatRoster(
            $group,
            [$previous, $current, $upcoming],
            function (Shift $shift) {
                $wallClock = $shift->starts_at->copy()->setTimezone(config('app.org_timezone'));
                $regular = in_array($wallClock->dayOfWeekIso.'-'.$wallClock->hour, self::RECEPTION_REGULARS, true);

                return $this->spread($shift->starts_at->timestamp, 0, 99) < ($regular ? 90 : 10) ? 1 : 0;
            },
        );
    }

    /**
     * The Gallery Interpreters month (#589, ADR-0026), shaped like the real self-serve roster
     * rather than the generic recent-shifts Schedule the other collecting Groups drop. Every Shift
     * is self-serve shaped ({@see ADR-0026 §1}): capacity 1, one Sign-up on it — the author — a
     * station for its kind, one to three 45-minute units for its length, and three Objects on the
     * Sign-up. Written on last, this and next month, as the other rostered Groups are: last
     * month is worked and signed out throughout, this month carries the numbers filed on its
     * past days, and its future days and next month read as advance sign-ups.
     *
     * The month passes the app's own two checks by construction ({@see reserveGalleryInterpreterObjects()}
     * and the distinct-station-per-day rule of {@see galleryInterpreterSpecs()}): no Object sits on
     * two overlapping holds and no station on two seats at the same start. One off-site event runs
     * three days, its Objects held a day either side by the off-site kind. Skipped silently if the
     * Group is absent.
     */
    private function galleryInterpretersScheduling(CarbonImmutable $lastMonth, CarbonImmutable $month, CarbonImmutable $nextMonth): void
    {
        $group = Group::where('slug', self::GALLERY_INTERPRETERS)->first();

        if ($group === null) {
            return;
        }

        $kinds = $this->galleryInterpreterKinds($group);

        $schedules = [];
        foreach ([$lastMonth, $month, $nextMonth] as $start) {
            $schedule = $this->monthSchedule(
                $group,
                $start,
                $start->lessThan($month)
                    ? 'Last month\'s Gallery Interpreters roster, worked and signed out.'
                    : 'The Gallery Interpreters roster. Sign up for a shift below.',
            );

            $this->writeShifts($schedule, $start, $this->galleryInterpreterSpecs($start), $kinds);

            $schedules[] = $schedule;
        }

        // A self-serve Shift is capacity 1 with its author's Sign-up on it, so every seat is taken;
        // the count a worked seat carries scales with its units, about 32 visitors a 45-minute unit.
        $this->seatRoster(
            $group,
            $schedules,
            fn (Shift $shift) => $shift->capacity,
            fn (Shift $shift) => $this->galleryInterpreterCount($shift),
        );

        // Objects are reserved once the seats exist, a month at a time: a hold never reaches past
        // its own month, since a shift ends on its own day and an off-site event sits mid-month.
        foreach ($schedules as $schedule) {
            $this->reserveGalleryInterpreterObjects($group, $schedule);
        }
    }

    /**
     * The GI shift-kind vocabulary: the nine stations ({@see GI_STATIONS}) and the off-site event
     * station, the last flagged `off_site` so its Objects hold a day either side (ADR-0026 §4).
     * Keyed on (Group, name) so a reseed heals rather than duplicates.
     *
     * @return array<string, ShiftKind>
     */
    private function galleryInterpreterKinds(Group $group): array
    {
        $kinds = [];
        foreach (self::GI_STATIONS as $order => $name) {
            $kinds[$name] = ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['active' => true, 'off_site' => false, 'sort_order' => $order],
            );
        }

        $kinds[self::GI_OFF_SITE_STATION] = ShiftKind::firstOrCreate(
            ['group_id' => $group->id, 'name' => self::GI_OFF_SITE_STATION],
            ['active' => true, 'off_site' => true, 'sort_order' => count(self::GI_STATIONS)],
        );

        return $kinds;
    }

    /**
     * A month of self-serve GI shift specs: about 4.5 a day, Tuesday to Sunday, at distinct starts
     * on the hour and half hour from 10:00 to 16:00. Each day draws distinct start slots and
     * distinct stations, so no two of a day's shifts share a start or a station — the seed passes
     * the station-clash check without an acknowledgement. The off-site event is appended last.
     *
     * @return list<array{day: int, start: array{int, int}, minutes: int, capacity: int, kind: string}>
     */
    private function galleryInterpreterSpecs(CarbonImmutable $month): array
    {
        $slots = $this->galleryInterpreterStartSlots();

        $specs = [];
        for ($day = 0; $day < $month->daysInMonth; $day++) {
            $date = $month->addDays($day);
            if ($date->isMonday()) {
                continue;
            }

            $seed = $date->timestamp;
            [$few, $many] = self::GI_SHIFTS_PER_DAY;
            $count = $this->spread($seed, 0, 1) === 0 ? $few : $many;

            $slotPicks = $this->pickDistinct(count($slots), $count, $seed + 1);
            sort($slotPicks);
            $stations = $this->pickWeightedStations($count, $seed + 2);

            foreach ($slotPicks as $i => $slotIndex) {
                $specs[] = [
                    'day' => $day,
                    'start' => $slots[$slotIndex],
                    'minutes' => $this->galleryInterpreterUnits($seed + 10 + $i) * self::GI_UNIT_MINUTES,
                    'capacity' => 1,
                    'kind' => $stations[$i],
                ];
            }
        }

        return array_merge($specs, $this->galleryInterpreterEventSpecs());
    }

    /**
     * The self-serve start slots: every hour and half hour from 10:00 to 16:00 (thirteen in all,
     * ending on 16:00, not 16:30). A GI picks one of these for a shift's start.
     *
     * @return list<array{int, int}>
     */
    private function galleryInterpreterStartSlots(): array
    {
        $slots = [];
        for ($hour = 10; $hour <= 16; $hour++) {
            $slots[] = [$hour, 0];
            if ($hour < 16) {
                $slots[] = [$hour, 30];
            }
        }

        return $slots;
    }

    /**
     * The off-site event's shift specs: two back-to-back seats a day ({@see GI_EVENT_STARTS}) for
     * {@see GI_EVENT_DAYS} consecutive days from {@see GI_EVENT_DAY}, all on the off-site station.
     * The two daily starts do not overlap, so the shared off-site kind never clashes with itself.
     *
     * @return list<array{day: int, start: array{int, int}, minutes: int, capacity: int, kind: string}>
     */
    private function galleryInterpreterEventSpecs(): array
    {
        $specs = [];
        for ($offset = 0; $offset < self::GI_EVENT_DAYS; $offset++) {
            foreach (self::GI_EVENT_STARTS as $start) {
                $specs[] = [
                    'day' => self::GI_EVENT_DAY + $offset,
                    'start' => $start,
                    'minutes' => self::GI_EVENT_MINUTES,
                    'capacity' => 1,
                    'kind' => self::GI_OFF_SITE_STATION,
                ];
            }
        }

        return $specs;
    }

    /**
     * A shift's unit count, one to three, weighted about 50 / 27 / 7 as the legacy season runs
     * (mostly one unit, a fair few two, a handful three).
     */
    private function galleryInterpreterUnits(int $seed): int
    {
        $roll = $this->spread($seed, 0, 83);

        return match (true) {
            $roll < 50 => 1,
            $roll < 77 => 2,
            default => 3,
        };
    }

    /**
     * The visitor-count range a worked GI seat carries — about 32 a 45-minute unit, so a longer
     * shift reads higher. Returned as a range for {@see seatRow()} to draw within.
     *
     * @return array{int, int}
     */
    private function galleryInterpreterCount(Shift $shift): array
    {
        $units = max(1, (int) round($shift->starts_at->diffInMinutes($shift->ends_at) / self::GI_UNIT_MINUTES));

        return [$units * 26, $units * 38];
    }

    /**
     * Pick `$n` distinct indices from `0..$size - 1`, ordered by a seeded hash so the choice is
     * deterministic and stable across reseeds ({@see spread()}'s faker-free rule).
     *
     * @return list<int>
     */
    private function pickDistinct(int $size, int $n, int $seed): array
    {
        $indices = range(0, $size - 1);
        usort($indices, fn (int $a, int $b) => $this->hash($seed.':'.$a) <=> $this->hash($seed.':'.$b));

        return array_slice($indices, 0, $n);
    }

    /**
     * Pick `$n` distinct stations, weighted toward the busy front five ({@see GI_BUSY_WEIGHT}) but
     * never excluding the quiet four, so all nine appear across the month and the front five lead.
     * Each station's sort key is a seeded hash divided by its weight, so a heavier station sorts
     * earlier more often. Deterministic and stable across reseeds.
     *
     * @return list<string>
     */
    private function pickWeightedStations(int $n, int $seed): array
    {
        $ordered = [];
        foreach (self::GI_STATIONS as $i => $name) {
            $weight = $i < self::GI_BUSY_STATIONS ? self::GI_BUSY_WEIGHT : 1;
            $ordered[] = ['name' => $name, 'key' => ($this->hash($seed.':'.$i) % 1000) / $weight];
        }

        usort($ordered, fn (array $a, array $b) => $a['key'] <=> $b['key']);

        return array_map(fn (array $station) => $station['name'], array_slice($ordered, 0, $n));
    }

    /**
     * Put three Objects on every GI Sign-up (ADR-0026 §3) so no Object sits on two overlapping
     * holds — the double-booking block the app runs on write ({@see App\Support\Scheduling\ObjectClash}).
     * The handling collection splits in two: a regular pool and an off-site pool, disjoint, so an
     * event Object (held a day either side) can never collide with a regular one on a nearby day.
     *
     * Within the regular pool, a day's shifts take successive, non-overlapping triples, so two
     * shifts on one day never share an Object however their times overlap. The off-site seats all
     * overlap each other (their holds span the whole event window), so each takes a distinct triple
     * from the off-site pool. Written in one bulk upsert on the (Object, Sign-up) grain, so a reseed
     * heals rather than doubles, the same reason the seat records upsert ({@see writeSeatRecords()}).
     */
    private function reserveGalleryInterpreterObjects(Group $group, Schedule $schedule): void
    {
        // The archived Object arrives after this step ({@see objectDetails()}), so a reseed must
        // leave it out, or the pools shift and each Sign-up gains Objects.
        $objects = $group->objects()->where('status', '!=', ObjectStatus::Archived)->ordered()->get();

        if ($objects->isEmpty()) {
            return;
        }

        $eventPoolSize = self::GI_EVENT_DAYS * count(self::GI_EVENT_STARTS) * self::GI_OBJECTS_PER_SHIFT;
        $regularPool = $objects->slice(0, max(0, $objects->count() - $eventPoolSize))->values();
        $eventPool = $objects->slice(max(0, $objects->count() - $eventPoolSize))->values();

        $signUps = SignUp::whereRelation('shift', 'schedule_id', $schedule->id)
            ->with('shift.kind')
            ->get();

        $timezone = config('app.org_timezone');
        [$event, $regular] = $signUps->partition(fn (SignUp $signUp) => $signUp->shift->kind?->off_site);

        $now = CarbonImmutable::now();
        $rows = [];

        // Each day's regular shifts take successive triples from the regular pool — distinct within
        // the day, reused freely across days, which never overlap.
        $regular->groupBy(fn (SignUp $signUp) => $signUp->shift->starts_at->copy()->setTimezone($timezone)->toDateString())
            ->each(function (EloquentCollection $day) use ($regularPool, &$rows, $now) {
                $ordered = $day->sortBy([['shift.starts_at', 'asc'], ['shift.id', 'asc']])->values();
                foreach ($ordered as $index => $signUp) {
                    $rows = array_merge($rows, $this->objectReservationRows($signUp, $regularPool, $index, $now));
                }
            });

        // The off-site seats all overlap, so each takes a distinct triple from the off-site pool.
        $event->sortBy([['shift.starts_at', 'asc'], ['shift.id', 'asc']])->values()
            ->each(function (SignUp $signUp, int $index) use ($eventPool, &$rows, $now) {
                $rows = array_merge($rows, $this->objectReservationRows($signUp, $eventPool, $index, $now));
            });

        foreach (array_chunk($rows, self::HOURS_CHUNK) as $chunk) {
            DB::table('object_sign_up')->upsert($chunk, ['object_id', 'sign_up_id'], ['updated_at']);
        }
    }

    /**
     * The pivot rows for one Sign-up's three Objects, drawn as the `$index`-th successive triple
     * from `$pool` (positions `3·index .. 3·index + 2`, wrapped as a guard the pool sizes never hit).
     *
     * @param  EloquentCollection<int, HandlingObject>  $pool
     * @return list<array{object_id: int, sign_up_id: int, created_at: CarbonImmutable, updated_at: CarbonImmutable}>
     */
    private function objectReservationRows(SignUp $signUp, EloquentCollection $pool, int $index, CarbonImmutable $now): array
    {
        $rows = [];
        for ($slot = 0; $slot < self::GI_OBJECTS_PER_SHIFT; $slot++) {
            $object = $pool[($index * self::GI_OBJECTS_PER_SHIFT + $slot) % $pool->count()];
            $rows[] = [
                'object_id' => $object->id,
                'sign_up_id' => $signUp->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }

    /**
     * A published month Schedule on the Group, keyed on (Group, name) so a reseed heals
     * rather than duplicates. An earlier month's seed drafted this month ahead
     * ({@see draftAhead()}), so a reseed without a fresh migrate finds that draft here;
     * publish it rather than leave it hidden.
     */
    private function monthSchedule(Group $group, CarbonImmutable $month, string $description): Schedule
    {
        $schedule = Schedule::firstOrCreate(
            ['group_id' => $group->id, 'name' => $month->format('F Y')],
            [
                'starts_on' => $month->toDateString(),
                'ends_on' => $month->endOfMonth()->toDateString(),
                'state' => ScheduleState::Published,
                'description' => $description,
            ],
        );

        if ($schedule->state !== ScheduleState::Published) {
            $schedule->update(['state' => ScheduleState::Published]);
        }

        return $schedule;
    }

    /**
     * Write a month of daily tours onto the Schedule, the roster on every day of the month. The
     * month's group tours are Bookings on their own Schedule ({@see bookings()}).
     *
     * @param  array<string, ShiftKind>  $kinds
     */
    private function tourShifts(Schedule $schedule, CarbonImmutable $month, array $kinds): void
    {
        $specs = [];
        for ($day = 0; $day < $month->daysInMonth; $day++) {
            foreach (self::TOUR_HOURS as $hour => $kind) {
                $specs[] = ['day' => $day, 'start' => [$hour, 0], 'minutes' => 60, 'capacity' => 1, 'kind' => $kind];
            }
        }
        $this->writeShifts($schedule, $month, $specs, $kinds);
    }

    /**
     * Write Shifts onto the Schedule, one per spec, each a day-offset from `$month`. Instants
     * are built on the org wall clock and stored in UTC ({@see OrgTime}), the same path the
     * authoring form takes, so an 11:00 Shift reads as 11:00 for every viewer.
     *
     * A month is a few hundred Shifts, so they go in one bulk insert rather than a
     * `firstOrCreate` each (#431: the test suite seeds this class dozens of times). Only
     * (start, kind) pairs not already on the Schedule are inserted, so a reseed heals rather
     * than duplicates.
     *
     * @param  list<array{day: int, start: array{int, int}, minutes: int, capacity: int, kind: ?string}>  $specs
     * @param  array<string, ShiftKind>  $kinds
     */
    private function writeShifts(Schedule $schedule, CarbonImmutable $month, array $specs, array $kinds): void
    {
        $existing = $schedule->shifts()->get(['starts_at', 'shift_kind_id'])
            ->mapWithKeys(fn (Shift $shift) => [$shift->starts_at->toDateTimeString().'|'.$shift->shift_kind_id => true]);

        $now = now();
        $rows = [];
        foreach ($specs as $spec) {
            $start = $month->addDays($spec['day'])->setTime(...$spec['start']);
            $startsAt = OrgTime::toUtc($start->toDateTimeString());
            $kindId = $spec['kind'] === null ? null : $kinds[$spec['kind']]->id;

            if ($existing->has($startsAt.'|'.$kindId)) {
                continue;
            }

            $rows[] = [
                'schedule_id' => $schedule->id,
                'starts_at' => $startsAt,
                'ends_at' => OrgTime::toUtc($start->addMinutes($spec['minutes'])->toDateTimeString()),
                'capacity' => $spec['capacity'],
                'shift_kind_id' => $kindId,
                'audience' => ShiftAudience::Group->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::HOURS_CHUNK) as $chunk) {
            Shift::insert($chunk);
        }
    }

    /**
     * An empty draft Schedule on Docents (#530), the month after the published ones: the state a Scheduler is in right
     * after creating one, so the Create a Schedule walkthrough shoots its Draft badge, Publish,
     * and New shift controls. A draft is hidden from Members, so the member walkthroughs read
     * as before. Keyed on (Group, name) so a reseed heals rather than duplicates.
     */
    private function draftAhead(Group $docents, CarbonImmutable $month): void
    {
        Schedule::firstOrCreate(
            ['group_id' => $docents->id, 'name' => $month->format('F Y')],
            [
                'starts_on' => $month->toDateString(),
                'ends_on' => $month->endOfMonth()->toDateString(),
                'state' => ScheduleState::Draft,
                'description' => 'An upcoming docent tour roster, still being drafted.',
            ],
        );
    }

    /**
     * Seat the Docents roster on its tours the way a real month fills. Every ended tour
     * was worked, so it is full. An upcoming tour is taken or not by a deterministic draw
     * weighted the way Docents sign up ({@see tourFillChance()}).
     *
     * Counts sit near the legacy averages: about 16 on a Museum Highlights tour (never
     * empty), and about 12 on a Gallery/Theme tour (sometimes a recorded zero).
     *
     * @param  list<Schedule>  $schedules
     */
    private function seatTours(Group $group, array $schedules): void
    {
        $this->seatRoster(
            $group,
            $schedules,
            fn (Shift $shift) => match (true) {
                $shift->ends_at->isPast() => $shift->capacity,
                default => $this->spread($shift->starts_at->timestamp, 0, 99) < $this->tourFillChance($shift) ? 1 : 0,
            },
            fn (Shift $shift) => match ($shift->kind?->name) {
                self::HIGHLIGHTS_TOUR => [5, 28],
                default => [0, 24],
            },
        );
    }

    /**
     * Add a month's group tours as Bookings (#795, ADR-0032 §1, §4), each with its one Shift on
     * the month's group-tour Schedule, created up front so its month is spelled in `$locale` (GDR's
     * in French); each Booking then finds it. The order number and date are drawn per Booking.
     * Keyed on (Group, client, start) so a reseed heals rather than duplicates. Returns the
     * month's group-tour Schedule.
     *
     * @param  list<array{day: int, start: array{int, int}, minutes: int, docents: int, client: string, tour: string, type: string, visitors: int, leader: ?string, comments: ?string}>  $specs
     */
    private function bookings(Group $group, CarbonImmutable $month, array $specs, string $locale): Schedule
    {
        $schedule = GroupTourSchedule::for($group, CarbonImmutable::parse($month->toDateString(), config('app.org_timezone')), $locale);
        $tours = $group->tours()->pluck('id', 'name');
        $types = $group->bookingTypes()->pluck('id', 'name');

        foreach ($specs as $spec) {
            $start = CarbonImmutable::parse(OrgTime::toUtc($month->addDays($spec['day'])->setTime(...$spec['start'])->toDateTimeString()));

            $exists = $group->bookings()
                ->where('client', $spec['client'])
                ->whereRelation('shift', 'starts_at', $start)
                ->exists();

            if ($exists) {
                continue;
            }

            Booking::book($group, $start, $start->addMinutes($spec['minutes']), $spec['docents'], [
                'tour_id' => $tours[$spec['tour']],
                'booking_type_id' => $types[$spec['type']],
                'client' => $spec['client'],
                'visitors' => $spec['visitors'],
                'leader' => $spec['leader'],
                'order_number' => (string) (400000 + $this->spread($start->timestamp, 0, 99999)),
                'order_date' => $month->subDays(20 - $spec['day'] % 7)->toDateString(),
                'comments' => $spec['comments'],
            ]);
        }

        return $schedule;
    }

    /**
     * Last month's office figures on the Docents group tours (#797, #800): the Statistician's
     * correction to one Booking's Earned ({@see DOCENT_EARNED_CORRECTION}) and the month's
     * exhibition revenue ({@see DOCENT_EXHIBITION_REVENUE}), so Tour Summary shows both. Both
     * writes set a value, so a reseed heals rather than duplicates.
     */
    private function bookingFigures(Group $docents, Schedule $lastGroupTours, CarbonImmutable $lastMonth): void
    {
        Booking::whereRelation('shift', 'schedule_id', $lastGroupTours->id)
            ->where('client', self::DOCENT_EARNED_CORRECTION['client'])
            ->first()
            ?->correctEarned(self::DOCENT_EARNED_CORRECTION['amount']);

        ExhibitionRevenue::enter($docents, $lastMonth->format('Ym'), self::DOCENT_EXHIBITION_REVENUE);
    }

    /**
     * Give the Group one Booker (#794, ADR-0032 §3) unless it has one: the first Full-standing
     * Member of the generated pool who holds no role there, so a walkthrough can show a Booker who
     * is not also the Chair. Never a curated Persona: officers come from the pool
     * ({@see ensureLeadership()}).
     */
    private function ensureBooker(Group $group): void
    {
        $personas = array_map(fn (Persona $persona) => $persona->email, PersonaCatalogue::all());

        $membership = GroupMember::where('group_id', $group->id)
            ->where('status', MembershipStatus::Full)
            ->whereDoesntHave('roles')
            ->whereHas('member', fn ($query) => $query->whereNotIn('email', $personas))
            ->orderBy('id')
            ->first();

        if ($membership !== null) {
            $this->ensureRole($group, $membership->member, Role::Booker);
        }
    }

    /**
     * Seat a Group's roster on its group tours (#795): every ended one full, every upcoming one a
     * seat short so a walkthrough always has a multi-seat Shift with room. The Member Persona keeps
     * to the daily Shifts ({@see seatRoster()}), so her My sign-ups panel reads as before.
     *
     * @param  list<Schedule>  $schedules  the group-tour Schedules, oldest first
     * @param  array{int, int}  $countRange
     */
    private function seatBookings(Group $group, array $schedules, array $countRange): void
    {
        $this->seatRoster(
            $group,
            $schedules,
            fn (Shift $shift) => $shift->ends_at->isPast() ? $shift->capacity : $shift->capacity - 1,
            fn (Shift $shift) => $countRange,
            placePersona: false,
        );
    }

    /**
     * Seat a Group's roster on its month Schedules. `$seatsFor` says how many seats on a Shift
     * are taken, and `$countRange` the visitor count range a worked seat carries, where the
     * Group collects one.
     *
     * Worked Shifts carry the numbers filed at sign-out ({@see seatRow()}), except Shifts
     * ended in the last {@see UNRECORDED_DAYS} days. Those seats stay null, the sign-outs
     * still to come, which is what the outstanding-shifts panel reads (ADR-0023 §5).
     *
     * The Member Persona is placed by hand, not by the draw (#529): on the latest ended
     * Shift, still owed a number, and on this month's last Shift, a seat she can drop. The draw
     * skips her, so her My sign-ups panel shows exactly those two. This applies only on a
     * Group she belongs to.
     *
     * Seats are drawn from the Group's living roster (never a departed Member), so every
     * seat is a legitimate group-audience Sign-up. Written in one bulk upsert on the
     * (Shift, Member) grain, like {@see writeSeatRecords()}.
     *
     * @param  list<Schedule>  $schedules
     * @param  callable(Shift): int  $seatsFor
     * @param  (callable(Shift): array{int, int})|null  $countRange  null for a Group that collects no count
     * @param  bool  $placePersona  false to leave the Member Persona off these Schedules (group tours)
     */
    private function seatRoster(Group $group, array $schedules, callable $seatsFor, ?callable $countRange = null, bool $placePersona = true): void
    {
        $roster = $this->livingRoster($group);
        $persona = collect($roster)->first($this->isMemberPersona(...));
        $pool = array_values(array_filter($roster, fn (Member $member) => ! $this->isMemberPersona($member)));

        if ($pool === []) {
            return;
        }

        $now = CarbonImmutable::now();
        $unrecordedFrom = $now->subDays(self::UNRECORDED_DAYS);

        $shifts = Shift::whereIn('schedule_id', array_map(fn (Schedule $schedule) => $schedule->id, $schedules))
            ->with(['kind.tours', 'booking.tour', 'schedule.group'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $personaShifts = [];
        if ($persona !== null && $placePersona) {
            $lastEnded = $shifts->filter(fn (Shift $shift) => $shift->ends_at->lessThan($now))->last();
            $monthEnd = OrgTime::now()->endOfMonth();
            $lastTour = $shifts->filter(fn (Shift $shift) => $shift->starts_at->lessThanOrEqualTo($monthEnd))->last();

            foreach ([$lastEnded, $lastTour] as $shift) {
                if ($shift !== null) {
                    $personaShifts[$shift->id] = true;
                }
            }
        }

        $rows = [];
        $cursor = 0;
        foreach ($shifts as $shift) {
            $ended = $shift->ends_at->lessThan($now);
            $seats = $seatsFor($shift);

            $members = [];
            if (isset($personaShifts[$shift->id])) {
                $members[] = $persona;
                $seats = max($seats, 1);
            }
            while (count($members) < $seats) {
                $members[] = $pool[$cursor++ % count($pool)];
            }

            $recorded = $group->collects_visitor_count && $ended && $shift->ends_at->lessThan($unrecordedFrom);
            foreach ($members as $seat => $member) {
                $rows[] = $this->seatRow($group, $shift, $member, $seat, $recorded ? $countRange($shift) : null, $now);
            }
        }

        $this->writeSeatRecords($rows);
    }

    /**
     * The chance, in percent, that an upcoming daily tour is already taken. Legacy's month
     * in sign-up sat near 56% filled: weekday tours from 11:00 to 14:00 go first, 15:00
     * and weekend tours last. These weights land the month near 58%.
     */
    private function tourFillChance(Shift $shift): int
    {
        $wallClock = $shift->starts_at->copy()->setTimezone(config('app.org_timezone'));
        $late = $wallClock->hour >= 15;

        return match (true) {
            $wallClock->isWeekend() && $late => 20,
            $wallClock->isWeekend(), $late => 45,
            default => 70,
        };
    }

    /**
     * One seat as an upsert row, in the column set {@see writeSeatRecords()} writes. An
     * unrecorded seat (a null `$range`) is null on every visitor column, the outstanding
     * marker. A recorded one carries a count drawn from `$range`. Extra interactions and the
     * five origins (ADR-0023 §3) follow the Group's own switches. Deterministic ({@see spread()}), so a local reseed and a staging
     * deploy read the same.
     *
     * @param  array{int, int}|null  $range
     * @return array<string, int|CarbonImmutable|null>
     */
    private function seatRow(Group $group, Shift $shift, Member $member, int $seat, ?array $range, CarbonImmutable $now): array
    {
        $count = null;
        $extra = null;
        $origins = array_fill(0, 5, null);

        if ($range !== null) {
            $seed = $shift->starts_at->timestamp * 7 + $seat;
            [$min, $max] = $range;

            $count = $this->spread($seed, $min, $max);
            $extra = $group->collects_extra_interactions ? $this->spread($seed + 1, 0, 12) : null;
            $origins = $group->collects_visitor_provenance ? $this->splitProvenance($count, $seed + 2) : $origins;
        }

        // The Tour the seat gives (#790, ADR-0033 §2): one the Member may give on the Shift's kind,
        // drawn deterministically; null on a kind with no Tours.
        // A group tour's seat gives the Booking's Tour, as a Booker's placement records it (#795).
        $givable = $member->toursGivableOn($shift);
        $tourId = match (true) {
            $shift->booking !== null => $shift->booking->tour_id,
            $givable->isEmpty() => null,
            default => $givable[($shift->id + $seat) % $givable->count()]->id,
        };

        return [
            'shift_id' => $shift->id,
            'member_id' => $member->id,
            'tour_id' => $tourId,
            'visitor_count' => $count,
            'extra_interaction_count' => $extra,
            'visitors_france_europe' => $origins[0],
            'visitors_quebec' => $origins[1],
            'visitors_toronto' => $origins[2],
            'visitors_rest_of_canada' => $origins[3],
            'visitors_other_countries' => $origins[4],
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** The Member Persona ({@see PersonaCatalogue::MEMBER_EMAIL}) — the seed's plain Docents Member. */
    private function isMemberPersona(Member $member): bool
    {
        return $member->email === PersonaCatalogue::MEMBER_EMAIL;
    }

    /**
     * The after-the-shift visitor record goes live in the demo org (#474, PRD #443, ADR-0023 §2-§6).
     * The whole feature shipped correct and invisible on staging because nothing turned the Group
     * switches on or wrote a single count — the same failure as #428. This seeds the Sign-up half:
     * recent, ended Shifts on every Group that collects a visitor count, their seats carrying the
     * numbers a volunteer files at sign-out. The Hours-tab half — `extra_interactions` — rides
     * {@see hours()}.
     *
     * The switches themselves are set per Group in the curated tree (the capability overrides on
     * the program nodes, exactly as ROMBus turns scheduling off), so this reads them back rather
     * than restating the mapping: a Group collects a count, and on top of it the tour-leading split
     * ({@see seatRecord()}), precisely as its own flags say.
     *
     * Each collecting Group but Docents, Visitor Guides, GDR and Wayfinders gets one recent Schedule of ended
     * Shifts. The first is left unrecorded on purpose — null on every seat — so the outstanding-shifts panel has something to show the
     * personas seated there (the roster is id-ordered and personas, seeded first, sort ahead of the
     * generated pool); the rest carry counts, a few of them a deliberate recorded zero, never
     * confused with the null.
     *
     * Faker-free and idempotent: the Schedule keys on (Group, name), Shifts on (Schedule, start),
     * and every seat value is written in one bulk upsert on the (Shift, Member) grain — so a reseed
     * restates each seat to its absolute value rather than doubling, the same reason {@see hours()}
     * upserts rather than looping a row at a time (#431).
     */
    private function afterShiftRecords(): void
    {
        // Docents, Visitor Guides, GDR, Wayfinders and Gallery Interpreters record on their own
        // month rosters instead ({@see seatRoster()}): a separate Schedule of three-hour Shifts is
        // not a shape any of them works. GI writes its own self-serve month ({@see galleryInterpretersScheduling()}).
        $groups = Group::where('collects_visitor_count', true)
            ->whereNotIn('slug', [self::PROGRAM, self::VISITOR_GUIDES, self::GUIDES_DU_ROM, Group::WAYFINDERS_SLUG, self::GALLERY_INTERPRETERS])
            ->orderBy('id')
            ->get();

        $now = OrgTime::now();

        $rows = [];
        foreach ($groups as $group) {
            // Member Persona first: the first seat lands on the first recent Shift, the one
            // left unrecorded, so her My sign-ups panel always carries a past Shift still owed
            // a number (#529, ADR-0023 §5).
            $roster = $this->livingRoster($group, memberFirst: true);
            if ($roster === []) {
                continue;
            }

            $schedule = $this->recentSchedule($group, $now);
            $shifts = $this->recentShifts($schedule, $now);

            $cursor = 0;
            foreach ($shifts as $index => $shift) {
                for ($seat = 0; $seat < self::RECENT_SEATS; $seat++, $cursor++) {
                    $member = $roster[$cursor % count($roster)];
                    $rows[] = $this->seatRecord($group, $shift, $member, $index, $seat, $now);
                }
            }
        }

        $this->writeSeatRecords($rows);
    }

    /**
     * The Group's living roster (Resigned / Deceased excluded — they cannot work a Shift),
     * id-ordered so the seated set is deterministic and the curated Personas, seeded first, take
     * the earliest seats. With `$memberFirst`, the Member Persona moves to the front where she
     * belongs to the Group, so the first seat is hers (#529).
     *
     * @return list<Member>
     */
    private function livingRoster(Group $group, bool $memberFirst = false): array
    {
        $roster = Member::whereHas('memberships', fn ($query) => $query
            ->where('group_id', $group->id)
            ->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased]))
            ->orderBy('id')
            ->get();

        if ($memberFirst) {
            $roster = $roster->sortBy(fn (Member $member) => $this->isMemberPersona($member) ? 0 : 1);
        }

        return $roster->values()->all();
    }

    /**
     * The recent, all-past Schedule for a collecting Group — published, spanning the window the
     * recent Shifts sit in. Keyed on (Group, name) so a reseed heals rather than duplicates.
     */
    private function recentSchedule(Group $group, CarbonImmutable $now): Schedule
    {
        return Schedule::firstOrCreate(
            ['group_id' => $group->id, 'name' => self::RECENT_SCHEDULE_NAME],
            [
                'starts_on' => $now->subDays(self::RECENT_SPAN_DAYS)->toDateString(),
                'ends_on' => $now->toDateString(),
                'state' => ScheduleState::Published,
                'description' => 'Recently completed shifts — the visitor numbers filed at sign-out.',
            ],
        );
    }

    /**
     * The recent Shifts on the Schedule — one per {@see RECENT_SHIFT_OFFSETS} entry, each a
     * three-hour morning Shift already ended, built on the org wall clock and stored in UTC
     * ({@see OrgTime}). Keyed on (Schedule, starts_at) so a reseed neither duplicates nor drifts.
     *
     * @return list<Shift>
     */
    private function recentShifts(Schedule $schedule, CarbonImmutable $now): array
    {
        $shifts = [];
        foreach (self::RECENT_SHIFT_OFFSETS as $offset) {
            $day = $now->subDays($offset);
            $startsAt = OrgTime::toUtc($day->setTime(10, 0)->toDateTimeString());
            $endsAt = OrgTime::toUtc($day->setTime(13, 0)->toDateTimeString());

            $shifts[] = Shift::firstOrCreate(
                ['schedule_id' => $schedule->id, 'starts_at' => $startsAt],
                [
                    'ends_at' => $endsAt,
                    'capacity' => self::RECENT_SEATS,
                    'audience' => ShiftAudience::Group,
                    'shift_kind_id' => null,
                ],
            );
        }

        return $shifts;
    }

    /**
     * One seat's after-the-shift record, as an upsert row. The first Shift of the Schedule is left
     * unrecorded — null on every column — because a null `visitor_count` is the outstanding marker
     * (ADR-0023 §5). Every later seat carries a count, a few of them a deliberate recorded zero
     * ("nobody came"), distinct from the null. A tour-leading Group also fills the second box
     * ({@see Group::$collects_extra_interactions}).
     *
     * Deterministic ({@see spread()}, not `fake()`) so a local reseed and a staging deploy read
     * identically. Every visitor column is present on every row — null where the Group does not
     * collect it — so the whole set upserts under one uniform column list.
     *
     * @return array<string, int|CarbonImmutable|null>
     */
    private function seatRecord(Group $group, Shift $shift, Member $member, int $shiftIndex, int $seat, CarbonImmutable $now): array
    {
        $row = [
            'shift_id' => $shift->id,
            'member_id' => $member->id,
            // These Groups have no Tours (#790).
            'tour_id' => null,
            'visitor_count' => null,
            'extra_interaction_count' => null,
            'visitors_france_europe' => null,
            'visitors_quebec' => null,
            'visitors_toronto' => null,
            'visitors_rest_of_canada' => null,
            'visitors_other_countries' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        // The first Shift stays outstanding: nobody has filed a number, so every seat is null.
        if ($shiftIndex === 0) {
            return $row;
        }

        $seed = $group->id * 6151 + $shiftIndex * 97 + $seat;

        // One seat in ten is a recorded zero — a real "nobody came", not an omission.
        $count = $this->spread($seed, 0, 9) === 0 ? 0 : $this->spread($seed + 1, 5, 40);
        $row['visitor_count'] = $count;

        if ($group->collects_extra_interactions) {
            $row['extra_interaction_count'] = $this->spread($seed + 2, 0, 10);
        }

        return $row;
    }

    /**
     * Split a visitor count into five origins that sum back to it exactly (ADR-0023 §3 — legacy
     * honours this on 712 of 712 rows). An even base, the remainder spread one-per-bucket, then
     * rotated by a seed so the columns are not always front-loaded. A zero count yields five zeros,
     * whose sum is still zero, so the invariant holds for a recorded zero as well.
     *
     * @return list<int>
     */
    private function splitProvenance(int $count, int $seed): array
    {
        $origins = array_fill(0, 5, intdiv($count, 5));
        for ($i = 0, $remainder = $count % 5; $i < $remainder; $i++) {
            $origins[$i]++;
        }

        $rotation = $this->spread($seed, 0, 4);

        return array_merge(array_slice($origins, $rotation), array_slice($origins, 0, $rotation));
    }

    /**
     * Write the seat rows in bulk (#474 keeps #431's rule — never a row at a time). An upsert on the
     * (Shift, Member) grain both seats the Sign-up and files its numbers in one statement, and on a
     * reseed restates each seat to its absolute value rather than doubling. `created_at` is written
     * on insert only; the seven visitor columns and `updated_at` are the healed set.
     *
     * @param  list<array<string, int|CarbonImmutable|null>>  $rows
     */
    private function writeSeatRecords(array $rows): void
    {
        foreach (array_chunk($rows, self::HOURS_CHUNK) as $chunk) {
            SignUp::upsert(
                $chunk,
                ['shift_id', 'member_id'],
                [
                    'tour_id',
                    'visitor_count',
                    'extra_interaction_count',
                    'visitors_france_europe',
                    'visitors_quebec',
                    'visitors_toronto',
                    'visitors_rest_of_canada',
                    'visitors_other_countries',
                    'updated_at',
                ],
            );
        }
    }

    /**
     * The Gallery Interpreters' handling collection (#584, ADR-0026 §3) — the artefacts a GI takes
     * onto the floor. Legacy's list runs to 144 named objects; the demo seeds a representative ~40.
     * Only Gallery Interpreters carries Objects; every other Group has none.
     */
    private const GALLERY_INTERPRETER_OBJECTS = [
        'Trilobite fossil', 'Ammonite shell', 'Shark tooth', 'Dinosaur bone cast', 'Amber with insect',
        'Fool’s gold (pyrite)', 'Amethyst geode', 'Rose quartz', 'Meteorite fragment', 'Volcanic pumice',
        'Petrified wood', 'Coral specimen', 'Sea urchin test', 'Nautilus shell', 'Sponge specimen',
        'Beaver pelt', 'Bison horn', 'Turtle shell', 'Snake skin', 'Ostrich egg',
        'Peacock feather', 'Butterfly display', 'Bird nest', 'Deer antler', 'Wolf skull replica',
        'Egyptian scarab replica', 'Roman coin cast', 'Greek pottery shard', 'Cuneiform tablet cast', 'Mummy amulet replica',
        'Inuit soapstone carving', 'First Nations beadwork', 'Woven basket', 'Silk textile sample', 'Cotton boll',
        'Bamboo section', 'Cacao pod replica', 'Spice box', 'Hand mill (quern) stone', 'Clay oil lamp replica',
    ];

    /** The Groups in legacy's hardcoded "MIS" audience, the union v1 offered as one choice (#1012). */
    private const MIS_GROUPS = ['gallery-interpreters', 'docents', 'guides-du-rom', 'visitor-guides', 'romforyou', Group::WAYFINDERS_SLUG];

    /**
     * Seed the saved group list "MIS" (#1012, ADR-0021 §4) with legacy's six program Groups, and
     * turn "Choose who can sign up" on for Visitor Wayfinders, the only Group that offered its
     * shifts to MIS and to other Groups in v1. Keyed on the list name, so a reseed heals the
     * members.
     */
    private function groupLists(): void
    {
        $ids = Group::query()->whereIn('slug', self::MIS_GROUPS)->pluck('id')->all();
        GroupList::firstOrCreate(['name' => 'MIS'])->groups()->sync($ids);

        Group::query()->where('slug', Group::WAYFINDERS_SLUG)->update(['chosen_audiences' => true]);
    }

    /**
     * Seed the Gallery Interpreters' handling collection (#584, ADR-0026 §3): the ~40 named Objects
     * a GI takes onto the floor, all Available (listed A to Z everywhere). Keyed on (Group, name) so a reseed
     * heals rather than duplicates. Only Gallery Interpreters gets Objects; skipped silently if the
     * Group is absent.
     */
    private function objects(): void
    {
        $group = Group::where('slug', self::GALLERY_INTERPRETERS)->first();

        if ($group === null) {
            return;
        }

        foreach (self::GALLERY_INTERPRETER_OBJECTS as $name) {
            HandlingObject::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['status' => ObjectStatus::Available],
            );
        }
    }

    /**
     * Objects linked to a Folder of the GI library (#1064, ADR-0039 §3), by Folder name. The
     * Folders come from data/document-libraries.php, so this runs after {@see documentLibraries()}.
     */
    private const GALLERY_INTERPRETER_OBJECT_FOLDERS = [
        'Trilobite fossil' => 'Dawn Of Life',
        'Amethyst geode' => 'Earth Sciences',
        'Meteorite fragment' => 'Earth Sciences',
        'Volcanic pumice' => 'Earth Sciences',
        'Bird nest' => 'Birds',
        'Peacock feather' => 'Birds',
    ];

    /** Officer comments on Available Objects (#1064). */
    private const GALLERY_INTERPRETER_OBJECT_COMMENTS = [
        'Amber with insect' => 'Fragile. Keep it in its tray, and show it under the hand lens.',
        'Ostrich egg' => 'Hold with two hands. The stand lives in the bottom drawer.',
    ];

    /** The one Unavailable Object and why (#1064): its past and coming sign-ups keep it. */
    private const GALLERY_INTERPRETER_UNAVAILABLE = ['Meteorite fragment', 'Cracked case. Away for repair until the spring.'];

    /** The one Archived Object (#1064): never reserved, so it only shows under Archived (1). */
    private const GALLERY_INTERPRETER_ARCHIVED = ['Plaster footprint cast', 'Broke in March. Not replaced.'];

    /**
     * Give the Gallery Interpreters' collection its detail (#1064, ADR-0039 §3): a few Folders,
     * officer comments, one Unavailable Object and one Archived one, so the Objects tab shows each
     * status. Runs after {@see scheduling()}, so the Unavailable Object keeps its reservations the way
     * a real one does, and the Archived one has none. Keyed on names, so a reseed heals.
     */
    private function objectDetails(): void
    {
        $group = Group::where('slug', self::GALLERY_INTERPRETERS)->first();

        if ($group === null) {
            return;
        }

        $objects = $group->objects()->get()->keyBy('name');

        foreach (self::GALLERY_INTERPRETER_OBJECT_FOLDERS as $name => $folderName) {
            $folder = DocumentFolder::where('group_id', $group->id)->where('name', $folderName)->first();
            $objects->get($name)?->update(['folder_id' => $folder?->id]);
        }

        foreach (self::GALLERY_INTERPRETER_OBJECT_COMMENTS as $name => $comment) {
            $objects->get($name)?->update(['comment' => $comment]);
        }

        [$name, $comment] = self::GALLERY_INTERPRETER_UNAVAILABLE;
        $objects->get($name)?->update(['status' => ObjectStatus::Unavailable, 'comment' => $comment]);

        [$name, $comment] = self::GALLERY_INTERPRETER_ARCHIVED;
        HandlingObject::updateOrCreate(
            ['group_id' => $group->id, 'name' => $name],
            ['status' => ObjectStatus::Archived, 'comment' => $comment],
        );
    }

    /**
     * Gallery Interpreters' Favourites (#1064, ADR-0039 §8): Object name => why. The posters are
     * the Chair Persona (a plain GI Member, so his row, first A to Z, shows Change and Remove), then GI roster
     * Members in id order.
     */
    private const GALLERY_INTERPRETER_FAVOURITES = [
        'Amethyst geode' => 'Light catches it from across the gallery and draws people over.',
        'Ostrich egg' => 'Everyone guesses how many hen eggs fit inside. The answer is about two dozen.',
        'Meteorite fragment' => 'The heaviest thing for its size on the cart. Visitors never expect it.',
        'Beaver pelt' => 'Soft, and it opens the fur trade story without any props.',
        'Trilobite fossil' => 'Children love counting the segments. A great way into deep time.',
        'Egyptian scarab replica' => 'A small object with a big story about the sun.',
    ];

    /**
     * Seed the Favourites above with a few likes each, the poster's own like included as posting
     * adds it (ADR-0039 §8). Keyed on (Member, Object), and likes only ever add, so a reseed heals.
     */
    private function favourites(): void
    {
        $group = Group::where('slug', self::GALLERY_INTERPRETERS)->first();

        if ($group === null) {
            return;
        }

        $chair = Member::where('email', PersonaCatalogue::CHAIR_EMAIL)->first();
        $roster = GroupMember::where('group_id', $group->id)
            ->orderBy('id')
            ->pluck('member_id')
            ->reject(fn (int $id) => $id === $chair?->id)
            ->values();

        if ($roster->count() < 12) {
            return;
        }

        $objects = $group->objects()->get()->keyBy('name');
        $index = 0;

        foreach (self::GALLERY_INTERPRETER_FAVOURITES as $name => $why) {
            $object = $objects->get($name);

            if ($object === null) {
                continue;
            }

            $posterId = $index === 0 && $chair !== null ? $chair->id : $roster[$index];
            $favourite = Favourite::updateOrCreate(
                ['object_id' => $object->id, 'member_id' => $posterId],
                ['why' => $why],
            );

            // The poster, then a different handful of the roster for each row: 6, 5, 4 ... likes.
            $likers = $roster->slice($index + 6, count(self::GALLERY_INTERPRETER_FAVOURITES) - $index)
                ->prepend($posterId)
                ->unique()
                ->all();
            $favourite->likers()->syncWithoutDetaching($likers);
            $index++;
        }
    }

    /**
     * Seed the Group's small kind vocabulary (ADR-0021 §3): the Docents' two daily tour
     * labels and the booked Group Tour. A real table so a qualification requirement has
     * somewhere to hang later; the first pass seeds the rows and builds no maintenance CRUD.
     * Ordered by `sort_order`, all active, keyed on (Group, name) so a reseed heals rather
     * than duplicates.
     *
     * @return array<string, ShiftKind>
     */
    private function shiftKinds(Group $group): array
    {
        $kinds = [];
        foreach ([self::HIGHLIGHTS_TOUR, self::GALLERY_TOUR, self::GROUP_TOUR] as $order => $name) {
            $kinds[$name] = ShiftKind::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['active' => true, 'sort_order' => $order],
            );
        }

        return $kinds;
    }

    /**
     * Seed a Group's Tour list and its kind mapping (#788, ADR-0033 §1) from a spec of
     * name => [open to all, mapped kind names], ordered as listed. Keyed on (Group, name), and
     * the mapping only ever adds, so a reseed heals rather than duplicates.
     *
     * @param  array<string, array{0: bool, 1: list<string>}>  $spec
     * @param  array<string, ShiftKind>  $kinds
     */
    private function tours(Group $group, array $spec, array $kinds): void
    {
        $order = 0;
        foreach ($spec as $name => [$openToAll, $kindNames]) {
            $tour = Tour::firstOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['active' => true, 'open_to_all' => $openToAll, 'sort_order' => $order++],
            );
            $tour->shiftKinds()->syncWithoutDetaching(
                collect($kindNames)->map(fn (string $kind): int => $kinds[$kind]->id)->all(),
            );
        }
    }

    /**
     * Seed a Group's status-rule settings (#793, ADR-0033 §7): the trainee Tour, the starter
     * Tours and the LOA rule, naming Tours already seeded by {@see tours()}. Plain overwrites, so
     * a reseed lands on the same state.
     *
     * @param  list<string>  $starterTours
     */
    private function tourRules(Group $group, ?string $traineeTour, array $starterTours, bool $loaRemovesQualifications): void
    {
        $group->update([
            'trainee_tour_id' => $traineeTour === null ? null : $group->tours()->where('name', $traineeTour)->value('id'),
            'loa_removes_qualifications' => $loaRemovesQualifications,
        ]);
        $group->tours()->whereIn('name', $starterTours)->update(['starter' => true]);
    }

    /**
     * Seed a Group's booking types and group-tour settings (#794, ADR-0032 §1, §4, §6): the types
     * in list order with their rates, the shift kind a Booking's Shift takes, and the label the
     * month's group-tour Schedule is named from. Types key on (Group, name), so a reseed heals
     * rather than duplicates.
     *
     * @param  array<string, array{0: int, 1: int}>  $spec
     */
    private function bookingTypes(Group $group, array $spec, ShiftKind $kind, string $label): void
    {
        $order = 0;
        foreach ($spec as $name => [$perVisitor, $perDocentHour]) {
            BookingType::updateOrCreate(
                ['group_id' => $group->id, 'name' => $name],
                ['rate_per_visitor' => $perVisitor, 'rate_per_docent_hour' => $perDocentHour, 'active' => true, 'sort_order' => $order++],
            );
        }

        $group->update(['group_tour_shift_kind_id' => $kind->id, 'group_tour_label' => $label]);
    }

    /**
     * Seed qualifications (#789, ADR-0033 §3) on a Group's Tours: most current Members give
     * several of the Tours that need one, with Last vet dates spread over the past six years, and
     * a few hold an inactive one as history. Every fifth Member holds none. A Trainee holds only
     * the trainee Tour, when the Group has one. Deterministic by roster order and keyed on
     * (Membership, Tour), so a reseed adds nothing.
     */
    private function qualifications(Group $group, ?string $traineeTour = null): void
    {
        $tours = $group->tours()->where('open_to_all', false)->orderBy('sort_order')->get();
        $trainee = $traineeTour === null ? null : $tours->firstWhere('name', $traineeTour);
        $vetted = $tours->reject(fn (Tour $tour): bool => $tour->is($trainee))->values();
        $today = OrgTime::today();

        $memberships = $group->memberships()->orderBy('id')->get()
            ->filter(fn (GroupMember $membership): bool => $membership->status->countsAsBelonging())
            ->values();

        foreach ($memberships as $index => $membership) {
            if ($index % 5 === 4 || $vetted->isEmpty()) {
                continue;
            }

            if ($membership->status === MembershipStatus::Trainee && $trainee !== null) {
                Qualification::firstOrCreate(
                    ['group_member_id' => $membership->id, 'tour_id' => $trainee->id],
                    ['active' => true, 'last_vet_date' => $today->subDays(10 + $index % 30)->toDateString()],
                );

                continue;
            }

            // Three to five Tours, starting at a different place in the list for each Member.
            $count = 3 + $index % 3;
            for ($k = 0; $k < $count; $k++) {
                $tour = $vetted[($index * 2 + $k) % $vetted->count()];
                Qualification::firstOrCreate(
                    ['group_member_id' => $membership->id, 'tour_id' => $tour->id],
                    [
                        // Every seventh Member's last Tour is kept as inactive history.
                        'active' => ! ($index % 7 === 0 && $k === $count - 1),
                        'last_vet_date' => $today->subDays(($index * 53 + $k * 137) % 2190 + 7)->toDateString(),
                    ],
                );
            }
        }
    }

    /**
     * Donations (#1212, ADR-0038 §16), so the roster's Last donation column isn't empty: the Donor
     * Persona's two gifts to Friends of Textiles & Costume, and one to three on roughly a third of
     * the memberships in each Group that takes donors. Les Amis records every amount, as it does in
     * the Legacy app; the others record one now and then. Dates fall in the last two years, never in
     * the future. Keyed on (membership, date), so a re-seed heals rather than duplicates.
     */
    private function donations(): void
    {
        $today = OrgTime::today();
        $author = Member::where('email', self::CHAIR_EMAIL)->firstOrFail();

        $donor = Member::where('email', PersonaCatalogue::DONOR_EMAIL)->firstOrFail();
        $textiles = $this->findGroup('friends-of-textiles-costume');
        if ($textiles !== null && ($membership = $donor->membershipIn($textiles)) !== null) {
            $this->donation($membership, $today->subMonths(2)->toDateString(), '50.00', $author);
            $this->donation($membership, $today->subMonths(14)->toDateString(), null, $author);
        }

        $memberships = GroupMember::query()
            ->whereIn('group_id', Group::whereIn('slug', self::TAKES_DONORS_GROUPS)->select('id'))
            ->whereNot('member_id', $donor->id)
            ->with('group')
            ->orderBy('id')
            ->get();

        foreach ($memberships as $membership) {
            $key = "donation:{$membership->group->slug}:{$membership->member_id}";
            if ($this->hash($key) % 100 >= 35) {
                continue;
            }

            $gifts = 1 + $this->hash("{$key}:count") % 3;
            for ($k = 0; $k < $gifts; $k++) {
                $date = $today->subDays($this->hash("{$key}:{$k}") % 730)->toDateString();
                $withAmount = $membership->group->slug === 'les-amis-francophiles' || $this->hash("{$key}:{$k}:amount") % 3 === 0;
                $amount = $withAmount ? number_format(25 * (1 + $this->hash("{$key}:{$k}:dollars") % 8), 2, '.', '') : null;

                $this->donation($membership, $date, $amount, $author);
            }
        }
    }

    private function donation(GroupMember $membership, string $date, ?string $amount, Member $author): void
    {
        // A date column reads back with a time on some drivers, so match it by date, not by value.
        $donation = Donation::query()
            ->where('group_member_id', $membership->id)
            ->whereDate('date', $date)
            ->firstOrNew(['group_member_id' => $membership->id]);

        $donation->fill(['date' => $date, 'amount' => $amount, 'created_by' => $author->id, 'updated_by' => $author->id])->save();
    }

    /**
     * Hours go live (PRD #406, ADR-0022). Seeded last — after every Group, Member,
     * membership and Sign-up exists — so a record can hang off a real roster.
     *
     * The reports are the point of the feature, and a report with no rows prints as an
     * empty page, so this fills two fiscal years across the tree: the one that closed,
     * in full, and the one under way, up to the current month (nobody logs hours they
     * have not worked yet). Two years so the fiscal-year picker has somewhere to go.
     *
     * The spread is chosen so each report has something to show:
     * - **Scheduled hours** land only on Groups that run scheduling, so the Summary
     *   Committee Statistics scheduled section has rows and the non-scheduling Groups
     *   are correctly absent from it (story 50).
     * - **Extra hours** land on every Group, scheduling or not, so a committee that
     *   runs no roster still reports work.
     * - **Meeting hours** land on Groups that hold meetings, as rows carrying a
     *   non-zero `meeting_id`, so the Member Meeting Hours summary and the detailed
     *   report's meetings column are not blank (stories 46, 51).
     * - Rows land on Groups three levels down but never on the DMV root itself — it
     *   stores no memberships (ADR-0036 §9) — so the own-versus-subtree rollup shows
     *   two different numbers, own being zero at the root (stories 41, 42, 52).
     * - Every fifth Member records nothing anywhere, so Members with Zero Hours,
     *   Zero Shift Hours and Zero Extra Hours all have names to list (stories 54, 55).
     *
     * Faker-free and idempotent, like the rest of this seeder. Numbers come from
     * {@see spread()} — a deterministic step on the ids, not `fake()`, which is absent
     * from the `--no-dev` staging build — and every row is written to an **absolute**
     * value rather than added to what is on file, so a reseed heals instead of doubling.
     * That is why this does not call {@see HoursRecord::enterExtra()}: the real entry
     * path is deliberately additive (ADR-0022 §2), which is the one thing a re-runnable
     * seeder cannot be.
     *
     * The seeded `scheduled_hours` are final numbers with the Group's `hours_multiplier`
     * already baked in, exactly as the legacy importer's rows are (ADR-0022 §7) —
     * nothing here re-applies it.
     *
     * Unlike the rest of the seeder, this phase writes in bulk rather than a row at a
     * time. Two fiscal years across the tree is a few thousand records, and a
     * `firstOrNew`/`save`/`exists` cycle for each cost about eleven thousand queries a
     * run. A staging deploy seeds once and never notices; the test suite seeds this class
     * dozens of times and paid it every time, which was enough to quadruple CI. The rows
     * built here are the ones the per-row version produced, in the same order, so the ids
     * and the demo data are unchanged.
     */
    private function hours(): void
    {
        $author = Member::where('email', self::CHAIR_EMAIL)->firstOrFail();

        // Never a month still to come: the current fiscal year stops at this month, and
        // the closed one runs its full twelve. Lexical comparison is safe on YYYYMM.
        $thisMonth = OrgTime::now()->format('Ym');
        $currentFiscalYear = OrgTime::currentFiscalYear();

        $months = [];
        foreach ([$currentFiscalYear - 1, $currentFiscalYear] as $fiscalYear) {
            foreach (OrgTime::fiscalYearMonths($fiscalYear) as $yearMonth) {
                if ($yearMonth <= $thisMonth) {
                    $months[] = $yearMonth;
                }
            }
        }

        // Container sections are page-less (PRD #289) and carry no roster, so they carry
        // no hours; every other Group in the tree does. The root is queried but stores no
        // memberships (ADR-0036 §9), so it yields no recorders and no rows of its own.
        $groups = Group::where('kind', '!=', Kind::Container)->orderBy('id')->get();

        $rosters = $this->hoursRecorders($groups);

        $rows = [];
        foreach ($groups as $group) {
            foreach ($rosters[$group->id] ?? [] as $memberId) {
                foreach ($months as $index => $yearMonth) {
                    foreach ($this->memberMonthHours($group, $memberId, $yearMonth, $index) as $row) {
                        $rows[] = $row;
                    }
                }
            }
        }

        $this->writeHours($rows, $author);
    }

    /**
     * Who records hours in each Group, resolved for the whole tree in one query rather
     * than one a Group.
     *
     * Recorders are drawn from the Group's living roster — never a departed Member, who
     * cannot accrue hours (ADR-0022 §4) — capped at a handful so the fiscal-year matrix
     * prints on a page rather than running to twenty rows a Group. Every fifth Member by
     * id is then held back entirely, so the zero-hours reports have a stable set of names
     * rather than an empty list.
     *
     * @param  EloquentCollection<int, Group>  $groups
     * @return array<int, list<int>> member ids, keyed by Group id
     */
    private function hoursRecorders(EloquentCollection $groups): array
    {
        $memberships = GroupMember::query()
            ->whereIn('group_id', $groups->modelKeys())
            ->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased])
            ->orderBy('member_id')
            ->get(['group_id', 'member_id'])
            ->groupBy('group_id');

        $recorders = [];
        foreach ($memberships as $groupId => $rows) {
            $recorders[(int) $groupId] = $rows
                ->pluck('member_id')
                ->take(self::HOURS_RECORDERS)
                ->reject(fn (int $memberId): bool => $memberId % 5 === 0)
                ->values()
                ->all();
        }

        return $recorders;
    }

    /**
     * One Member's hours in one Group for one month — the grain (ADR-0022 §1). Roughly
     * two months in three carry a row, so the twelve-month matrix has the gaps a real
     * year has rather than reading as a solid block. A month that also falls to a meeting
     * yields a second row carrying a non-zero `meeting_id`, which is how meeting hours are
     * told apart from ordinary extra hours (§1, the importer's note).
     *
     * The meeting id is synthetic. This seeder creates no Meetings and meeting-hours entry
     * is out of the first pass (§2), so the row carries exactly the shape the legacy
     * importer produces for a meeting with no v2 counterpart: a non-zero id nothing joins
     * to. The reports only ask whether it is the no-meeting sentinel, so they read
     * correctly. It is derived from the month, so a reseed heals the same row rather than
     * adding a second.
     *
     * `total_hours` is not a free field: it is written as the sum of the pair, so the
     * seeded rows satisfy the same identity every write path does (§1). `extra_interactions`
     * (ADR-0023 §6) sits outside that sum — a visitor count, not hours — and lands only on the
     * Groups whose sole route into the visitor report is the Hours tab ({@see EXTRA_INTERACTION_GROUPS}).
     *
     * @return list<array<string, int|string>>
     */
    private function memberMonthHours(Group $group, int $memberId, string $yearMonth, int $index): array
    {
        $seed = $memberId * 977 + $group->id * 31 + $index;

        if ($this->spread($seed, 0, 2) === 0) {
            return [];
        }

        $scheduled = $group->has_scheduling ? $this->spread($seed + 1, 0, 12) : 0;
        $extra = $this->spread($seed + 2, 0, 6);

        // Extra interactions (ADR-0023 §6): a whole visitor count typed on the Hours tab, outside
        // total_hours. Seeded on the Groups whose only route into Summary Visitor Interactions is
        // this column, so a fresh seed shows them there — ROM Travel's entire presence is here.
        $interactions = in_array($group->slug, self::EXTRA_INTERACTION_GROUPS, true)
            ? $this->spread($seed + 5, 15, 80)
            : 0;

        if ($scheduled === 0 && $extra === 0 && $interactions === 0) {
            return [];
        }

        $rows = [[
            'member_id' => $memberId,
            'group_id' => $group->id,
            'year_month' => $yearMonth,
            'meeting_id' => HoursRecord::NO_MEETING,
            'scheduled_hours' => $scheduled,
            'extra_hours' => $extra,
            'total_hours' => $scheduled + $extra,
            'extra_interactions' => $interactions,
        ]];

        // The meeting row gets no adjustment: the trail records a Member's own testimony,
        // and meeting hours come from an attendance roster, not from the entry form.
        if ($group->has_meetings && $this->spread($seed + 3, 0, 3) === 0) {
            $meetingExtra = $this->spread($seed + 4, 1, 3);

            $rows[] = [
                'member_id' => $memberId,
                'group_id' => $group->id,
                'year_month' => $yearMonth,
                'meeting_id' => self::MEETING_ID_BASE + (int) $yearMonth % 100,
                'scheduled_hours' => 0,
                'extra_hours' => $meetingExtra,
                'total_hours' => $meetingExtra,
                'extra_interactions' => 0,
            ];
        }

        return $rows;
    }

    /**
     * Write the built rows, then the append-only trail behind their extra hours
     * (ADR-0022 §6).
     *
     * The records go in as an upsert on the uniqueness grain, so a reseed restates a row
     * to its absolute value rather than doubling it — the same healing `firstOrNew` gave,
     * at one statement a chunk instead of two queries a row. They are written in build
     * order, so a first seed hands out the ids the per-row version did.
     *
     * Adjustments are written only where a record has none, because the log is
     * append-only and a reseed must not lengthen it. Every seventh record carries a
     * correction as well as its original entry, so the log shows the shape it has in
     * life: an overstatement and its negative fix, the two deltas still summing to the
     * record's `extra_hours`.
     *
     * Both passes are scoped to the rows built above rather than to the whole table, so
     * this reaches exactly as far as the per-row version did and never rewrites a record
     * some other seeder or test put there.
     *
     * @param  list<array<string, int|string>>  $rows
     */
    private function writeHours(array $rows, Member $author): void
    {
        if ($rows === []) {
            return;
        }

        $now = now();

        foreach (array_chunk($rows, self::HOURS_CHUNK) as $chunk) {
            HoursRecord::upsert(
                array_map(
                    fn (array $row): array => $row + ['created_at' => $now, 'updated_at' => $now],
                    $chunk,
                ),
                ['member_id', 'group_id', 'year_month', 'meeting_id'],
                ['scheduled_hours', 'extra_hours', 'total_hours', 'extra_interactions', 'updated_at'],
            );
        }

        // The rows whose extra hours need a trail, as a lookup on the grain: an upsert
        // hands back no ids, and on a reseed the rows already carried ids of their own,
        // so the ids are read back rather than tracked through the write.
        $owed = [];
        foreach ($rows as $row) {
            if ($row['meeting_id'] === HoursRecord::NO_MEETING && $row['extra_hours'] > 0) {
                $owed[$row['member_id'].':'.$row['group_id'].':'.$row['year_month']] = true;
            }
        }

        $records = HoursRecord::query()
            ->where('meeting_id', HoursRecord::NO_MEETING)
            ->whereIn('group_id', array_unique(array_column($rows, 'group_id')))
            ->get(['id', 'member_id', 'group_id', 'year_month', 'extra_hours'])
            ->filter(fn (HoursRecord $record): bool => isset(
                $owed[$record->member_id.':'.$record->group_id.':'.$record->year_month]
            ));

        $logged = HoursAdjustment::query()
            ->whereIn('hours_record_id', $records->modelKeys())
            ->distinct()
            ->pluck('hours_record_id')
            ->flip();

        $adjustments = [];
        foreach ($records as $record) {
            if ($logged->has($record->id)) {
                continue;
            }

            $deltas = $record->id % 7 === 0
                ? [$record->extra_hours + 2, -2]
                : [$record->extra_hours];

            foreach ($deltas as $delta) {
                $adjustments[] = [
                    'hours_record_id' => $record->id,
                    'delta' => $delta,
                    'created_by' => $author->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($adjustments, self::HOURS_CHUNK) as $chunk) {
            HoursAdjustment::insert($chunk);
        }
    }

    /**
     * A few News Posts (ADR-0040), so the News page shows a feed rather than an empty message —
     * the help screenshots (#528) read it. All Members Posts by the President, a Group Post to
     * Communications by its Secretary Persona, and one to Docents by its Chair. Keyed on
     * (author, title) so a reseed heals rather than duplicates; dated a few days apart so the
     * feed shows a spread of dates.
     */
    private function posts(): void
    {
        $now = OrgTime::now();

        foreach ($this->postItems() as $index => [$email, $groupSlug, $title, $body]) {
            $author = Member::where('email', $email)->first();
            $group = $groupSlug === null ? null : $this->findGroup($groupSlug);

            if ($author === null || ($groupSlug !== null && $group === null)) {
                continue;
            }

            $post = Post::firstOrNew(['author_id' => $author->id, 'title' => $title]);
            $post->audience = $group === null ? PostAudience::AllMembers : PostAudience::Group;
            $post->group_id = $group?->id;
            $post->body = $body;
            $post->created_at ??= $now->subDays(1 + $index * 3);
            $post->save();

            // The first item is the All Members Pinned Post (#985), so News shows a pin.
            if ($index === 0) {
                $post->pin();
            }
        }
    }

    /**
     * Three live Flash Messages (ADR-0043 §3–§5), so the pop-up shows on staging and in the help
     * shots (#1163): two to All Members, one of them long enough for Read more, and one to
     * Docents, which the Member Persona reads. Keyed on (author, Group) so a reseed heals rather
     * than duplicates; the end date moves with the reseed, so they stay live.
     */
    private function flashMessages(): void
    {
        $today = OrgTime::today();

        foreach ($this->flashMessageItems() as [$email, $groupSlug, $days, $body]) {
            $author = Member::where('email', $email)->first();
            $group = $groupSlug === null ? null : $this->findGroup($groupSlug);

            if ($author === null || ($groupSlug !== null && $group === null)) {
                continue;
            }

            $message = FlashMessage::firstOrNew(['author_id' => $author->id, 'group_id' => $group?->id]);
            $message->audience = $group === null ? PostAudience::AllMembers : PostAudience::Group;
            $message->body = $body;
            $message->ends_on = $today->addDays($days);
            $message->ended_at = null;
            $message->save();
        }
    }

    /**
     * The demo Flash Messages: author email, Group slug (null for All Members), days left, body.
     *
     * @return list<array{string, string|null, int, string}>
     */
    private function flashMessageItems(): array
    {
        return [
            [
                'margaret.chen@dmv.test', null, 10,
                '<p>The DMV Executive invites you to the Service Recognition Awards and Seasonal Celebration <strong>next Tuesday, from 4:00 to 6:00 p.m.</strong> in the Education Centre.</p><p>We will honour Members reaching 5, 10, 15, 20, 25 and 30 years of service, and the recipients of this year’s special awards. Light refreshments will be served.</p><p>Please reply on the Invitations page by Friday so we can plan for numbers. If you need help replying, call DMV Reception.</p><p>We look forward to celebrating with you.</p>',
            ],
            [
                self::CHAIR_EMAIL, null, 5,
                '<p>The holiday schedules are posted. Several Groups need help over the last week of the year: please check your Group’s Schedule and sign up if you can.</p>',
            ],
            [
                self::CHAIR_EMAIL, 'docents', 14,
                '<p>The January training session moves to Room 4. Bring your tour binder.</p>',
            ],
        ];
    }

    /**
     * Two meetings on the Executive committee (#530), so its Meetings tab shows real cards;
     * the Record a meeting walkthrough shoots it as the Executive Secretary. One is ahead with
     * an agenda, one is behind with an agenda and minutes. Dated from today on the org wall
     * clock and keyed on (Group, title), so a reseed moves the dates rather than duplicating
     * the rows.
     */
    private function meetings(): void
    {
        $executive = $this->findGroup('executive');

        if ($executive === null || ! $executive->has_meetings) {
            return;
        }

        $today = OrgTime::now()->startOfDay();

        foreach ($this->meetingSpecs($today) as $spec) {
            $meeting = Meeting::updateOrCreate(
                ['group_id' => $executive->id, 'title' => $spec['title']],
                [
                    'held_at' => $spec['held_at']->utc(),
                    'description' => $spec['description'],
                    'location' => 'Volunteer lounge, Level 1',
                    'video_url' => 'https://example.com/dmv-executive',
                    'is_published' => true,
                ],
            );

            // Its own Group as its one Participant (ADR-0044 §2), so the flagged Meetings tab
            // opens its papers to the Executive's roster.
            MeetingParticipant::updateOrCreate(
                ['meeting_id' => $meeting->id, 'type' => ParticipantType::Group, 'group_id' => $executive->id],
            );

            foreach ($spec['links'] as $link) {
                MeetingLink::updateOrCreate(
                    ['meeting_id' => $meeting->id, 'kind' => $link],
                    ['url' => "https://example.com/dmv-executive/{$meeting->id}/{$link->value}"],
                );
            }
        }
    }

    /**
     * The seeded meetings, the one ahead first.
     *
     * @return list<array{title: string, held_at: CarbonImmutable, description: string, links: list<MeetingLinkKind>}>
     */
    private function meetingSpecs(CarbonImmutable $today): array
    {
        return [
            [
                'title' => 'Monthly Executive meeting',
                'held_at' => $today->addDays(9)->setTime(10, 0),
                'description' => 'Standing monthly meeting. Committee reports, the fall volunteer fair, and the budget update.',
                'links' => [MeetingLinkKind::Agenda],
            ],
            [
                'title' => 'Summer planning meeting',
                'held_at' => $today->subDays(21)->setTime(10, 0),
                'description' => 'Planning for the fall term: orientation dates, program recruitment, and the Directory photo drive.',
                'links' => [MeetingLinkKind::Agenda, MeetingLinkKind::Minutes],
            ],
        ];
    }

    /**
     * A handful of Invitations (ADR-0034), so the Dashboard's Invitations panel and the
     * Invitations page have something to show. The member Persona has two waiting for her
     * reply (one with Options), one she has accepted, and one past; the Chair hosts a Draft
     * and the Scheduler has one waiting too. Keyed on (Host, name) and (Invitation, Member),
     * so a reseed heals the seeded Replies rather than duplicating rows.
     */
    private function invitations(): void
    {
        $member = Member::where('email', PersonaCatalogue::MEMBER_EMAIL)->firstOrFail();
        $chair = Member::where('email', PersonaCatalogue::CHAIR_EMAIL)->firstOrFail();
        $librarian = Member::where('email', PersonaCatalogue::LIBRARIAN_EMAIL)->firstOrFail();
        $scheduler = Member::where('email', PersonaCatalogue::SCHEDULER_EMAIL)->firstOrFail();

        $crowd = Member::query()->canBeGuest()
            ->whereNotIn('email', PersonaCatalogue::emails())
            ->orderBy('id')
            ->limit(24)
            ->get()
            ->values();

        $today = OrgTime::today();

        foreach ($this->invitationSpecs($today, $member, $chair, $librarian, $scheduler) as $i => $spec) {
            $invitation = Invitation::withTrashed()
                ->where('host_id', $spec['host']->id)
                ->where('name', $spec['name'])
                ->first() ?? new Invitation(['name' => $spec['name']]);
            $invitation->fill([
                'date' => $spec['date']->toDateString(),
                'start_time' => $spec['start'],
                'end_time' => $spec['end'],
                'description' => $spec['description'],
                'guest_limit' => $spec['limit'],
            ]);
            $invitation->host_id = $spec['host']->id;
            $invitation->state = $spec['state'];
            $invitation->deleted_at = null;
            $invitation->save();

            $options = [];
            foreach ($spec['options'] as $name) {
                $options[] = $invitation->options()->firstOrCreate(['name' => $name])->id;
            }
            $invitation->options()->whereNotIn('id', $options)->delete();

            $replies = $spec['personas'];
            // A slice of the generated roster, different for each Invitation, with a spread
            // of Replies so the Host's guest list shows counts.
            foreach ($crowd->slice($i * 3, 12)->values() as $j => $guest) {
                $replies[] = [$guest, [Reply::Accepted, Reply::NoReply, Reply::Declined, Reply::Accepted][$j % 4], []];
            }

            foreach ($replies as [$guestMember, $reply, $chosen]) {
                $guest = Guest::firstOrNew(['invitation_id' => $invitation->id, 'member_id' => $guestMember->id]);
                $guest->reply = $reply;
                $guest->save();
                $guest->options()->sync($reply === Reply::Accepted
                    ? array_values(array_intersect_key($options, array_flip($chosen)))
                    : []);
            }
        }
    }

    /**
     * The seeded Invitations, soonest first. `personas` lists [Member, Reply, Option indexes].
     *
     * @return list<array{host: Member, name: string, date: CarbonImmutable, start: string, end: string, description: string, limit: int|null, state: InvitationState, options: list<string>, personas: list<array{0: Member, 1: Reply, 2: list<int>}>}>
     */
    private function invitationSpecs(CarbonImmutable $today, Member $member, Member $chair, Member $librarian, Member $scheduler): array
    {
        return [
            [
                'host' => $chair,
                'name' => 'Volunteer holiday reception',
                'date' => $today->addDays(8),
                'start' => '16:00',
                'end' => '18:00',
                'description' => "Join the Executive for a glass of cider and a thank-you for the year's work. Rotunda, Level 1.",
                'limit' => 150,
                'state' => InvitationState::Open,
                'options' => [],
                'personas' => [
                    [$member, Reply::NoReply, []],
                    [$scheduler, Reply::NoReply, []],
                    [$librarian, Reply::Accepted, []],
                ],
            ],
            [
                'host' => $librarian,
                'name' => 'Behind the scenes: the textile study room',
                'date' => $today->addDays(19),
                'start' => '09:30',
                'end' => '11:00',
                'description' => 'A small-group visit to the textile study room with the collections team, before the galleries open. Meet at the staff entrance.',
                'limit' => 20,
                'state' => InvitationState::Open,
                'options' => ['Coffee and pastries after', 'Step-free route'],
                'personas' => [
                    [$member, Reply::NoReply, []],
                    [$chair, Reply::Accepted, [0]],
                ],
            ],
            [
                'host' => $chair,
                'name' => 'Long-service awards luncheon',
                'date' => $today->addDays(41),
                'start' => '12:00',
                'end' => '14:00',
                'description' => 'Lunch in honour of this year’s five-, ten- and twenty-year volunteers. Signy Eaton Gallery.',
                'limit' => 80,
                'state' => InvitationState::Open,
                'options' => ['Vegetarian lunch', 'Gluten-free lunch'],
                'personas' => [
                    [$member, Reply::Accepted, [0]],
                    [$scheduler, Reply::Declined, []],
                ],
            ],
            [
                'host' => $chair,
                'name' => 'Spring volunteer fair: helpers’ briefing',
                'date' => $today->addDays(90),
                'start' => '10:00',
                'end' => '11:30',
                'description' => 'A briefing for the volunteers staffing program tables at the spring fair. Not sent yet.',
                'limit' => null,
                'state' => InvitationState::Draft,
                'options' => [],
                'personas' => [
                    [$member, Reply::NoReply, []],
                ],
            ],
            [
                'host' => $chair,
                'name' => 'Fall welcome tea',
                'date' => $today->subDays(25),
                'start' => '14:00',
                'end' => '15:30',
                'description' => 'Tea and introductions for this fall’s new volunteers and their mentors.',
                'limit' => null,
                'state' => InvitationState::Open,
                'options' => [],
                'personas' => [
                    [$member, Reply::Accepted, []],
                ],
            ],
        ];
    }

    /**
     * A Document library on every Group with the documents capability (#718, #727, spec #721,
     * ADR-0030), so testers find working libraries without uploading first. Groups sampled
     * from legacy take their library from data/document-libraries.php: Docents in the legacy
     * Data Sheets shape, Committees and Programs with their legacy Topics. Every other Group
     * gets {@see standardLibrary()}. Each root has Document categories and an item with none,
     * so Other shows.
     *
     * Files go through {@see DocumentStorage} onto the private disk, like a real upload.
     * Keyed on (Group, Folder, name, filename or title): a reseed heals the rows and stores
     * no second copy of a file, the same rule as {@see seedPhoto()}.
     */
    private function documentLibraries(): void
    {
        $storage = new DocumentStorage;
        $libraries = require __DIR__.'/data/document-libraries.php';

        Group::where('has_documents', true)->orderBy('id')->get()
            ->each(function (Group $group) use ($storage, $libraries) {
                $library = $libraries[$group->slug] ?? $this->standardLibrary($group);
                $library['items'][] = ['link' => 'https://www.rom.on.ca/en/visit', 'title' => 'Visiting the ROM'];

                $this->libraryLevel($group, null, $library, $this->librarian($group), $storage);
            });

        $this->pruneDocumentFiles($storage);
    }

    /**
     * Delete each file under documents/ that no Document points at. `migrate:fresh --seed`
     * (every staging deploy) drops the rows but not the files, so without this each reseed
     * leaves the last set of demo files behind. Files a Document still points at stay, so a
     * reseed on a live database loses nothing.
     */
    private function pruneDocumentFiles(DocumentStorage $storage): void
    {
        $referenced = Document::whereNotNull('storage_path')->pluck('storage_path')->flip();

        collect(Storage::disk('local')->files(DocumentStorage::DIRECTORY))
            ->reject(fn (string $path) => $referenced->has($path))
            ->each(fn (string $path) => $storage->delete($path));
    }

    /**
     * Seed one level of a library spec: its Document categories, then its items (Documents,
     * and Folders with their contents), each under its Document category or none. The spec
     * format is described in data/document-libraries.php.
     *
     * @param  array<string, mixed>  $level
     */
    private function libraryLevel(Group $group, ?DocumentFolder $folder, array $level, ?Member $uploader, DocumentStorage $storage): void
    {
        $entries = [];

        foreach ($level['sections'] ?? [] as $name => $items) {
            $category = $group->documentCategories()->firstOrCreate(['folder_id' => $folder?->id, 'name' => $name]);

            foreach ($items as $item) {
                $entries[] = [$item, $category->id];
            }
        }

        foreach ($level['items'] ?? [] as $item) {
            $entries[] = [$item, null];
        }

        $index = 0;
        foreach ($entries as [$spec, $categoryId]) {
            if (is_array($spec) && isset($spec['name'])) {
                $child = $group->documentFolders()->firstOrCreate(
                    ['parent_id' => $folder?->id, 'name' => $spec['name']],
                    ['visibility' => isset($spec['visibility']) ? DocumentVisibility::from($spec['visibility']) : null],
                );
                $child->category_id = $categoryId;
                $child->save();

                $this->libraryLevel($group, $child, $spec, $uploader, $storage);

                continue;
            }

            $this->libraryDocument($group, $folder, $categoryId, is_string($spec) ? ['file' => $spec] : $spec, $uploader, $storage, $index++);
        }
    }

    /**
     * Find or create one seeded Document. A file is generated and stored only when its row
     * is new, so a reseed leaves no orphaned second copy on the disk.
     *
     * @param  array{file?: string, link?: string, title?: string, lines?: list<string>}  $spec
     */
    private function libraryDocument(Group $group, ?DocumentFolder $folder, ?int $categoryId, array $spec, ?Member $uploader, DocumentStorage $storage, int $index): void
    {
        $rows = $group->documents()->where('folder_id', $folder?->id);

        if (isset($spec['link'])) {
            $document = (clone $rows)->where('kind', DocumentKind::Link)->where('title', $spec['title'])->first()
                ?? $group->documents()->make([
                    'folder_id' => $folder?->id,
                    'kind' => DocumentKind::Link,
                    'title' => $spec['title'],
                ]);
            $document->url = $spec['link'];
        } else {
            $filename = SafeFilename::from($spec['file']);
            $document = (clone $rows)->where('kind', DocumentKind::File)->where('original_filename', $filename)->first();

            if ($document === null) {
                $document = $group->documents()->make([
                    'folder_id' => $folder?->id,
                    'kind' => DocumentKind::File,
                    // The cleaned name: a Group name like "Exhibition/ Tours" must not read as a path.
                    ...$this->storeDemoFile($storage, $filename, $spec['lines'] ?? ['A sample file for the demo Document library.']),
                ]);
            }
        }

        $document->category_id = $categoryId;
        $document->uploaded_by_id = $uploader?->id;
        $document->uploaded_at ??= OrgTime::now()->subDays(3 + $index * 9);
        $document->save();
    }

    /**
     * Generate a small file from text lines (a one-page PDF, or plain text or CSV) and store
     * it through the storage service, as an upload would be.
     *
     * @param  list<string>  $lines
     * @return array{original_filename: string, storage_path: string, mime_type: string, size_bytes: int}
     */
    private function storeDemoFile(DocumentStorage $storage, string $filename, array $lines): array
    {
        $bytes = str_ends_with($filename, '.pdf')
            ? $this->demoPdf(pathinfo($filename, PATHINFO_FILENAME), $lines)
            : implode("\n", $lines)."\n";

        $path = tempnam(sys_get_temp_dir(), 'demo-document');
        file_put_contents($path, $bytes);

        try {
            return $storage->store(new UploadedFile($path, $filename, null, null, true));
        } finally {
            @unlink($path);
        }
    }

    /**
     * A one-page PDF showing a heading and a few lines of text: small, valid, and openable.
     *
     * @param  list<string>  $lines
     */
    private function demoPdf(string $heading, array $lines): string
    {
        // The standard Helvetica font reads single-byte WinAnsi text, so convert from UTF-8.
        $escape = fn (string $text) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], mb_convert_encoding($text, 'Windows-1252', 'UTF-8'));

        $text = 'BT /F1 18 Tf 72 720 Td 16 TL ('.$escape($heading).') Tj /F1 11 Tf T*';
        foreach ($lines as $line) {
            $text .= ' ('.$escape($line).") '";
        }
        $text .= ' ET';

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($number + 1)." 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Who the seeded Documents name as uploader: the Group's Librarian, else its Chair, else
     * nobody. On Docents that is the Librarian Persona.
     */
    private function librarian(Group $group): ?Member
    {
        foreach ([Role::Librarian, Role::Chair] as $role) {
            $member = Member::query()
                ->whereHas('memberships', fn ($membership) => $membership
                    ->where('group_id', $group->id)
                    ->whereHas('roles', fn ($roles) => $roles->where('role', $role)))
                ->orderBy('id')
                ->first();

            if ($member !== null) {
                return $member;
            }
        }

        return null;
    }

    /**
     * The library every Group not sampled from legacy gets: shared reference material and
     * Group-only committee business, each under its own Document category. Filenames never
     * carry the Group's name, since some Group names name a person.
     *
     * @return array<string, mixed>
     */
    private function standardLibrary(Group $group): array
    {
        return [
            'sections' => [
                'Reference' => [
                    [
                        'name' => 'Handbook',
                        'visibility' => DocumentVisibility::Members->value,
                        'items' => [
                            ['file' => 'Group handbook.pdf', 'lines' => [
                                "About {$group->name}: what the Group does, and how a new volunteer joins in.",
                                'Read this before your first shift or meeting.',
                            ]],
                            [
                                'name' => 'Orientation',
                                'items' => [
                                    ['file' => 'Welcome letter.txt', 'lines' => [
                                        "Welcome to {$group->name}.",
                                        'Your Chair will be in touch about orientation dates.',
                                    ]],
                                    [
                                        'name' => 'Checklists',
                                        'items' => [
                                            ['file' => 'First day checklist.txt', 'lines' => [
                                                '- Pick up your volunteer badge at the DMV office.',
                                                '- Read the handbook.',
                                                '- Meet your Chair.',
                                            ]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'Meetings' => [
                    [
                        'name' => 'Committee business',
                        'visibility' => DocumentVisibility::Group->value,
                        'items' => [
                            ['file' => 'Meeting schedule.csv', 'lines' => [
                                'Date,Time,Room',
                                '2026-10-14,10:00,Volunteer lounge',
                                '2026-11-11,10:00,Volunteer lounge',
                                '2026-12-09,10:00,Volunteer lounge',
                            ]],
                            [
                                'name' => 'Minutes',
                                'items' => [
                                    ['file' => 'September minutes.pdf', 'lines' => [
                                        'Present: the Chair, the Secretary and six members.',
                                        'Fall recruitment and the volunteer fair were discussed.',
                                    ]],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * The seeded Posts, newest first: author email, Group slug (null for All Members), title,
     * body HTML. Plain notices a Group would really post.
     *
     * @return list<array{string, string|null, string, string}>
     */
    private function postItems(): array
    {
        return [
            [
                'margaret.chen@dmv.test', null,
                'Fall orientation for new Volunteers',
                '<p>New Volunteers start the fall term with a morning orientation in the volunteer lounge. Returning Members are welcome to sit in.</p><p>Coffee is ready from 9 a.m., and the session runs from <strong>9:30 to noon</strong>.</p>',
            ],
            [
                'nadia.haddad@dmv.test', 'communications',
                'Newsletter copy due Friday',
                '<p>Send your pieces for the next newsletter by Friday. Short items are welcome: a photo and two lines is plenty.</p>',
            ],
            [
                self::CHAIR_EMAIL, 'docents',
                'New tour notes in the library',
                '<p>The updated tour notes are in the Docents library. Please read them before your next Shift.</p>',
            ],
            [
                'margaret.chen@dmv.test', null,
                'Add your photo to the Directory',
                '<p>The Directory now shows a photo beside every name. Open My Profile from your initials in the top bar and add a recent photo. A square head-and-shoulders shot works best.</p>',
            ],
        ];
    }

    /**
     * A deterministic number in `[$min, $max]` from a seed — this seeder's stand-in for
     * `fake()`, which is a dev-only dependency absent from the `--no-dev` staging build.
     * The same seed always gives the same number, so a local reseed and a staging deploy
     * read identically, and a screenshot taken today still matches next week.
     *
     * `crc32` rather than a linear step, because a linear step is not mixed enough for
     * this. A classic LCG multiplier shares small factors with the ranges here, so
     * consecutive seeds walk a short repeating cycle — which in a twelve-month matrix
     * shows up as whole columns of zeros, exactly the thing a demo report must not have.
     */
    private function spread(int $seed, int $min, int $max): int
    {
        return $min + crc32((string) $seed) % ($max - $min + 1);
    }

    /**
     * The curated DMV org tree — the single source of truth (PRD #139). Built
     * from the node helpers below so the shape reads like the source comment.
     *
     * @return array<string, mixed>
     */
    private function tree(): array
    {
        return [
            'name' => 'DMV',
            'slug' => self::ROOT,
            'kind' => Kind::StandingCommittee,
            'description' => 'The DMV at large — the root of the org tree.',
            'children' => [
                // Governance & Operations — a container section grouping the
                // org-level standing committees; not itself a Group (PRD #289).
                $this->container('Governance & Operations', [
                    $this->sc('Associated Friends'),
                    $this->sc('Awards'),
                    $this->sc("Chairs' Corner"),
                    $this->sc('Communications'),
                    $this->sc('DEI Committee'),
                    $this->sc('Endowments'),
                    $this->sc('Executive'),
                    $this->sc('First Magnitude'),
                    $this->sc('Governance'),
                    $this->sc('Health & Safety'),
                    $this->sc('Membership'),
                    $this->sc('Nominations'),
                    $this->sc('Records'),
                    $this->sc('Social'),
                    $this->sc('System Services'),
                ]),
                // Programs — a container section grouping the member-facing
                // operating units, with their working groups and exhibition cohorts.
                $this->container('Programs', [
                    // Docents lead tours, so they collect the split — the visitor count and
                    // the talked-to second box (ADR-0023 §2) — and their historical figures came
                    // off a booking table, so they carry the incomplete marker (§6).
                    $this->program('Docents', [
                        // The one active Docents sub-group, chaired by its own Persona so
                        // testers see a sub-group Chair's view beside the Docents Chair's
                        // parent-officer view (#882, ADR-0036 §11).
                        $this->workingGroup('Sections', 'docents-sections'),
                        $this->cohort('Pompeii', archived: true),
                        $this->cohort('Ultimate Dinosaurs', archived: true),
                        $this->cohort('Forbidden City', archived: true),
                    ], GroupLogo::Docents, capabilities: [
                        'collects_visitor_count' => true,
                        'collects_extra_interactions' => true,
                        'visitor_figures_await_booking' => true,
                        // Tours and qualifications (ADR-0033): Docents keep a Tour list.
                        'has_vetting' => true,
                        // Group tours (ADR-0032 §2): Docents take client Bookings.
                        'has_bookings' => true,
                        // Reminders on with the standard 3 lead days (ADR-0024 §7) — one of the
                        // five Groups that run them today. The lead days stay at the column
                        // default, so only the switch is set here.
                        'reminders_enabled' => true,
                    ]),
                    // GDR is the one Group in fifteen years with visitor provenance (ADR-0023 §3):
                    // it collects the count, the split, the five origins, and the booking marker.
                    $this->program('Guides du ROM', [], GroupLogo::GuidesDuRom, capabilities: [
                        'collects_visitor_count' => true,
                        'collects_extra_interactions' => true,
                        'collects_visitor_provenance' => true,
                        'visitor_figures_await_booking' => true,
                        'reminders_enabled' => true,
                        // Tours and qualifications (ADR-0033): GDR keeps a Tour list.
                        'has_vetting' => true,
                        // Group tours (ADR-0032 §2): GDR takes client Bookings.
                        'has_bookings' => true,
                    ]),
                    $this->program('Les Amis Francophiles', [], GroupLogo::LesAmisFrancophiles),
                    $this->program('DMV Hands-on Tours', [
                        $this->workingGroup('Social', 'hands-on-tours-social'),
                        $this->workingGroup('Training', 'hands-on-tours-training'),
                        $this->workingGroup('Vetting', visibility: ListingVisibility::Public),
                    ], GroupLogo::DmvHandsOnTours),
                    // Gallery Interpreters work the galleries, not tours: they collect one
                    // number, the visitor count, which already is an interaction count (§2).
                    $this->program('Gallery Interpreters', [
                        // A Private subgroup nested in a Program — the strictest
                        // tier, exercised on staging (PRD #268, ADR-0019).
                        $this->workingGroup('Events', 'gallery-interpreters-events', ListingVisibility::Private),
                    ], GroupLogo::GalleryInterpreters, capabilities: [
                        'collects_visitor_count' => true,
                        // GI is the one Group that keeps Objects (#1059, ADR-0039 §1).
                        'has_objects' => true,
                        // GI is the one self-serve Group: any Member authors their own gallery
                        // Shift, in 45-minute units (#582, ADR-0026 §1 and §2).
                        'self_serve_shifts' => true,
                        // One hour credited per 45-minute unit — a 1.333 multiplier (ADR-0026 §7).
                    ], hoursMultiplier: 1.333),
                    // ROMForYou deliberately ships no mark — the visible generic
                    // fallback the launcher exercises on a top-level program (#257).
                    // ROMForYou runs desk-style presentations — one visitor count — and its
                    // legacy figure came off a booking table most severely of all (§6: 293 of
                    // 1,055 in fiscal 2026), so it flies the incomplete marker.
                    $this->program('ROMForYou', [
                        $this->workingGroup('Content Development', visibility: ListingVisibility::Public),
                        $this->workingGroup('Team Leads — adult presentations'),
                        $this->workingGroup('Outreach'),
                        $this->workingGroup('Adapted Presentations'),
                    ], capabilities: [
                        'collects_visitor_count' => true,
                        'visitor_figures_await_booking' => true,
                    ]),
                    // Visitor Guides and Visitor Wayfinders staff desks: one visitor count each,
                    // no second box (§2). They are the forced-entry Groups behind legacy's 96-98%.
                    // Visitor Guides runs the empty-desk alert in legacy — its Desk kind is the
                    // one watched kind, seeded on in scheduling() (#487, ADR-0024 §7).
                    $this->program('Visitor Guides', [], GroupLogo::VisitorGuides, capabilities: [
                        'collects_visitor_count' => true,
                        'reminders_enabled' => true,
                        'empty_desk_alert_enabled' => true,
                    ]),
                    $this->program('Visitor Wayfinders', [
                        $this->workingGroup('Documentation', visibility: ListingVisibility::Public),
                        $this->workingGroup('Shadow Shift & Vetting Volunteers'),
                        $this->workingGroup('Social Committee'),
                        $this->cohort('OSIRIS REX VOLUNTEERS', stale: true),
                        $this->cohort('TRex Spot Tours', archived: true),
                        $this->cohort('Blue Whale', archived: true),
                        $this->cohort('Zuul', archived: true),
                    ], GroupLogo::VisitorWayfinders, capabilities: [
                        'collects_visitor_count' => true,
                        'reminders_enabled' => true,
                    ]),
                    // ROMWalks — one coherent subtree merged from the source's
                    // two differing listings (see class docblock).
                    $this->program('ROMWalks', [
                        $this->workingGroup('Brochure Committee'),
                        $this->workingGroup('Education', visibility: ListingVisibility::Public),
                        $this->workingGroup('PR Committee'),
                        $this->workingGroup('Script Vetting'),
                        $this->workingGroup('Statistical', visibility: ListingVisibility::Public),
                        $this->workingGroup('Training', 'romwalks-training'),
                        $this->workingGroup('Walker Vetting'),
                    ], GroupLogo::Romwalks, capabilities: [
                        // A walk is a led tour, so ROMWalks collects the split; its figures came
                        // off a booking table too, so it carries the incomplete marker (§6).
                        'collects_visitor_count' => true,
                        'collects_extra_interactions' => true,
                        'visitor_figures_await_booking' => true,
                    ], hoursMultiplier: 2),
                    $this->program('Reception', [
                        $this->workingGroup('Library', visibility: ListingVisibility::Public),
                    ], GroupLogo::Reception, capabilities: [
                        'reminders_enabled' => true,
                    ]),
                    // ROMBus is a booking-only Group — scheduling stays off until the
                    // group-booking capability lands (#364, ADR-0021).
                    $this->program('ROMBus', [], GroupLogo::Rombus, ['has_scheduling' => false]),
                    // ROM Travel has no scheduling table in production at all (ADR-0023, facts
                    // for the migration plan), so scheduling stays off and its only presence in
                    // the visitor report is hand-typed extra interactions on the Hours tab (§6).
                    $this->program('ROMTravel', [
                        $this->workingGroup('Admin Committee'),
                        $this->workingGroup('Feasibility Committee'),
                        $this->workingGroup('Support Roles', visibility: ListingVisibility::Public),
                    ], GroupLogo::Romtravel, ['has_scheduling' => false]),
                ]),
                // Special Projects — a real coordinating Group (not a container):
                // it has a page, a roster and leadership like any standing committee,
                // and organizes the cross-program projects beneath it (PRD #289).
                $this->sc('Special Projects', [
                    $this->project('Auschwitz: Exhibition/ Tours'),
                    $this->project('Burton Lim Fieldnotes'),
                    $this->project('DMV Archive Inventory'),
                    $this->project('Lady-Bird Beetle'),
                    $this->project('Osiris Rex Return'),
                    $this->project('Palaeo Field Notes'),
                    $this->project('ROM eBird Records'),
                    $this->project('Transcribe interview tapes'),
                ]),
                // Friends — a container section, structural peer of Governance &
                // Operations / Programs / Special Projects. Not a naming heuristic:
                // Bishop White (FEA) doesn't begin with "Friends of". Associated
                // Friends stays under Governance & Operations — it is a distinct
                // coordinating committee, not this container.
                $this->container('Friends', [
                    $this->sc('Bishop White (FEA)', logo: GroupLogo::BishopWhiteFea),
                    $this->sc('Friends of Global South Asia (FSA)', logo: GroupLogo::FriendsOfGlobalSouthAsiaFsa),
                    $this->sc('Friends of Textiles & Costume', [
                        $this->workingGroup('Adopt-a-Journal'),
                        $this->workingGroup('Donor Friends', visibility: ListingVisibility::Public),
                        $this->workingGroup('Education SubCommittee'),
                        $this->workingGroup('Newsletter SubCommittee'),
                        $this->workingGroup('Programs & Events'),
                    ], logo: GroupLogo::FriendsOfTextilesCostume),
                    $this->sc('Friends of Palaeontology (FOP)', [
                        $this->workingGroup('Vertebrate Palaeontology'),
                    ], logo: GroupLogo::FriendsOfPalaeontologyFop),
                    $this->sc('Friends of Earth & Space (FES)', logo: GroupLogo::FriendsOfEarthSpaceFes),
                ]),
            ],
        ];
    }

    /**
     * A container section node (PRD #289): an organization-scope grouping that
     * has no page, no roster and no capabilities — pure scaffolding that explodes
     * to the members-facing Groups beneath it. Modelled as {@see Kind::Container},
     * the stored, queryable marker the page-gate, rail and launcher slices read
     * from (retiring the demo-only {@see structuralSlugs()} guessing).
     *
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function container(string $name, array $children = []): array
    {
        return ['name' => $name, 'kind' => Kind::Container, 'children' => $children];
    }

    /**
     * A standing-committee node — a real coordinating Group (the org-level section
     * containers are separate, see {@see container()}). `capabilities` overrides
     * specific Kind-derived flags for the rare node whose capability profile differs
     * (e.g. a Group switching on a capability its Kind does not default to).
     *
     * `logo` gives a Friends-of committee its own identity mark on the launcher
     * (PRD #253); most standing committees stay null and fall back.
     * `visibility` overrides the Kind-derived default ({@see defaultVisibilityFor});
     * standing committees are Public by default, so it is rarely passed here.
     *
     * @param  array<int, array<string, mixed>>  $children
     * @param  array<string, bool>  $capabilities
     * @return array<string, mixed>
     */
    private function sc(string $name, array $children = [], array $capabilities = [], ?GroupLogo $logo = null, ?ListingVisibility $visibility = null): array
    {
        return [
            'name' => $name,
            'kind' => Kind::StandingCommittee,
            'children' => $children,
            'capabilities' => $capabilities,
            'logo' => $logo,
            'visibility' => $visibility,
        ];
    }

    /**
     * A program node. Pass a logo to give it its own identity mark on the
     * launcher (PRD #253); most programs stay null and show the generic fallback.
     * `capabilities` overrides specific Kind-derived flags — ROMBus turns scheduling
     * off, since its only shape is group booking, deferred out of the first pass (#364).
     * `hoursMultiplier` sets the walks-to-hours ratio (ADR-0022 §7, ADR-0026 §7); ROMWalks
     * passes 2 and Gallery Interpreters 1.333, every other Group keeps the default 1.
     *
     * @param  array<int, array<string, mixed>>  $children
     * @param  array<string, bool>  $capabilities
     * @return array<string, mixed>
     */
    private function program(string $name, array $children = [], ?GroupLogo $logo = null, array $capabilities = [], float $hoursMultiplier = 1): array
    {
        return ['name' => $name, 'kind' => Kind::Program, 'children' => $children, 'logo' => $logo, 'capabilities' => $capabilities, 'hours_multiplier' => $hoursMultiplier];
    }

    /**
     * A working-group node. Pass an explicit slug to disambiguate names that
     * recur across the tree (e.g. "Training" under two programs); pass
     * `visibility` to hide it (e.g. Gallery Interpreters → Events is Private).
     *
     * @return array<string, mixed>
     */
    private function workingGroup(string $name, ?string $slug = null, ?ListingVisibility $visibility = null): array
    {
        $node = ['name' => $name, 'kind' => Kind::WorkingGroup, 'visibility' => $visibility];

        if ($slug !== null) {
            $node['slug'] = $slug;
        }

        return $node;
    }

    /**
     * A cohort node. `archived` marks a closed exhibition cohort; `stale` marks
     * an active pool whose time-boxed window has lapsed (never closed out).
     *
     * @return array<string, mixed>
     */
    private function cohort(string $name, bool $archived = false, bool $stale = false): array
    {
        return ['name' => $name, 'kind' => Kind::Cohort, 'archived' => $archived, 'stale' => $stale];
    }

    /**
     * A project node.
     *
     * @return array<string, mixed>
     */
    private function project(string $name): array
    {
        return ['name' => $name, 'kind' => Kind::Project];
    }

    /**
     * Recursively create a node and its children, assigning sibling order by
     * position. Returns the created (or pre-existing) Group.
     *
     * @param  array<string, mixed>  $node
     */
    private function build(array $node, ?Group $parent, int $order): Group
    {
        $slug = $node['slug'] ?? Str::slug($node['name']);

        if (isset($this->seenSlugs[$slug])) {
            throw new RuntimeException("Duplicate demo Group slug \"{$slug}\" — disambiguate the curated tree.");
        }
        $this->seenSlugs[$slug] = true;

        $group = $this->group($slug, $this->attributesFor($node, $slug, $parent?->id, $order));

        foreach (array_values($node['children'] ?? []) as $i => $child) {
            $this->build($child, $group, $i);
        }

        return $group;
    }

    /**
     * Build the full attribute set for a node. Capability flags and
     * time-boxing are derived from the node's Kind (matching GroupFactory),
     * with lifecycle/window overrides for archived and stale nodes.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function attributesFor(array $node, string $slug, ?int $parentId, int $order): array
    {
        $kind = $node['kind'];

        $attributes = [
            'parent_id' => $parentId,
            'name' => $node['name'],
            // Real legacy About Us text where the Group had one; otherwise null, so
            // the page shows its empty state rather than invented copy.
            'description' => $node['description'] ?? $this->aboutUs[$slug] ?? null,
            'kind' => $kind,
            // Listing visibility (PRD #268, ADR-0019). The recruiting/scaffold nodes
            // (org root, section containers, programs, projects, cohorts, standing
            // committees) are org-listed Public by Kind; only internal working
            // subgroups fall to the fail-closed `Group` default. A node may still
            // override — Gallery Interpreters → Events is hand-set Private — so
            // staging exercises all three tiers.
            'listing_visibility' => $node['visibility'] ?? $this->defaultVisibilityFor($kind),
            'display_order' => $order,
            'lifecycle_state' => LifecycleState::Active,
            'time_boxed' => false,
            'start_date' => null,
            'end_date' => null,
            // Identity mark on the launcher (PRD #253); null → generic fallback,
            // which is the common case across the demo tree.
            'logo_key' => $node['logo'] ?? null,
            // Walks-to-hours ratio (ADR-0022 §7, ADR-0026 §7): 1 everywhere but the walking
            // tours (each walk is two hours) and Gallery Interpreters (one hour per 45-minute
            // unit, 1.333).
            'hours_multiplier' => $node['hours_multiplier'] ?? 1,
            'takes_donors' => in_array($slug, self::TAKES_DONORS_GROUPS, true),
        ] + $this->capabilitiesFor($kind);

        // Time-boxed Kinds default to an open window (started a while ago, still open).
        if (in_array($kind, [Kind::Project, Kind::Cohort], true)) {
            $attributes['time_boxed'] = true;
            $attributes['start_date'] = now()->subMonths(6)->toDateString();
            $attributes['end_date'] = now()->addMonths(6)->toDateString();
        }

        if ($node['archived'] ?? false) {
            $attributes['lifecycle_state'] = LifecycleState::Archived;
            $attributes['time_boxed'] = true;
            $attributes['start_date'] = now()->subYears(2)->toDateString();
            $attributes['end_date'] = now()->subYear()->toDateString();
        } elseif ($node['stale'] ?? false) {
            // Active-but-stale: never archived, but the window lapsed, so the
            // active-Groups filter still excludes it as a dead pool.
            $attributes['time_boxed'] = true;
            $attributes['start_date'] = now()->subYears(2)->toDateString();
            $attributes['end_date'] = now()->subMonths(6)->toDateString();
        }

        // Per-node capability overrides win over the Kind-derived defaults.
        if (! empty($node['capabilities'])) {
            $attributes = array_merge($attributes, $node['capabilities']);
        }

        return $attributes;
    }

    /**
     * The fail-closed listing visibility a node gets when it doesn't override one
     * (PRD #268, ADR-0019). Internal working subgroups default to `Group` — pruned
     * from outsiders, shown to their parent Group's members. Everything else — the
     * org root, its section containers, programs, projects, cohorts, and standing
     * committees — is `Public`: the recruiting/scaffold tree every Member browses,
     * matching today's org-open behaviour. Nobody is a "member" of the structural
     * containers, so leaving them at `Group` would prune the whole tree away.
     */
    private function defaultVisibilityFor(Kind $kind): ListingVisibility
    {
        return $kind === Kind::WorkingGroup
            ? ListingVisibility::Group
            : ListingVisibility::Public;
    }

    /**
     * Capability flags per Kind, mirroring the per-Kind states in GroupFactory.
     *
     * @return array<string, bool>
     */
    private function capabilitiesFor(Kind $kind): array
    {
        $off = [
            'has_meetings' => false,
            'has_documents' => false,
            'has_scheduling' => false,
            'has_vetting' => false,
        ];

        return match ($kind) {
            Kind::StandingCommittee => ['has_meetings' => true, 'has_documents' => true] + $off,
            Kind::Program => [
                'has_meetings' => true,
                'has_documents' => true,
                'has_scheduling' => true,
            ] + $off,
            Kind::WorkingGroup => ['has_meetings' => true, 'has_documents' => true] + $off,
            Kind::Project => ['has_meetings' => true, 'has_documents' => true] + $off,
            Kind::Cohort => ['has_documents' => true, 'has_scheduling' => true] + $off,
            // A container is pure scaffolding — every capability stays off.
            Kind::Container => $off,
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function group(string $slug, array $attributes): Group
    {
        return Group::firstOrCreate(['slug' => $slug], $attributes);
    }

    /** Not via the factory: factories call fake(), absent from the --no-dev build. */
    private function member(string $email, string $name): Member
    {
        // super_tier is not mass-assignable (#153) and defaults to false in the
        // schema. email_verified_at is likewise non-fillable: forceFill marks the
        // demo member verified once, idempotently. The demo labels arrive as a
        // single "First Last" string; split on the first space into the two columns.
        $member = Member::firstOrCreate(['email' => $email], [
            'first_name' => Str::before($name, ' '),
            'last_name' => Str::after($name, ' '),
            'category' => Category::Active,
            'password' => Hash::make('password'),
        ]);

        if ($member->email_verified_at === null) {
            $member->forceFill(['email_verified_at' => now()])->save();
        }

        return $member;
    }

    /**
     * Ensure a membership exists for the Member in the Group with the given
     * status, carrying the given roles (each attached once). Keyed on the
     * (Group, Member) pair so re-running heals rather than duplicates.
     *
     * @param  list<Role>  $roles
     */
    private function membership(Group $group, Member $member, MembershipStatus $status, array $roles = []): GroupMember
    {
        $membership = GroupMember::firstOrCreate(
            ['group_id' => $group->id, 'member_id' => $member->id],
            ['status' => $status],
        );

        foreach ($roles as $role) {
            $membership->roles()->firstOrCreate(['role' => $role]);
        }

        return $membership;
    }

    /** A membership on an open LOA window (started a month ago, ends a month out). */
    private function loaMembership(Group $group, Member $member): GroupMember
    {
        return GroupMember::firstOrCreate(
            ['group_id' => $group->id, 'member_id' => $member->id],
            [
                'status' => MembershipStatus::Loa,
                'loa_start' => now()->subMonth()->toDateString(),
                'loa_end' => now()->addMonth()->toDateString(),
            ],
        );
    }

    /** Ensure the Group stewards the given org-wide function, without duplicating. */
    private function steward(Group $group, StewardshipFunction $function): GroupStewardship
    {
        return GroupStewardship::firstOrCreate(
            ['group_id' => $group->id, 'function' => $function],
        );
    }
}
