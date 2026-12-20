<?php

use App\Models\Donation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * Donations in the nightly Legacy import (spec #1205, #1214, ADR-0038 §16), tested through
 * `legacy:import` on the fixture Legacy schema ({@see LegacyFixture}). Each Friends Group roster
 * row's `DonationDate` and each Les Amis `donations` row become Donations on the membership.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The membership's Donations, oldest first, as [date, amount] pairs. */
function donationsIn(string $symbol, string $lastName): array
{
    $groupId = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
        ->where('source', 'Committee')->where('source_key', (string) LegacyFixture::table('Committee')->where('symbol', $symbol)->value('ID'))
        ->value('model_id');

    $membership = GroupMember::where('group_id', $groupId)
        ->where('member_id', Member::where('last_name', $lastName)->sole()->id)
        ->sole();

    return Donation::where('group_member_id', $membership->id)->orderBy('date')->orderBy('id')->get()
        ->map(fn (Donation $donation) => [$donation->date->toDateString(), $donation->amount])
        ->all();
}

function donationRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/** @return list<string> the latest run's warnings about Donations */
function donationWarnings(): array
{
    return array_values(array_column(
        array_filter(donationRun()->problemsOf('warning'), fn (array $problem) => $problem['area'] === 'donations'),
        'message',
    ));
}

it('imports a Friends Group row\'s DonationDate as a Donation with no amount', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::roster('ftc', ['MemberID' => 10, 'DonationDate' => '2025-11-04']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(donationsIn('ftc', 'Byron'))->toBe([['2025-11-04', null]])
        ->and(donationRun()->counts['donations'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(donationsIn('ftc', 'Byron'))->toBe([['2025-11-04', null]])
        ->and(donationRun()->counts['donations'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('skips a NULL or zero DonationDate', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('bw', ['MemberID' => 10]);
    LegacyFixture::roster('bw', ['MemberID' => 11, 'DonationDate' => '0000-00-00']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Donation::count())->toBe(0)
        ->and(donationWarnings())->toBe([]);
});

it('imports a DonationDate with no day as the first of its month, with no month as January 1', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('bw', ['MemberID' => 10, 'DonationDate' => '2021-00-00']);
    LegacyFixture::roster('bw', ['MemberID' => 11, 'DonationDate' => '2023-06-00']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(donationsIn('bw', 'Byron'))->toBe([['2021-01-01', null]])
        ->and(donationsIn('bw', 'Hopper'))->toBe([['2023-06-01', null]])
        ->and(donationWarnings())->toBe([]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(donationRun()->counts['donations'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('skips and counts a donation whose membership v2 does not have', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    // A roster row for a Member Legacy deleted: no membership.
    LegacyFixture::roster('ftc', ['MemberID' => 99, 'DonationDate' => '2025-11-04']);
    // Ada gave to Les Amis without a Les Amis or GDR row.
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '2025-10-14']);
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '2026-10-27']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Donation::count())->toBe(0)
        ->and(donationWarnings())->toBe([
            '2 donations rows point at a membership v2 does not have (MemberIDs 10): not imported.',
            '1 ftc row points at a membership v2 does not have (MemberIDs 99): not imported.',
        ]);
});

it('imports Les Amis\' gifts with their amounts, a roster date of the same gift kept once', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('famis', ['MemberID' => 10, 'StatusID' => 9, 'Status' => 'Donor', 'DonationDate' => '2026-10-28', 'DonationAmount' => 50]);
    // Hopper's last gift, a year only in both places: kept once, on January 1.
    LegacyFixture::roster('famis', ['MemberID' => 11, 'StatusID' => 9, 'Status' => 'Donor', 'DonationDate' => '2022-00-00', 'DonationAmount' => 20]);
    LegacyFixture::donation(['MemberID' => 11, 'DonationDate' => '2022-00-00', 'DonationAmount' => 20]);
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '2024-11-12', 'DonationAmount' => 35]);
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '2021-00-00', 'DonationAmount' => 35]);
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '0000-00-00', 'DonationAmount' => 0]);
    LegacyFixture::donation(['MemberID' => 10, 'DonationDate' => '2026-10-28', 'DonationAmount' => 50]);
    // Grace is a GDR member: Les Amis follows GDR, so she has a Les Amis membership. No amount is 0.
    LegacyFixture::roster('gdr', ['MemberID' => 11]);
    LegacyFixture::donation(['MemberID' => 11, 'DonationDate' => '2025-01-14', 'DonationAmount' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(donationsIn('famis', 'Byron'))->toBe([['2021-01-01', '35.00'], ['2024-11-12', '35.00'], ['2026-10-28', '50.00']])
        ->and(donationsIn('famis', 'Hopper'))->toBe([['2022-01-01', '20.00'], ['2025-01-14', null]])
        ->and(donationWarnings())->toBe([]);

    // A run straight after gives the same rows.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(donationsIn('famis', 'Byron'))->toBe([['2021-01-01', '35.00'], ['2024-11-12', '35.00'], ['2026-10-28', '50.00']])
        ->and(donationsIn('famis', 'Hopper'))->toBe([['2022-01-01', '20.00'], ['2025-01-14', null]])
        ->and(donationRun()->counts['donations'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5]);
});

it('rewrites Donations from Legacy on every run', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    $ada = LegacyFixture::roster('fop', ['MemberID' => 10, 'DonationDate' => '2024-05-01']);
    LegacyFixture::roster('fop', ['MemberID' => 11, 'DonationDate' => '2024-06-01']);

    $this->artisan('legacy:import')->assertSuccessful();

    // Ada gave again in Legacy, and a Donation was made in v2 on Grace's membership.
    LegacyFixture::table('fop')->where('ID', $ada)->update(['DonationDate' => '2025-05-01']);
    $grace = Donation::whereDate('date', '2024-06-01')->sole();
    Donation::create(['group_member_id' => $grace->group_member_id, 'date' => '2025-01-01', 'amount' => '10.00']);

    // One deletion in three trips the brake of a fixture this small.
    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    // The roster holds the last gift only, so Ada's Donation moves to the new date.
    expect(donationsIn('fop', 'Byron'))->toBe([['2025-05-01', null]])
        ->and(donationsIn('fop', 'Hopper'))->toBe([['2024-06-01', null]])
        ->and(donationRun()->counts['donations'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 1]);
});
