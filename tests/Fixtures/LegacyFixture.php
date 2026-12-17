<?php

namespace Tests\Fixtures;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
    private const TABLES = ['Committee', 'subCommittee', 'Members'];

    /**
     * Create every Legacy table the import reads, empty. A run reads them all, so a test of one
     * area still needs the others to exist.
     */
    public static function createTables(): void
    {
        self::createGroupTables();
        self::createMemberTables();
    }

    /** Drop the fixture tables. Only MariaDB needs it: SQLite's tables die with the test. */
    public static function dropTables(): void
    {
        foreach (self::TABLES as $table) {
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
     * `Members`: one row per person and per Legacy record, Donors and past Members included.
     * `Category_Group` is C (Current), A (Admin), S (Security), N (Donor), R, X or D.
     */
    private static function createMemberTables(): void
    {
        Schema::connection('legacy')->create('Members', function (Blueprint $table) {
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
            $table->char('Fees_Year', 4)->default('');
            $table->char('Entry_Year', 10)->nullable();
            $table->char('Full_Name', 64)->default('');
            $table->char('PhotoFilename', 255)->nullable();
            $table->tinyInteger('PhotoPublic')->default(0);
        });
    }

    /**
     * Insert one `Members` row and return its MemberID.
     *
     * @param  array<string, mixed>  $row
     */
    public static function member(array $row): int
    {
        return self::table('Members')->insertGetId($row, 'MemberID');
    }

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
     * eleven sub-committees. It imports as 36 Groups (22 committees, 3 sections, 11
     * sub-groups), so one deletion stays under the 5% brake and two trip it.
     */
    public static function seedOrg(): void
    {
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
}
