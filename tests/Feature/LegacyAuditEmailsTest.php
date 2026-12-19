<?php

use Tests\Fixtures\LegacyFixture;

/*
 * `legacy:audit-emails` (spec #1114, #1122): what still blocks sign-in among the Legacy sign-in
 * rows (Category_Group C, A, S, N), read live from Legacy without importing anything. Tested through
 * the command on the fixture Legacy schema ({@see LegacyFixture}).
 */

beforeEach(function () {
    LegacyFixture::createTables();
});

it('reads zero on every list when the sign-in rows are clean', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron', 'EMail' => 'ada@example.com']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Ben', 'Last_Name' => 'Ng', 'EMail' => 'ben@example.com', 'Category_Group' => 'A']);

    $this->artisan('legacy:audit-emails')
        ->expectsOutputToContain('Shared by different people: 0')
        ->expectsOutputToContain('Missing: 0')
        ->expectsOutputToContain('Malformed: 0')
        ->expectsOutputToContain('@noemail.com placeholders: 0')
        ->assertSuccessful();
});

it('lists an address shared by sign-in rows with different first names', function () {
    // A household: two Current Members, one address (case and spaces differ).
    LegacyFixture::member(['MemberID' => 20, 'First_Name' => 'Ann', 'Last_Name' => 'Lee', 'EMail' => 'lees@example.com']);
    LegacyFixture::member(['MemberID' => 21, 'First_Name' => 'Bob', 'Last_Name' => 'Lee', 'EMail' => ' Lees@Example.com', 'Category_Group' => 'S']);
    // The same person twice: the import's rules settle it, so the audit leaves it out.
    LegacyFixture::member(['MemberID' => 30, 'First_Name' => 'Cy', 'Last_Name' => 'Ito', 'EMail' => 'cy@example.com']);
    LegacyFixture::member(['MemberID' => 31, 'First_Name' => 'Cy ', 'Last_Name' => 'Ito', 'EMail' => 'cy@example.com', 'Category_Group' => 'A']);

    $this->artisan('legacy:audit-emails')
        ->expectsOutputToContain('Shared by different people: 2')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[20, 'Ann', 'Lee', 'C', 'lees@example.com'], [21, 'Bob', 'Lee', 'S', 'Lees@Example.com']],
        )
        ->assertFailed();
});

it('lists sign-in rows with a missing, malformed or placeholder address', function () {
    LegacyFixture::member(['MemberID' => 40, 'First_Name' => 'Dee', 'Last_Name' => 'Roy', 'EMail' => null]);
    LegacyFixture::member(['MemberID' => 41, 'First_Name' => 'Eve', 'Last_Name' => 'Roy', 'EMail' => '  ', 'Category_Group' => 'A']);
    LegacyFixture::member(['MemberID' => 50, 'First_Name' => 'Fay', 'Last_Name' => 'Wu', 'EMail' => 'fay at example.com']);
    LegacyFixture::member(['MemberID' => 60, 'First_Name' => 'Gus', 'Last_Name' => 'Oh', 'EMail' => 'gus@NoEmail.com']);

    $this->artisan('legacy:audit-emails')
        ->expectsOutputToContain('Shared by different people: 0')
        ->expectsOutputToContain('Missing: 2')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[40, 'Dee', 'Roy', 'C', ''], [41, 'Eve', 'Roy', 'A', '']],
        )
        ->expectsOutputToContain('Malformed: 1')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[50, 'Fay', 'Wu', 'C', 'fay at example.com']],
        )
        ->expectsOutputToContain('@noemail.com placeholders: 1')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[60, 'Gus', 'Oh', 'C', 'gus@NoEmail.com']],
        )
        ->assertFailed();
});

it('never counts past rows as sign-in rows', function () {
    LegacyFixture::member(['MemberID' => 70, 'First_Name' => 'Hal', 'Last_Name' => 'Ma', 'EMail' => 'ma@example.com']);
    // Another person's Retired, Ex and Deceased rows on the same address, and their own gaps.
    foreach (['R' => 72, 'X' => 73, 'D' => 74] as $group => $id) {
        LegacyFixture::member(['MemberID' => $id, 'First_Name' => 'Ivy', 'Last_Name' => 'Ma', 'EMail' => 'ma@example.com', 'Category_Group' => $group]);
        LegacyFixture::member(['MemberID' => $id + 10, 'First_Name' => 'Jo', 'EMail' => null, 'Category_Group' => $group]);
        LegacyFixture::member(['MemberID' => $id + 20, 'First_Name' => 'Kim', 'EMail' => 'not an email', 'Category_Group' => $group]);
        LegacyFixture::member(['MemberID' => $id + 30, 'First_Name' => 'Lu', 'EMail' => 'lu@noemail.com', 'Category_Group' => $group]);
    }

    $this->artisan('legacy:audit-emails')
        ->expectsOutputToContain('Shared by different people: 0')
        ->expectsOutputToContain('Missing: 0')
        ->expectsOutputToContain('Malformed: 0')
        ->expectsOutputToContain('@noemail.com placeholders: 0')
        ->assertSuccessful();
});

it('holds Non-member rows to the sign-in rules', function () {
    // A Donor who shares a Current Member's address: different people, so Records must settle it.
    LegacyFixture::member(['MemberID' => 80, 'First_Name' => 'Max', 'Last_Name' => 'Oh', 'EMail' => 'oh@example.com']);
    LegacyFixture::member(['MemberID' => 81, 'First_Name' => 'Nia', 'Last_Name' => 'Oh', 'EMail' => 'oh@example.com', 'Category_Group' => 'N']);
    // The same person as Member and Donor: the import's rules settle it.
    LegacyFixture::member(['MemberID' => 82, 'First_Name' => 'Pat', 'Last_Name' => 'Su', 'EMail' => 'su@example.com']);
    LegacyFixture::member(['MemberID' => 83, 'First_Name' => 'Pat', 'Last_Name' => 'Su', 'EMail' => 'su@example.com', 'Category_Group' => 'N']);
    // Non-member rows with no address, a broken one and a placeholder.
    LegacyFixture::member(['MemberID' => 90, 'First_Name' => 'Quin', 'Last_Name' => 'Ra', 'EMail' => null, 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 91, 'First_Name' => 'Rae', 'Last_Name' => 'Ra', 'EMail' => 'rae at example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 92, 'First_Name' => 'Sol', 'Last_Name' => 'Ra', 'EMail' => 'sol@noemail.com', 'Category_Group' => 'N']);

    $this->artisan('legacy:audit-emails')
        ->expectsOutputToContain('Shared by different people: 2')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[80, 'Max', 'Oh', 'C', 'oh@example.com'], [81, 'Nia', 'Oh', 'N', 'oh@example.com']],
        )
        ->expectsOutputToContain('Missing: 1')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[90, 'Quin', 'Ra', 'N', '']],
        )
        ->expectsOutputToContain('Malformed: 1')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[91, 'Rae', 'Ra', 'N', 'rae at example.com']],
        )
        ->expectsOutputToContain('@noemail.com placeholders: 1')
        ->expectsTable(
            ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
            [[92, 'Sol', 'Ra', 'N', 'sol@noemail.com']],
        )
        ->assertFailed();
});
