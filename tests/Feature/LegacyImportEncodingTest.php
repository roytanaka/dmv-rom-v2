<?php

use App\Models\Group;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * The Legacy import's text conversion (spec #1114, #1121), against real stored bytes: one small
 * latin1 MariaDB fixture that holds text the way Legacy does. SQLite has no latin1, so this file
 * runs on MariaDB only: in CI, and locally when the tests run against MariaDB. It is skipped
 * otherwise.
 *
 * Legacy's tables are latin1 and the Legacy app writes to them over a latin1 connection. Three
 * shapes come out of that, and each must import as the text a Member typed:
 *  - UTF-8 bytes in a latin1 column (most rows: the app's pages are UTF-8);
 *  - real cp1252 bytes in a latin1 column (older rows and the windows-1252 pages), where the
 *    curly quotes and dashes sit in the 80 to 9F range;
 *  - a column declared utf8 inside the latin1 table, which the server double-encodes.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mariadb') {
        $this->markTestSkipped('Needs MariaDB: SQLite has no latin1.');
    }

    // The `legacy` connection as production has it (latin1, `dmv_` prefix), on this test database.
    config(['database.connections.legacy' => [
        'charset' => 'latin1',
        'collation' => 'latin1_swedish_ci',
        'prefix' => 'dmv_',
        'strict' => false,
    ] + DB::connection()->getConfig()]);
    DB::purge('legacy');

    LegacyFixture::dropGroupTables();
    LegacyFixture::createGroupTables();
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'mariadb') {
        LegacyFixture::dropGroupTables();
    }
});

it('imports Legacy text as the UTF-8 a Member typed, curly quotes, dashes and accents included', function () {
    LegacyFixture::committee(['ID' => 1, 'symbol' => 'Members', 'Name' => 'DMV']);
    LegacyFixture::committee(['ID' => 4, 'symbol' => 'gdr', 'Name' => 'GDR', 'LongName' => 'Guides du ROM – l’été “français”']);
    LegacyFixture::committee(['ID' => 2, 'symbol' => 'docent', 'Name' => 'Docents', 'LongName' => "Docents \x96 l\x92\xE9t\xE9 \x93fran\xE7ais\x94"]);
    LegacyFixture::subCommittee(['ID' => 56, 'committee' => 'gdr', 'Name' => 'Trésors du “Désert” – l’expo']);

    // The fixture holds what Legacy holds: "’" as the raw bytes E2 80 99 in the latin1 column,
    // as the one cp1252 byte 92, and "é" double-encoded (C3 83 C2 A9) in the utf8 column.
    $hex = fn (string $table, string $column, int $id) => LegacyFixture::table($table)->where('ID', $id)->selectRaw("HEX({$column}) AS hex")->value('hex');
    expect($hex('Committee', 'LongName', 4))->toContain('6CE28099C3A974C3A9')
        ->and($hex('Committee', 'LongName', 2))->toContain('6C92E974E9')
        ->and($hex('subCommittee', 'Name', 56))->toStartWith('5472C383C2A9736F7273');

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Group::where('slug', 'guides-du-rom')->value('name'))->toBe('Guides du ROM – l’été “français”')
        ->and(Group::where('slug', 'docents')->value('name'))->toBe('Docents – l’été “français”')
        ->and(Group::where('slug', 'like', 'guides-du-rom-tresors%')->value('name'))->toBe('Trésors du “Désert” – l’expo');
});
