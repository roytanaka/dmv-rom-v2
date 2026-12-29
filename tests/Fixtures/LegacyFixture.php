<?php

namespace Tests\Fixtures;

use App\Legacy\Importers\GroupImporter;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Scheduling\BookingsTables;
use Tests\Fixtures\Scheduling\DocentsTables;
use Tests\Fixtures\Scheduling\GalleryInterpretersTables;
use Tests\Fixtures\Scheduling\GdrTables;
use Tests\Fixtures\Scheduling\ReceptionTables;
use Tests\Fixtures\Scheduling\VisitorGuidesTables;
use Tests\Fixtures\Scheduling\WayfindersTables;

/**
 * The fixture Legacy schema (spec #1114): small copies of the Legacy tables on the `legacy`
 * connection, which phpunit.xml points at an in-memory SQLite database. Each test boots a new
 * app and so a new, empty Legacy database: call {@see createTables()} from beforeEach, then seed
 * the rows the test needs.
 *
 * Column names, types and defaults copy the Legacy `SHOW CREATE TABLE`. The connection's `dmv_`
 * prefix applies, so `Committee` here is `dmv_Committee` on disk, as in Legacy. The charset
 * lines only matter on MariaDB (the encoding test); SQLite ignores them.
 *
 * A new importer adds its tables here: a `create<Area>Tables()` method called from
 * {@see createTables()}, the table names in {@see TABLES}, and a row helper per table.
 */
final class LegacyFixture
{
    /** Every fixture table, for {@see dropTables()}. */
    private const TABLES = [
        'Committee', 'subCommittee', 'Members', 'MembersCategoryHistory', 'MembersBoardPositions',
        'MembersCategoryFees', 'MembersServiceAwards', 'MembersSkills', 'MembersSkillsCategory',
        'InfoCategory', 'InfoSubject', 'InfoSheet',
        'docentCategory', 'docentsection', 'docenttour', 'docentFactsheet', 'walkerWalk', 'walkerFactsheet',
        'giCategory', 'gdrCategory', 'gdrGalleryTheme', 'gdrArtefact',
        'outreachCategory', 'outreachSubject', 'outreachGalleryTheme', 'famisPresentation',
        ...self::RECORDS_TABLES,
        'donations',
    ];

    /** The Records office tables (#1126). */
    private const RECORDS_TABLES = ['Applicants', 'ApplicantsControl', 'MembersRenewalControl', 'MembersQueries', 'log'];

    /**
     * The scheduling tables, one class per Group (#1129). Each has `TABLES` and `create()`, and
     * its own row helpers. A new Group's scheduling importer adds its class here.
     */
    private const SCHEDULING = [
        VisitorGuidesTables::class,
        DocentsTables::class,
        GdrTables::class,
        ReceptionTables::class,
        WayfindersTables::class,
        GalleryInterpretersTables::class,
        BookingsTables::class,
    ];

    /**
     * Create every Legacy table the import reads, empty. A run reads them all, so a test of one
     * area still needs the others to exist.
     */
    public static function createTables(): void
    {
        self::createGroupTables();
        self::createDocumentTables();
        self::createMemberTables();
        self::createMembershipTables();
        self::createObjectTables();
        self::createRecordsTables();
        self::createHoursTables();
        self::createNewsAndInvitationTables();
        self::createFlashMessageTables();

        foreach (self::SCHEDULING as $group) {
            $group::create();
        }
    }

    /** Drop the fixture tables. Only MariaDB needs it: SQLite's tables die with the test. */
    public static function dropTables(): void
    {
        $scheduling = array_merge(...array_map(fn (string $group) => $group::TABLES, self::SCHEDULING));

        foreach ([...self::TABLES, ...self::membershipTables(), ...self::OBJECT_TABLES, ...self::HOURS_TABLES, ...self::NEWS_AND_INVITATION_TABLES, ...self::FLASH_MESSAGE_TABLES, ...$scheduling] as $table) {
            Schema::connection('legacy')->dropIfExists($table);
        }
    }

    /** A query on one Legacy table, to change or delete fixture rows between two runs. */
    public static function table(string $table): Builder
    {
        return DB::connection('legacy')->table($table);
    }

    /** `Committee` and `subCommittee`: the Groups importer's source. */
    private static function createGroupTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('Committee', function (Blueprint $table) {
            $table->charset('latin1');
            $table->collation('latin1_swedish_ci');
            $table->integer('ID', true);
            $table->string('symbol', 10);
            $table->string('Name', 64);
            $table->string('LongName', 64);
            $table->integer('DisplayOrder');
            $table->mediumText('aboutUs');
            $table->integer('aboutUsContactID')->default(0);
            $table->tinyInteger('Active')->default(1);
            $table->tinyInteger('HasSchedule')->default(1);
            $table->string('jsVersion', 100)->nullable();
            $table->string('defaultMenu', 32)->default('whoswho');
            $table->string('visitorTable', 16)->nullable();
        });

        // Legacy declares Name and Description utf8 inside a latin1 table.
        $schema->create('subCommittee', function (Blueprint $table) {
            $table->charset('latin1');
            $table->collation('latin1_swedish_ci');
            $table->integer('ID', true);
            $table->string('committee', 20);
            $table->string('Name', 255)->charset('utf8mb3');
            $table->string('Description', 255)->charset('utf8mb3')->nullable()->default(' ');
            $table->mediumText('aboutUs');
            $table->integer('aboutUsContactID')->default(0);
            $table->boolean('Active')->default(true);
        });
    }

    /**
     * The document libraries (#1127): the general library (`InfoCategory` Topics, `InfoSubject`
     * Sub-topics, `InfoSheet` files and links), Docents' Data Sheets (`docentCategory` →
     * `docentsection` → `docenttour` → `docentFactsheet`) and ROMWalks' (`walkerWalk`, with its
     * script and map → `walkerFactsheet`). The other Groups' own tables (#1245): Gallery
     * Interpreters' (`giCategory` → `giGalleryTheme` → `giArtefact`, the last two made with the
     * Objects tables), Guides du ROM's (`gdrCategory` → `gdrGalleryTheme` → `gdrArtefact`),
     * ROMForYou's (`outreachCategory` → `outreachSubject` → `outreachGalleryTheme`, which holds
     * its two files) and Les Amis Francophiles' `famisPresentation`.
     */
    private static function createDocumentTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('InfoCategory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 20);
            $table->string('Name', 255)->nullable();
            $table->boolean('Active')->default(true);
            $table->integer('subCommitteeID')->default(0);
            $table->tinyInteger('isPrivate')->default(0);
        });

        $schema->create('InfoSubject', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 20);
            $table->string('Name', 255);
            $table->integer('CategoryID')->default(1);
            $table->boolean('Active')->default(true);
            $table->integer('subCommitteeID')->default(0);
        });

        $schema->create('InfoSheet', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 20);
            $table->string('Name', 255)->nullable();
            $table->char('Filename', 255)->nullable();
            $table->integer('CategoryID')->default(0);
            $table->integer('SubjectID')->nullable();
            $table->timestamp('Update')->useCurrent();
            $table->string('Comment', 255)->nullable();
            $table->boolean('Active')->default(true);
            $table->integer('subCommitteeID')->default(0);
            $table->tinyInteger('Original')->default(0);
            $table->tinyInteger('isURL')->default(0);
            $table->integer('MemberID')->default(0);
        });

        $schema->create('docentCategory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('TourCategory', 255)->nullable();
        });

        $schema->create('docentsection', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('SectionName', 255)->nullable();
            $table->integer('CategoryID')->default(0);
            $table->date('StartDate')->nullable();
            $table->date('EndDate')->nullable();
            $table->integer('SectionHeadID')->default(0);
            $table->boolean('Active')->default(true);
        });

        $schema->create('docenttour', function (Blueprint $table) {
            $table->charset('latin1');
            $table->char('Name', 255)->nullable();
            $table->integer('SectionID')->nullable();
            $table->integer('ID', true);
            $table->integer('ChoiceTour')->default(0);
            $table->tinyInteger('PublicTour')->default(1);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('docentFactsheet', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255)->nullable();
            $table->string('Filename', 255)->nullable();
            $table->integer('TourID')->nullable();
            $table->tinyInteger('IsScript')->default(0);
            $table->timestamp('Update')->nullable()->useCurrent();
            $table->string('Comment', 255)->nullable();
            $table->tinyInteger('Required')->default(0);
            $table->tinyInteger('Highlights')->default(0);
            $table->tinyInteger('Original')->default(0);
        });

        $schema->create('walkerWalk', function (Blueprint $table) {
            $table->charset('latin1');
            $table->char('Name', 255)->nullable();
            $table->integer('CategoryID')->nullable();
            $table->integer('ID', true);
            $table->tinyInteger('Active')->default(1);
            $table->integer('CoordinatorID')->default(0);
            $table->mediumText('Description')->default('');
            $table->string('ScriptFilename', 255)->default('');
            $table->string('MapFilename', 255)->default('');
            $table->longText('RouteSummary')->default('');
        });

        $schema->create('walkerFactsheet', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255)->nullable();
            $table->string('Filename', 255)->nullable();
            $table->integer('WalkID')->nullable();
            $table->timestamp('Update')->useCurrent();
            $table->mediumText('Comment')->nullable();
            $table->tinyInteger('sequenceID')->default(0);
        });

        $schema->create('giCategory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('TourCategory', 255)->nullable();
        });

        // Legacy declares the names of the categories and galleries latin1 inside a utf8 table.
        $schema->create('gdrCategory', function (Blueprint $table) {
            $table->charset('utf8mb3');
            $table->collation('utf8mb3_general_ci');
            $table->integer('ID', true);
            $table->string('TourCategory', 255)->charset('latin1')->nullable();
        });

        $schema->create('gdrGalleryTheme', function (Blueprint $table) {
            $table->charset('utf8mb3');
            $table->collation('utf8mb3_general_ci');
            $table->integer('ID', true);
            $table->string('Name', 255)->charset('latin1');
            $table->string('Floor', 15)->charset('latin1')->default('1');
            $table->integer('CategoryID')->default(1);
            $table->boolean('Active')->default(true);
        });

        $schema->create('gdrArtefact', function (Blueprint $table) {
            $table->charset('utf8mb3');
            $table->collation('utf8mb3_general_ci');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->string('Filename', 255);
            $table->string('Comment', 255)->default('');
            $table->timestamp('Update')->useCurrent();
            $table->integer('GalleryID');
            $table->tinyInteger('Original')->default(0);
        });

        $schema->create('outreachCategory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Name', 50)->nullable();
            $table->tinyInteger('Active')->default(1);
            $table->tinyInteger('forTourUse')->default(0);
        });

        $schema->create('outreachSubject', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->integer('CategoryID')->default(1);
            $table->boolean('Active')->default(true);
        });

        $schema->create('outreachGalleryTheme', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->integer('SubjectID')->default(0);
            $table->integer('CategoryID')->default(1);
            $table->string('Powerpoint', 255)->nullable();
            $table->string('Script', 255)->nullable();
            $table->boolean('Active')->default(true);
            $table->tinyInteger('showPDF')->default(0);
            $table->string('PDFSlides', 255)->nullable();
            $table->string('PDFText', 255)->nullable();
        });

        $schema->create('famisPresentation', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Description', 50)->default('');
            $table->dateTime('_When');
            $table->char('Presenter', 50)->default('');
            $table->char('Researcher', 255)->nullable();
            $table->tinyInteger('ShowHide')->default(1);
            $table->string('Reports1URL', 255)->nullable();
            $table->string('Reports1Name', 30)->default('Reports');

            foreach (range(2, 6) as $n) {
                $table->string("Reports{$n}URL", 255)->default('');
                $table->string("Reports{$n}Name", 255)->default("Report {$n}");
            }

            $table->string('Education', 255)->charset('utf8mb3')->default('');
        });
    }

    /**
     * `Members`: one row per person and per Legacy record, Donors and past Members included.
     * `Category_Group` is C (Current), A (Admin), S (Security), N (Donor), R, X or D. With it, the
     * tables that hang off a Member (Category history, board positions) and the reference lists
     * the import only compares with v2's (fee categories, Service awards, skills).
     *
     * Legacy declares many of these columns NOT NULL with no default and relies on its permissive
     * SQL mode. Here they default to '', so a test inserts only the columns it is about.
     */
    private static function createMemberTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('Members', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('MemberID', true);
            $table->char('First_Name', 64)->nullable();
            $table->char('Last_Name', 64)->nullable();
            $table->char('Street', 255)->nullable();
            $table->char('City', 64)->nullable();
            $table->char('Prov_State', 10)->nullable()->default('ON');
            $table->char('Postal_Zip_Code', 10)->nullable();
            $table->char('Country', 15)->nullable()->default('Canada');
            $table->char('Primary_Phone', 50)->default('');
            $table->char('Alternate_Phone', 24)->nullable();
            $table->char('Bus_Phone', 50)->nullable();
            $table->char('EMail', 50)->nullable();
            $table->string('PWD', 30)->default('');
            $table->char('Museum_ID', 32)->default('');
            $table->char('Expiry_Date', 24)->default('');
            $table->char('Category', 32)->nullable();
            $table->char('Category_Group', 1)->default('C');
            $table->decimal('Amount_Paid', 20, 2)->nullable();
            $table->char('Fees_Year', 4)->default('');
            $table->char('Mentor', 30)->nullable();
            $table->char('Entry_Year', 10)->nullable();
            $table->char('Service_Awards', 255)->nullable();
            $table->char('Last_Award', 24)->nullable();
            $table->char('Next_Svc_Award', 10)->nullable();
            $table->char('Other_Awards', 255)->nullable();
            $table->mediumText('Education')->nullable();
            $table->mediumText('Current_Paid_Experience')->nullable();
            $table->mediumText('Current_Volunteer_Experience')->nullable();
            $table->mediumText('Past_Paid_Experience')->default('');
            $table->mediumText('Past_Volunteer_Experience')->default('');
            $table->char('Skills_Code', 255)->default('');
            $table->char('First_Language', 63)->nullable();
            $table->char('Other_Languages_Spoken', 255)->nullable();
            $table->string('Emergency_Contact', 255)->default('');
            $table->string('Emergency_Contact_Number', 255)->default('');
            $table->string('Fees_Category', 64)->nullable();
            $table->char('Email_1st_Magnitude', 4)->default('Yes');
            $table->mediumText('Comments')->default('');
            $table->timestamp('Last_Update')->useCurrent();
            $table->char('Status_Date', 10)->default('');
            $table->char('Full_Name', 64)->default('');
            $table->char('CodeOfConduct_Year', 4)->default('');
            $table->char('Renewal_Year', 4)->default('');
            $table->string('Renewal_Status', 16)->default('');
            $table->mediumText('Renewal_Committees')->default('');
            $table->mediumText('Renewal_Other')->default('');
            $table->mediumText('RecordForm_Committees')->default('');
            $table->mediumText('RecordForm_Other')->default('');
            $table->char('PhotoFilename', 255)->nullable();
            $table->tinyInteger('PhotoPublic')->default(0);
        });

        $schema->create('MembersCategoryHistory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('MemberID');
            $table->string('CategoryCode', 25);
            $table->date('YYYYMMDD')->default('2013-07-01');
        });

        $schema->create('MembersBoardPositions', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('PositionID', true);
            $table->integer('MemberID')->nullable();
            $table->char('Position', 100)->nullable();
            $table->char('Years', 50)->nullable();
        });

        $schema->create('MembersCategoryFees', function (Blueprint $table) {
            $table->integer('ID', true);
            $table->string('Code', 12);
            $table->string('Name', 24);
            $table->string('Extra', 36);
            $table->integer('Fee');
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('MembersServiceAwards', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Code', 10);
            $table->string('Name', 50);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('MembersSkills', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('CategoryCode', 10);
            $table->string('Code', 10);
            $table->string('Name', 255)->charset('utf8mb3');
            $table->string('Description', 255)->charset('utf8mb3')->default('');
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('MembersSkillsCategory', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Code', 10);
            $table->string('Name', 50);
            $table->tinyInteger('Active')->default(1);
        });
    }

    /**
     * The Records office tables (#1126): Applicants, the applicant code, the renewal settings,
     * the Saved queries and the sign-in log. Only the columns the import reads, plus the NOT NULL
     * ones, which default to '' here.
     */
    private static function createRecordsTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('Applicants', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->char('Status', 32)->default('New');
            $table->string('Why_if_Incomplete', 100)->nullable();
            $table->string('Placement', 64)->nullable();
            $table->char('Mentor', 30)->nullable();
            $table->char('Museum_ID', 12)->default('');
            $table->char('Expiry_Date', 24)->default('');
            $table->char('First_Name', 64)->nullable();
            $table->char('Last_Name', 64)->nullable();
            $table->char('Street', 255)->nullable();
            $table->char('City', 64)->nullable();
            $table->char('Prov_State', 10)->nullable();
            $table->char('Postal_Zip_Code', 10)->nullable();
            $table->char('Country', 15)->default('Canada');
            $table->char('EMail', 50)->nullable();
            $table->char('Primary_Phone', 50)->nullable();
            $table->char('Alternate_Phone', 24)->nullable();
            $table->char('Bus_Phone', 50)->nullable();
            $table->char('Emergency_Contact', 255)->nullable();
            $table->string('Emergency_Contact_Number', 255)->default('');
            $table->mediumText('Past_Paid_Experience')->default('');
            $table->mediumText('Past_Volunteer_Experience')->default('');
            $table->char('First_Language', 63)->nullable();
            $table->char('Other_Languages_Spoken', 255)->nullable();
            $table->mediumText('Education')->nullable();
            $table->mediumText('Comments')->default('');
            $table->timestamp('Last_Update')->useCurrent();
            $table->char('Status_Date', 10)->default('');
            $table->integer('MemberID')->default(0);
            $table->integer('MentorID')->default(0);
            $table->char('Entry_Year', 10)->nullable();
            $table->date('Add_Date')->nullable();
        });

        $schema->create('ApplicantsControl', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->tinyInteger('publish')->default(0);
            $table->char('promocode', 10)->default('');
            $table->date('Expiry_Date')->nullable();
        });

        $schema->create('MembersRenewalControl', function (Blueprint $table) {
            $table->integer('ID', true);
            $table->tinyInteger('Show_Renewal_(1/0)')->default(0);
            $table->integer('Year_Starting_In')->default(0);
            $table->text('Active_Sent_(Y-M-D)')->default('');
            $table->mediumText('Active_Message_1')->default('');
            $table->mediumText('Active_Message_2')->default('');
            $table->string('Sustaining_Sent', 10)->default('');
            $table->mediumText('Sustaining_Message_1')->default('');
            $table->mediumText('Sustaining_Message_2')->default('');
            $table->string('Sustaining_Renewal_File_Name', 128)->default('');
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('MembersQueries', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255)->default('');
            $table->mediumText('selectFields')->default('');
            $table->string('fromTables', 255)->default('dmv_Members');
            $table->mediumText('whereClause')->default('');
            $table->mediumText('whereClauseParts')->default('');
            $table->string('orderBy', 255)->nullable();
        });

        $schema->create('log', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 32)->default('Members');
            $table->integer('userID');
            $table->string('user', 150)->default('');
            $table->timestamp('signin')->useCurrent();
            $table->string('UserAgent', 255)->nullable();
            $table->string('ipAddress', 255)->nullable();
            $table->tinyInteger('newVersion')->default(0);
        });
    }

    /**
     * Insert one `Applicants` row and return its ID. A row is a New applicant added today unless
     * it says otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    public static function applicant(array $row): int
    {
        return self::insert('Applicants', $row + ['Add_Date' => '2026-12-01', 'Status_Date' => '2026-12-01']);
    }

    /**
     * Insert one `MembersQueries` row and return its ID, sorted by last name unless it says
     * otherwise. `whereClauseParts` is Legacy's stored form: `^table.field^op^value`, joined by
     * `~AND` or `~OR`, a LIKE value wrapped in `!`.
     *
     * @param  array<string, mixed>  $row
     */
    public static function savedQuery(array $row): int
    {
        return self::insert('MembersQueries', $row + [
            'Name' => 'A query',
            'selectFields' => 'dmv_Members.First_Name,dmv_Members.Last_Name',
            'orderBy' => 'Last_Name',
        ]);
    }

    /**
     * Insert one `log` row (a sign-in) and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function signIn(int $memberId, string $at, array $row = []): int
    {
        return self::insert('log', $row + ['userID' => $memberId, 'user' => 'someone@example.com', 'signin' => $at]);
    }

    /**
     * Insert one row into a Legacy table and return its ID. For the tables with no helper of
     * their own: the columns given, and the table's defaults for the rest.
     *
     * @param  array<string, mixed>  $row
     */
    public static function insert(string $table, array $row): int
    {
        return self::table($table)->insertGetId($row, 'ID');
    }

    /**
     * Put a file in the Legacy upload tree, at the path a document row names (relative to
     * Legacy's web root, `res/<committee>/docs/...`). The tree is `legacy.files_path`, which
     * the test points at a scratch directory.
     */
    public static function file(string $path, string $contents): void
    {
        $full = rtrim((string) config('legacy.files_path'), '/').'/'.ltrim($path, '/');

        if (! is_dir(dirname($full))) {
            mkdir(dirname($full), 0777, true);
        }

        file_put_contents($full, $contents);
    }

    /**
     * Insert one `Members` row and return its MemberID. A row is an Active Member unless it says
     * otherwise: Legacy's column has no default, and no Legacy row is without a Category.
     *
     * @param  array<string, mixed>  $row
     */
    public static function member(array $row): int
    {
        return self::table('Members')->insertGetId($row + ['Category' => 'Active'], 'MemberID');
    }

    /**
     * Insert one `MembersCategoryHistory` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function categoryHistory(array $row): int
    {
        return self::table('MembersCategoryHistory')->insertGetId($row, 'ID');
    }

    /**
     * Insert one `MembersBoardPositions` row and return its PositionID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function boardPosition(array $row): int
    {
        return self::table('MembersBoardPositions')->insertGetId($row, 'PositionID');
    }

    /**
     * Insert one `MembersSkills` row, and its `MembersSkillsCategory` row when it is new.
     */
    public static function skill(string $code, string $name, string $category = 'Communications'): void
    {
        $categoryCode = strtoupper(substr($category, 0, 4));

        if (! self::table('MembersSkillsCategory')->where('Code', $categoryCode)->exists()) {
            self::table('MembersSkillsCategory')->insert(['Code' => $categoryCode, 'Name' => $category]);
        }

        self::table('MembersSkills')->insert(['CategoryCode' => $categoryCode, 'Code' => $code, 'Name' => $name]);
    }

    /**
     * Legacy's fee categories, Service awards and skills, as the 16 December 2026 dump has them.
     * They equal the lists v2's migrations load, so a run reports no difference.
     */
    public static function seedReferenceLists(): void
    {
        $board = 'with DMV Board approval';

        self::table('MembersCategoryFees')->insert([
            ['ID' => 1, 'Code' => 'Active', 'Name' => 'Active', 'Extra' => '', 'Fee' => 25, 'Active' => 1],
            ['ID' => 3, 'Code' => 'Active-SR', 'Name' => 'Active Senior 65+', 'Extra' => '', 'Fee' => 25, 'Active' => 1],
            ['ID' => 5, 'Code' => 'Active-ST', 'Name' => 'Active Student', 'Extra' => '', 'Fee' => 20, 'Active' => 1],
            ['ID' => 2, 'Code' => 'Sust', 'Name' => 'Sustaining', 'Extra' => $board, 'Fee' => 25, 'Active' => 1],
            ['ID' => 4, 'Code' => 'Sust-SR', 'Name' => 'Sustaining Senior 65+', 'Extra' => $board, 'Fee' => 25, 'Active' => 1],
            ['ID' => 6, 'Code' => 'LOA', 'Name' => 'Leave of Absence', 'Extra' => $board, 'Fee' => 0, 'Active' => 1],
            ['ID' => 7, 'Code' => 'Hon', 'Name' => 'Honorary', 'Extra' => $board, 'Fee' => 0, 'Active' => 0],
        ]);

        self::table('MembersServiceAwards')->insert(array_map(
            fn (int $years) => ['Code' => "{$years} yr", 'Name' => "{$years} years", 'Active' => 1],
            range(5, 60, 5),
        ));

        foreach (self::SKILLS as $category => [$categoryName, $skills]) {
            self::table('MembersSkillsCategory')->insert(['Code' => $category, 'Name' => $categoryName]);

            foreach ($skills as $code => $name) {
                self::table('MembersSkills')->insert(['CategoryCode' => $category, 'Code' => $code, 'Name' => $name]);
            }
        }

        self::table('MembersSkillsCategory')->insert(['Code' => 'PLAN', 'Name' => 'Planning', 'Active' => 0]);
        self::table('MembersSkills')->insert([
            ['CategoryCode' => 'LDR', 'Code' => 'EXEC', 'Name' => 'Interested in joining the executive of a DMV team', 'Active' => 1],
            ['CategoryCode' => 'BUSINESS', 'Code' => 'CONS', 'Name' => 'Consulting', 'Active' => 0],
        ]);
    }

    /**
     * Legacy's active skill categories in ID order, each with its active skills.
     *
     * @var array<string, array{0: string, 1: array<string, string>}>
     */
    private const SKILLS = [
        'COMM' => ['Communications', ['TREF' => 'Translate EN > FR', 'PRPP' => 'Presentation Preparation', 'PBSP' => 'Public Speaking', 'WRED' => 'Writing and Editing', 'COPY' => 'Copywriting']],
        'BUSINESS' => ['Business Skills', ['FIBD' => 'Finance and Budget Mgmt', 'ANAT' => 'Analysis of process or data ']],
        'HRMGMT' => ['Human Resource Management', ['RCRT' => 'Recruitment', 'HRSC' => 'Human Resources Professional', 'TRNG' => 'Teaching and Training', 'CHNG' => 'Change Management']],
        'CRM' => ['Customer Relations', ['PBRL' => 'Internal Collaboration', 'CSCM' => 'Customer Service, DEI (Diversity, Equity and Inclusion)']],
        'ORGZ' => ['Organizational Skills', ['SCHD' => 'Scheduling', 'PRJM' => 'Project Management', 'TIME' => 'Time Management']],
        'PROFSS' => ['Professional Skills', ['FLVD' => 'Film, Video and Photography', 'GOVN' => 'Governance', 'ARTG' => 'Art and Graphics', 'LIBR' => 'Librarian or Archivist', 'RSCH' => "Research\t"]],
        'DIGITAL' => ['Digital Knowledge', ['EXCL' => 'Spreadsheets', 'PWPT' => 'Slideshows', 'SOCL' => 'Social Media ', 'WBPR' => 'Web Programming ', 'WDPR' => 'Word Processing', 'DPUB' => 'Desktop Publishing']],
        'LDR' => ['Leadership Skills', ['COCH' => 'Coaching', 'PRBS' => 'Problem Solving', 'STRT' => 'Strategic Thinking and Planning']],
    ];

    /**
     * Insert one `Committee` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function committee(array $row): int
    {
        $row += ['Name' => $row['symbol'], 'DisplayOrder' => 0, 'aboutUs' => ''];
        $row += ['LongName' => $row['Name']];

        return self::table('Committee')->insertGetId($row, 'ID');
    }

    /**
     * Insert one `subCommittee` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function subCommittee(array $row): int
    {
        return self::table('subCommittee')->insertGetId($row + ['aboutUs' => ''], 'ID');
    }

    /**
     * A small copy of the real org: every Legacy committee, with its real ID and symbol, and
     * eleven sub-committees. It imports as 35 Groups (21 committees, 3 sections, 11
     * sub-groups), so one deletion stays under the 5% brake and two trip it. With it, the
     * reference lists as Legacy has them, so a run over this org is clean.
     */
    public static function seedOrg(): void
    {
        self::seedReferenceLists();

        $committees = [
            [1, 'Members', 'DMV', 'DMV', 4, 1, 0],
            [2, 'docent', 'Docents', 'Docents', 8, 1, 1],
            [3, 'gi', 'Gallery Interpreters', 'Gallery Interpreters', 16, 1, 1],
            [4, 'gdr', 'Guides du ROM', 'Guides du ROM', 10, 1, 1],
            [5, 'outreach', 'ROMForYou', 'ROMForYou', 20, 1, 1],
            [6, 'vg', 'Visitor Guides', 'Visitor Guides', 28, 1, 1],
            [7, 'walker', 'ROMWalks', 'ROMWalks', 44, 1, 1],
            [8, 'special', 'Visitor Wayfinders', 'Visitor Wayfinders', 30, 1, 1],
            [9, 'hot', 'Hands-on Tours', 'Hands-on Tours', 13, 1, 1],
            [10, 'reception', 'Reception', 'Reception', 32, 1, 1],
            [11, 'romtravel', 'ROMTravel', 'ROMTravel', 40, 1, 0],
            [13, 'rombus', 'ROMBus', 'ROMBus', 34, 1, 1],
            [14, 'bw', 'Bishop White: FEA', 'Bishop White Committee: Friends of East Asia', 48, 1, 0],
            [15, 'fcc', 'Friends of CC', 'Friends of the Canadian Collections', 56, 0, 1],
            [17, 'ftc', 'Friends of TC', 'Friends of Textiles & Costume', 52, 1, 0],
            [19, 'fop', 'Friends of Palaeo', 'Friends of Palaeontology', 60, 1, 1],
            [23, 'bio', 'Biodiversity', 'Biodiversity', 5, -1, 0],
            [24, 'invitation', 'Invitations', 'Invitations', 99, 1, 0],
            [26, 'fes', 'Friends of Earth & Space', 'Friends of Earth and Space', 62, 1, 1],
            [27, 'fsa', 'Friends of Global South Asia', 'Friends of Global South Asia', 50, 1, 1],
            [28, 'project', 'Special Projects', 'Special Projects', 46, 1, 0],
            [29, 'home', 'Home', 'Home', 0, 0, 0],
            [30, 'root', '', '', 0, 0, 0],
            [31, 'famis', 'Les Amis Francophiles', 'Les Amis Francophiles', 11, 1, 0],
        ];

        foreach ($committees as [$id, $symbol, $name, $longName, $order, $active, $hasSchedule]) {
            self::committee([
                'ID' => $id,
                'symbol' => $symbol,
                'Name' => $name,
                'LongName' => $longName,
                'DisplayOrder' => $order,
                'Active' => $active,
                'HasSchedule' => $hasSchedule,
            ]);
        }

        self::table('Committee')->where('symbol', 'reception')
            ->update(['aboutUs' => "Purpose: to support the users of the DMV Centre.\n"]);

        $subCommittees = [
            [6, 'walker', 'Education ', 1],
            [7, 'walker', 'Training', 1],
            [23, 'Members', 'Awards', 1],
            [30, 'Members', 'Records', 1],
            [56, 'gdr', 'Exposition temporaire Trésors Royaume du Désert', 0],
            [59, 'project', 'Palaeo Field Notes', 1],
            [63, 'Members', 'Executive', 1],
            [81, 'gi', 'Events', 1],
            [83, 'Members', 'Executive', 0],
            [102, 'hot', 'Vetting', 1],
            [103, 'hot', 'Training', 0],
        ];

        foreach ($subCommittees as [$id, $committee, $name, $active]) {
            self::subCommittee(['ID' => $id, 'committee' => $committee, 'Name' => $name, 'Active' => $active]);
        }
    }

    /**
     * Each committee's roster table `<symbol>` (#1124) and the role bits it has, as Legacy has
     * them. Every roster shares the membership columns ({@see createMembershipTables()}).
     *
     * @var array<string, list<string>>
     */
    private const ROSTERS = [
        'bw' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'docent' => ['Scheduler', 'GroupTour', 'Statistician', 'Treasurer', 'Education', 'Chair', 'isPrimary', 'Secretary', 'Vetting', 'ShortNotice', 'GenInfo'],
        'famis' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'fcc' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'fes' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'fop' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'fsa' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'ftc' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'gdr' => ['GroupTour', 'Chair', 'isPrimary', 'Scheduler', 'Evaluation', 'Secretary', 'Statistician', 'Treasurer', 'GenInfo'],
        'gi' => ['Trainer', 'Chair', 'isPrimary', 'Scheduler', 'Statistician', 'Treasurer', 'Secretary', 'GenInfo'],
        'hot' => ['Chair', 'Secretary', 'Statistician', 'GenInfo'],
        'invitation' => ['Chair', 'isPrimary', 'Secretary', 'Scheduler', 'Statistician', 'GenInfo'],
        'outreach' => ['Scheduler', 'GroupTour', 'Statistician', 'Treasurer', 'Education', 'Chair', 'isPrimary', 'Secretary', 'Vetting', 'GenInfo', 'Scripts', 'Objects', 'Images', 'ShortNotice'],
        'project' => ['Chair', 'Secretary', 'Statistician', 'GenInfo', 'Leader'],
        'reception' => ['Scheduler', 'Statistician', 'Chair', 'Secretary', 'GenInfo'],
        'rombus' => ['Scheduler', 'Statistician', 'Chair', 'Secretary', 'Treasurer', 'GenInfo'],
        'romtravel' => ['Scheduler', 'Statistician', 'Chair', 'Secretary', 'GenInfo'],
        'special' => ['Chair', 'isPrimary', 'Statistician', 'Treasurer', 'Secretary', 'Scheduler', 'GenInfo'],
        'vg' => ['Scheduler', 'Statistician', 'Chair', 'isPrimary', 'Secretary', 'GenInfo'],
        'walker' => ['Scheduler', 'GroupTour', 'Statistician', 'Treasurer', 'Education', 'Chair', 'isPrimary', 'Secretary', 'Vetting', 'Librarian', 'ShortNotice', 'GenInfo'],
    ];

    /** The column of `<symbol>Exec` that holds the roster row's ID, where it is not `commID`. */
    private const EXEC_LINKS = [
        'docent' => 'DocentID', 'gi' => 'GIID', 'gdr' => 'GDRID', 'outreach' => 'ORMemberID',
        'vg' => 'VgID', 'walker' => 'WalkerID', 'rombus' => 'RombusID',
    ];

    /** @return list<string> the membership tables (#1124), for {@see dropTables()} */
    private static function membershipTables(): array
    {
        $tables = ['subCommitteeMember', 'MembersExec'];

        foreach (array_keys(self::ROSTERS) as $symbol) {
            $tables[] = $symbol;
            $tables[] = "{$symbol}Exec";
        }

        return $tables;
    }

    /**
     * The memberships (#1124): a roster table per committee with its `<symbol>Exec` positions,
     * the DMV's `MembersExec`, and `subCommitteeMember`.
     */
    private static function createMembershipTables(): void
    {
        $schema = Schema::connection('legacy');

        foreach (self::ROSTERS as $symbol => $bits) {
            $schema->create($symbol, function (Blueprint $table) use ($symbol, $bits) {
                $table->charset('latin1');
                $table->integer('ID', true);
                $table->integer('MemberID')->default(0);
                $table->string('FullName', 50)->nullable();
                $table->integer('StatusID')->default(1);
                $table->string('Status', 25)->nullable()->default('Full');
                $table->tinyInteger('Active')->default(1);
                $table->string('Comments', 255)->nullable();
                $table->date('LOA')->nullable();
                $table->date('LOAend')->nullable();

                foreach ($bits as $bit) {
                    $table->tinyInteger($bit)->default(0);
                }

                // The Friends Groups' last donation (#1214); Les Amis also keeps its amount.
                if (in_array($symbol, GroupImporter::TAKES_DONORS, true)) {
                    $table->date('DonationDate')->nullable();
                }

                if ($symbol === 'famis') {
                    $table->double('DonationAmount')->default(0);
                }
            });

            $schema->create("{$symbol}Exec", function (Blueprint $table) use ($symbol) {
                $table->charset('latin1');
                $table->integer('ID', true);
                $table->string('Position', 50)->nullable();
                $table->integer(self::EXEC_LINKS[$symbol] ?? 'commID')->nullable();
                $table->integer('DisplayOrder')->default(20);
            });
        }

        $schema->create('MembersExec', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Position', 255)->nullable();
            $table->integer('MembersID')->nullable();
            $table->integer('DisplayOrder')->default(20);
        });

        // Les Amis' history of gifts (#1214).
        $schema->create('donations', function (Blueprint $table) {
            $table->integer('ID', true);
            $table->integer('MemberID');
            $table->string('committee', 20);
            $table->date('DonationDate');
            $table->integer('DonationAmount');
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('subCommitteeMember', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('subCommitteeID');
            $table->integer('MemberID');
            $table->string('Position', 255)->default('');
            $table->tinyInteger('isChair')->default(0);
            $table->date('DateStart')->default('2020-01-01');
            $table->date('DateEnd')->nullable()->default('2099-12-31');
            $table->tinyInteger('Active')->default(1);
            $table->integer('Secretary')->default(0);
            $table->integer('StatusID')->default(1);
            $table->string('Status', 32)->default('Active');
            $table->date('LOA')->nullable();
            $table->date('LOAend')->nullable();
        });
    }

    /**
     * Insert one row into a committee's roster table (`docent`, `gdr`, ...) and return its ID.
     * A row is a Full member unless it says otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    public static function roster(string $symbol, array $row): int
    {
        return self::table($symbol)->insertGetId($row + ['StatusID' => 1, 'Status' => 'Full', 'Active' => 1], 'ID');
    }

    /**
     * Insert one `donations` row (a Les Amis gift, #1214) and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function donation(array $row): int
    {
        return self::table('donations')->insertGetId($row + ['committee' => 'famis', 'DonationAmount' => 35, 'Active' => 1], 'ID');
    }

    /** Insert one `<symbol>Exec` position on a roster row and return its ID. */
    public static function exec(string $symbol, int $rosterId, string $position, int $displayOrder = 20): int
    {
        return self::table("{$symbol}Exec")->insertGetId([
            'Position' => $position,
            self::EXEC_LINKS[$symbol] ?? 'commID' => $rosterId,
            'DisplayOrder' => $displayOrder,
        ], 'ID');
    }

    /**
     * Insert one `subCommitteeMember` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function subCommitteeMember(array $row): int
    {
        return self::table('subCommitteeMember')->insertGetId($row + ['StatusID' => 1, 'Status' => 'Full'], 'ID');
    }

    /** The GI Objects and Favourites tables (#1063), for {@see dropTables()}. */
    private const OBJECT_TABLES = ['giArtefact', 'giGalleryTheme', 'giFavourite', 'giFavouriteLikes'];

    /** GI's catalogue `giArtefact`, its galleries, and the Favourites and their likes (#1063). */
    private static function createObjectTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('giArtefact', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->string('Filename', 255)->default('');
            $table->string('Comment', 255)->default('');
            $table->timestamp('Update')->useCurrent();
            $table->integer('GalleryID')->default(0);
            $table->tinyInteger('hasObject')->default(1);
            $table->tinyInteger('Original')->default(0);
        });

        $schema->create('giGalleryTheme', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->string('Floor', 15)->default('1');
            $table->integer('CategoryID')->default(1);
            $table->tinyInteger('Active')->default(1);
            $table->string('FullName', 255)->nullable();
        });

        $schema->create('giFavourite', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('GIID');
            $table->integer('GalleryID')->default(0);
            $table->integer('ObjectID');
            $table->integer('Likes')->default(1);
            $table->string('WhyLike', 255)->default('');
            $table->timestamp('Update')->useCurrent();
        });

        // No key of its own, as in Legacy: a like is the pair, and Legacy holds the same pair twice.
        $schema->create('giFavouriteLikes', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('GIID');
            $table->integer('FavouriteID');
        });
    }

    /**
     * Insert one `giArtefact` row and return its ID. A row is an Object (`hasObject` 1) unless it
     * says otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    public static function artefact(array $row): int
    {
        return self::insert('giArtefact', $row);
    }

    /**
     * Insert one `giFavourite` row and return its ID. `GIID` is the poster's `gi` roster row ID,
     * not a MemberID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function favourite(array $row): int
    {
        return self::insert('giFavourite', $row);
    }

    /** Insert one `giFavouriteLikes` row: the `gi` roster row ID of the liker, and the Favourite. */
    public static function favouriteLike(int $giId, int $favouriteId): void
    {
        self::table('giFavouriteLikes')->insert(['GIID' => $giId, 'FavouriteID' => $favouriteId]);
    }

    /** The hours and meetings tables (#1125), for {@see dropTables()}. */
    private const HOURS_TABLES = ['MemberActivity', 'Meeting'];

    /** Hours (`MemberActivity`, ADR-0022) and `Meeting` (#1125). */
    private static function createHoursTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('MemberActivity', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('committee', 12);
            $table->integer('subCommitteeID')->default(0);
            $table->integer('MemberID')->default(0);
            $table->string('YYYYMM', 8)->nullable();
            $table->integer('MeetingID')->default(0);
            $table->integer('Total_Scheduled')->default(0);
            $table->integer('Extra_Hours')->default(0);
            $table->integer('Total_Hours')->default(0);
            $table->integer('Visitors')->default(0);
            $table->integer('Interactions')->default(0);
        });

        // Legacy declares Description and Education utf8 inside a latin1 table. The
        // Zoom-password column is left out: the import does not read it. The file columns
        // hold paths in Legacy's upload tree (#1127's document import copies them).
        $schema->create('Meeting', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Description', 255)->charset('utf8mb3')->default('');
            $table->dateTime('_When')->nullable();
            $table->tinyInteger('isVideo')->default(0);
            $table->string('ZoomHostID', 255)->default('');
            $table->string('Location', 255)->default('');
            $table->string('AgendaURL', 255)->nullable();
            $table->string('MinutesURL', 255)->nullable();
            $table->tinyInteger('ShowHide')->default(1);
            $table->integer('SectionID')->default(-1);
            foreach (range(1, 6) as $n) {
                $table->string("Reports{$n}URL", 255)->nullable();
                $table->string("Reports{$n}Name", 255)->default($n === 1 ? 'Report' : "Report {$n}");
            }
            $table->string('committee', 20);
            $table->string('Education', 255)->charset('utf8mb3')->default('');
        });
    }

    /**
     * Insert one `MemberActivity` row (a Member's hours in a month) and return its ID. Legacy's
     * trigger keeps Total_Hours the sum of the two parts; so does this helper.
     *
     * @param  array<string, mixed>  $row
     */
    public static function activity(array $row): int
    {
        $row += ['subCommitteeID' => 0, 'MeetingID' => 0, 'Total_Scheduled' => 0, 'Extra_Hours' => 0];
        $row += ['Total_Hours' => $row['Total_Scheduled'] + $row['Extra_Hours']];

        return self::table('MemberActivity')->insertGetId($row, 'ID');
    }

    /**
     * Insert one `Meeting` row and return its ID. A meeting of the whole committee
     * (`SectionID` -1), shown, unless the row says otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    public static function meeting(array $row): int
    {
        return self::table('Meeting')->insertGetId($row + ['Description' => 'Meeting', '_When' => '2025-05-06 10:00:00'], 'ID');
    }

    /** The News and Invitation tables (#1128), for {@see dropTables()}. */
    private const NEWS_AND_INVITATION_TABLES = ['News', 'invitationEvents', 'invitationGuestList', 'invitationSchedule'];

    /** `News`, and the Invitations with their guest lists and replies (#1128). */
    private static function createNewsAndInvitationTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('News', function (Blueprint $table) {
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->integer('ID', true);
            $table->string('Source', 24)->default('DMV');
            $table->string('Headline', 255);
            $table->string('createdby', 50)->default('');
            $table->longText('Message');
            $table->string('LinkText', 50)->default('');
            $table->string('Link', 255)->default('');
            $table->tinyInteger('isURL')->default(1);
            $table->string('LinkText2', 255)->default('');
            $table->string('Link2', 255)->default('');
            $table->tinyInteger('isURL2')->default(1);
            $table->date('Dated');
            $table->date('Expiry')->default('2020-01-01');
            $table->char('ehour', 2)->default('');
            $table->char('eminutes', 2)->default('00');
            $table->string('eURL', 180)->default('');
            $table->integer('Readings')->default(0);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('invitationEvents', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->string('Name', 255);
            $table->date('startdate');
            $table->time('starttime')->default('12:00:00');
            $table->time('endtime')->default('14:00:00');
            $table->tinyInteger('visible')->default(0);
            $table->tinyInteger('reminder')->default(1);
            $table->mediumText('comments');
            $table->string('event1', 255)->default('');
            $table->string('event2', 255)->default('');
            $table->integer('MaxInvitees')->default(0);
            $table->integer('overflow')->default(0);
            $table->string('committee', 30)->default('');
            $table->integer('CreatorID');
            $table->integer('Active')->default(1);
        });

        $schema->create('invitationGuestList', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('EventID')->default(0);
            $table->integer('MemberID')->default(0);
        });

        $schema->create('invitationSchedule', function (Blueprint $table) {
            $table->charset('latin1');
            $table->integer('ID', true);
            $table->integer('EventID');
            $table->integer('MemberID')->default(0);
            $table->tinyInteger('eventok')->default(0);
            $table->tinyInteger('event1ok')->default(0);
            $table->tinyInteger('event2ok')->default(0);
            $table->integer('Active')->default(1);
        });
    }

    /**
     * Insert one `News` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function news(array $row): int
    {
        return self::table('News')->insertGetId($row + ['Headline' => 'News', 'Message' => '<div>Text</div>', 'Dated' => '2024-05-01'], 'ID');
    }

    /**
     * Insert one `invitationEvents` row and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function invitation(array $row): int
    {
        return self::table('invitationEvents')->insertGetId($row + ['Name' => 'Holiday lunch', 'comments' => ''], 'ID');
    }

    /** Put a Member on an Invitation's guest list. */
    public static function invite(int $eventId, int $memberId): void
    {
        self::table('invitationGuestList')->insert(['EventID' => $eventId, 'MemberID' => $memberId]);
    }

    /**
     * Insert one `invitationSchedule` row (a reply) and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function reply(int $eventId, int $memberId, array $row = []): int
    {
        return self::table('invitationSchedule')->insertGetId(['EventID' => $eventId, 'MemberID' => $memberId] + $row, 'ID');
    }

    /** The Flash Message tables (#1136), for {@see dropTables()}. */
    private const FLASH_MESSAGE_TABLES = ['MembersAlert', 'MembersAlertToMember'];

    /** `MembersAlert` (Flash Messages) and `MembersAlertToMember` (each Member's OK count) (#1136). */
    private static function createFlashMessageTables(): void
    {
        $schema = Schema::connection('legacy');

        $schema->create('MembersAlert', function (Blueprint $table) {
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->integer('ID', true);
            $table->string('committee', 20);
            $table->mediumText('Message');
            $table->date('Expiry_Date');
            $table->smallInteger('OKsRequired')->default(1);
            $table->timestamp('createdat')->useCurrent();
            $table->string('createdby', 50);
            $table->tinyInteger('Active')->default(1);
        });

        $schema->create('MembersAlertToMember', function (Blueprint $table) {
            $table->integer('ID', true);
            $table->integer('AlertID');
            $table->integer('MemberID');
            $table->smallInteger('Readings')->default(1);
            $table->timestamp('LastReadAt')->useCurrent();
        });
    }

    /**
     * Insert one `MembersAlert` row, to all Members and showing for years unless the row says
     * otherwise, and return its ID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function flashMessage(array $row = []): int
    {
        return self::table('MembersAlert')->insertGetId($row + ['committee' => 'Members', 'Message' => 'Text', 'Expiry_Date' => '2099-12-31', 'createdby' => ''], 'ID');
    }

    /** Record how many times a Member pressed OK on a Flash Message. */
    public static function flashReadings(int $alertId, int $memberId, int $readings): void
    {
        self::table('MembersAlertToMember')->insert(['AlertID' => $alertId, 'MemberID' => $memberId, 'Readings' => $readings]);
    }
}
