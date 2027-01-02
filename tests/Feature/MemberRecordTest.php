<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Group;
use App\Models\GroupMemberRole;
use App\Models\GroupStewardship;
use App\Models\HoursRecord;
use App\Models\Member;
use App\Support\Renewal\RenewalPlacements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Member record (#917, ADR-0038 §2, §3, §13): the Records office's page for one Member. A
 * member admin edits every field but Category; Notes are an append-only log; the Records-only
 * fields reach the Member and member administration, never a peer.
 */

function recordMemberAdmin(): Member
{
    $records = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::MemberAdmin)->create(['group_id' => $records->id]);
    $admin = Member::factory()->create(['first_name' => 'Rita', 'last_name' => 'Records']);
    $records->memberships()->create(['member_id' => $admin->id, 'status' => MembershipStatus::Full]);

    return $admin;
}

/** A record for one Member on one Group in one month, at the no-meeting grain. */
function recordHours(Member $member, Group $group, string $yearMonth, int $scheduled, int $extra): void
{
    HoursRecord::factory()->create([
        'member_id' => $member->id,
        'group_id' => $group->id,
        'year_month' => $yearMonth,
        'meeting_id' => HoursRecord::NO_MEETING,
        'scheduled_hours' => $scheduled,
        'extra_hours' => $extra,
        'total_hours' => $scheduled + $extra,
    ]);
}

/** A full save of the record: the required names, plus whatever the case is about. */
function recordPayload(Member $member, array $overrides = []): array
{
    return [
        'first_name' => $member->first_name,
        'last_name' => $member->last_name,
        'email' => $member->email,
        ...$overrides,
    ];
}

it('seeds the fee categories and the service awards', function () {
    expect(DB::table('fee_categories')->pluck('active', 'code')->all())->toBe([
        'Active' => 1, 'Active-SR' => 1, 'Active-ST' => 1, 'Sust' => 1, 'Sust-SR' => 1, 'LOA' => 1, 'Hon' => 0,
    ])->and((float) DB::table('fee_categories')->where('code', 'Active-ST')->value('amount'))->toBe(20.0)
        ->and(DB::table('service_awards')->orderBy('years')->pluck('years')->all())->toBe(range(5, 60, 5))
        ->and(DB::table('service_awards')->where('years', 15)->value('code'))->toBe('15 yr');
});

it('lets several Members go without an email', function () {
    Member::factory()->count(2)->create(['email' => null]);

    expect(Member::whereNull('email')->count())->toBe(2);
});

it('silences a Member who has no email', function () {
    $member = Member::factory()->create(['email' => null]);

    expect($member->fresh()->no_email)->toBeTrue();
});

it('opens the record to a member admin, at both language addresses', function () {
    $admin = recordMemberAdmin();
    $member = Member::factory()->create();

    $this->actingAs($admin)
        ->get("/officer/members/records/{$member->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('officer/members/Record')
            ->where('member.id', $member->id)
            ->has('feeCategories', 6)
            ->has('serviceAwards', 12));

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->get("/fr/officier/membres/dossiers/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('officer/members/Record')->where('locale', 'fr'));
    });
});

it('keeps an inactive fee category on offer for the Member who holds it', function () {
    $member = Member::factory()->create();
    $member->forceFill(['fee_category' => 'Hon'])->save();

    $this->actingAs(recordMemberAdmin())
        ->get("/officer/members/records/{$member->id}")
        ->assertInertia(fn (Assert $page) => $page->has('feeCategories', 7));
});

it('shows the record the Member\'s Memberships and roles', function () {
    $member = Member::factory()->create();
    $group = Group::factory()->create(['name' => 'Docents']);
    $membership = $group->memberships()->create(['member_id' => $member->id, 'status' => MembershipStatus::Full]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Secretary]);

    $this->actingAs(recordMemberAdmin())
        ->get("/officer/members/records/{$member->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('member.groups.0.name', 'Docents')
            ->where('member.groups.0.roles', [Role::Secretary->value]));
});

it('opens the record to the super-tier and refuses a plain Member', function () {
    $member = Member::factory()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get("/officer/members/records/{$member->id}")
        ->assertOk();

    $this->actingAs(Member::factory()->create())
        ->get("/officer/members/records/{$member->id}")
        ->assertForbidden();
});

it('refuses a Member their own record', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)->get("/officer/members/records/{$member->id}")->assertForbidden();
    $this->actingAs($member)->patch("/members/{$member->id}/record", recordPayload($member))->assertForbidden();
});

it('lets a member admin update every kept field', function () {
    $member = Member::factory()->create();

    $fields = [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'phone' => '416-555-0100',
        'alternate_phone' => '416-555-0101',
        'business_phone' => '416-555-0102',
        'address_street' => '100 Queens Park',
        'address_city' => 'Toronto',
        'address_province' => 'ON',
        'address_postal_code' => 'M5S 2C6',
        'address_country' => 'Canada',
        'membership_number' => 'R12345',
        'membership_lifetime' => false,
        'amount_paid' => '25.00',
        'paid_through_year' => 2027,
        'fee_category' => 'Active-SR',
        'entry_year' => 2012,
        'service_awards' => ['5 yr', '10 yr'],
        'last_award_year' => 2022,
        'next_award_year' => 2027,
        'other_awards' => 'Volunteer of the year',
        'emergency_contact' => 'Charles Babbage',
        'emergency_contact_number' => '416-555-0199',
        'newsletter_opt_in' => true,
        'code_of_conduct_year' => 2026,
        'renewal_year' => 2026,
        'renewal_status' => 'Active',
        'mentor_name' => 'Grace Hopper',
        'volunteer_experience' => 'Hospital guide',
        'past_experience' => 'Mathematician',
        'education' => 'Private tutors',
    ];

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", [...$fields, 'membership_expiry' => '2027-03-31'])
        ->assertSessionHasNoErrors();

    $fresh = $member->fresh();

    expect($fresh->only(array_keys($fields)))->toBe($fields)
        ->and($fresh->membership_expiry->toDateString())->toBe('2027-03-31');
});

it('never moves the Category or the status date through the record', function () {
    $member = Member::factory()->create();
    $member->forceFill(['status_date' => '2020-01-01'])->save();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, [
            'category' => Category::Resigned->value,
            'status_date' => '2026-01-01',
        ]))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->category)->toBe(Category::Active)
        ->and($member->fresh()->status_date->toDateString())->toBe('2020-01-01');
});

it('lets a member admin blank an email, which silences the Member', function () {
    $member = Member::factory()->create();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, ['email' => '']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->email)->toBeNull()
        ->and($member->fresh()->no_email)->toBeTrue();
});

it('refuses an email another Member holds, and clears verification on a change', function () {
    $member = Member::factory()->create();
    $other = Member::factory()->create();
    $admin = recordMemberAdmin();

    $this->actingAs($admin)
        ->patch("/members/{$member->id}/record", recordPayload($member, ['email' => $other->email]))
        ->assertSessionHasErrors('email');

    $this->actingAs($admin)
        ->patch("/members/{$member->id}/record", recordPayload($member, ['email' => 'new@example.com']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->email_verified_at)->toBeNull();
});

it('refuses a fee category or a service award that is not on the list', function () {
    $member = Member::factory()->create();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, [
            'fee_category' => 'Nope',
            'service_awards' => ['7 yr'],
        ]))
        ->assertSessionHasErrors(['fee_category', 'service_awards.0']);
});

it('prepends a dated, signed note and leaves earlier lines alone', function () {
    Carbon::setTestNow('2026-11-03 12:00:00');
    $member = Member::factory()->create();
    $member->forceFill(['notes' => "2024-05-01:Moved to Ottawa\r\nOlder line"])->save();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, ['new_note' => 'Called about the card']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->notes)->toBe("2026-11-03 Rita Records: Called about the card\n2024-05-01:Moved to Ottawa\r\nOlder line");
});

it('dates a note on the museum\'s clock', function () {
    Carbon::setTestNow('2026-11-04 02:00:00');
    $member = Member::factory()->create();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, ['new_note' => 'Late call']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->notes)->toBe('2026-11-03 Rita Records: Late call');
});

it('leaves the Notes as they are on a save with no new text, and refuses a rewrite', function () {
    $member = Member::factory()->create();
    $member->forceFill(['notes' => 'Original'])->save();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, ['new_note' => '', 'notes' => 'Rewritten']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->notes)->toBe('Original');
});

it('records and shows who last updated the record', function () {
    Carbon::setTestNow('2026-11-03 12:00:00');
    $admin = recordMemberAdmin();
    $member = Member::factory()->create();

    $this->actingAs($admin)
        ->get("/officer/members/records/{$member->id}")
        ->assertInertia(fn (Assert $page) => $page->where('lastUpdated', null));

    $this->actingAs($admin)
        ->patch("/members/{$member->id}/record", recordPayload($member, ['phone' => '416-555-0100']))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->updated_by)->toBe($admin->id);

    $this->actingAs($admin)
        ->get("/officer/members/records/{$member->id}")
        ->assertInertia(fn (Assert $page) => $page->where('lastUpdated', ['name' => 'Rita Records', 'date' => '2026-11-03']));
});

it('forgets the author when the author is deleted', function () {
    $author = Member::factory()->create();
    $member = Member::factory()->create();
    $member->forceFill(['updated_by' => $author->id, 'created_by' => $author->id])->save();

    $author->delete();

    expect($member->fresh()->updated_by)->toBeNull()
        ->and($member->fresh()->created_by)->toBeNull();
});

describe('field visibility', function () {
    beforeEach(function () {
        $this->member = Member::factory()->create();
        $this->member->forceFill([
            'membership_number' => 'R12345',
            'notes' => 'Private line',
            'paid_through_year' => 2026,
            'emergency_contact' => 'Charles Babbage',
            'service_awards' => ['5 yr'],
        ])->save();
    });

    it('sends the Records fields to the Member and member administration', function (string $viewer) {
        $actor = match ($viewer) {
            'self' => $this->member,
            'admin' => recordMemberAdmin(),
            'super' => Member::factory()->superTier()->create(),
        };

        $this->actingAs($actor)
            ->get("/members/{$this->member->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('member.membership_number', 'R12345')
                ->where('member.notes', 'Private line')
                ->where('member.service_awards', ['5 yr'])
                ->where('member.paid_through_year', 2026));
    })->with(['self', 'admin', 'super']);

    it('never sends them to a peer, even a Group officer', function () {
        $group = Group::factory()->create();
        $group->memberships()->create(['member_id' => $this->member->id, 'status' => MembershipStatus::Full]);
        $chair = Member::factory()->create();
        $membership = $group->memberships()->create(['member_id' => $chair->id, 'status' => MembershipStatus::Full]);
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Chair]);

        $this->actingAs($chair)
            ->get("/members/{$this->member->id}")
            ->assertInertia(function (Assert $page) {
                foreach (Member::RECORDS_FIELDS as $field) {
                    $page->missing("member.{$field}");
                }
            });
    });

    it('keeps them out of the shared payload and any serialized Member', function () {
        expect($this->member->fresh()->toArray())->not->toHaveKeys(Member::RECORDS_FIELDS);

        $this->actingAs($this->member->fresh())
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->missing('auth.user.notes')->missing('auth.user.membership_number'));
    });
});

describe('account settings', function () {
    it('shows the Member their paid-through year, ROM expiry and last award', function () {
        $member = Member::factory()->create();
        $member->forceFill([
            'paid_through_year' => 2026,
            'membership_expiry' => '2027-03-31',
            'last_award_year' => 2020,
        ])->save();

        $this->actingAs($member)
            ->get('/settings/profile')
            ->assertInertia(fn (Assert $page) => $page->where('membership', [
                'paid_through_year' => 2026,
                'membership_expiry' => '2027-03-31',
                'membership_lifetime' => false,
                'last_award_year' => 2020,
                'renewal_year' => null,
                'payment_pending' => false,
            ]));
    });

    it('lets the Member edit their ROM expiry, and marks them the last editor', function () {
        $member = Member::factory()->create();

        $this->actingAs($member)
            ->patch('/settings/profile', [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'email' => $member->email,
                'membership_expiry' => '2028-01-31',
                'membership_lifetime' => false,
            ])
            ->assertSessionHasNoErrors();

        expect($member->fresh()->membership_expiry->toDateString())->toBe('2028-01-31')
            ->and($member->fresh()->updated_by)->toBe($member->id);
    });

    it('keeps every other Records field out of a Member\'s own reach', function () {
        $member = Member::factory()->create();
        $member->forceFill(['paid_through_year' => 2020])->save();

        $this->actingAs($member)
            ->patch('/settings/profile', [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'email' => $member->email,
                'paid_through_year' => 2099,
                'membership_number' => 'FORGED',
                'notes' => 'Forged',
            ])
            ->assertSessionHasNoErrors();

        expect($member->fresh()->paid_through_year)->toBe(2020)
            ->and($member->fresh()->membership_number)->toBeNull()
            ->and($member->fresh()->notes)->toBeNull();
    });
});

/*
 * Member hours (#1151, spec #1147): the record shows the Member's hours in every Group over one
 * fiscal year, by month, the way My Hours shows a Member their own. Read only, behind the
 * record's own `administer` gate. Frozen inside Fiscal 2026 (2025-04 through 2026-03).
 */
describe('Member hours', function () {
    beforeEach(function () {
        $this->travelTo('2026-01-15 12:00:00');
    });

    it('carries the Member\'s hours for the current fiscal year, a Group they left included', function () {
        $member = Member::factory()->create();
        $current = Group::factory()->create(['name' => 'Docents']);
        $current->memberships()->create(['member_id' => $member->id, 'status' => MembershipStatus::Full]);
        $left = Group::factory()->create(['name' => 'ROMWalks']);
        recordHours($member, $current, '202505', 3, 1);
        recordHours($member, $left, '202506', 0, 4);
        recordHours($member, $left, '202405', 9, 9);
        recordHours(Member::factory()->create(), $current, '202505', 7, 7);

        $this->actingAs(recordMemberAdmin())
            ->get("/officer/members/records/{$member->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('memberHours.fiscalYear', 2026)
                ->has('memberHours.months', 12)
                ->has('memberHours.groups', 2)
                ->where('memberHours.groups.0.name', 'Docents')
                ->where('memberHours.groups.0.ytd', ['scheduled_hours' => 3, 'extra_hours' => 1, 'total_hours' => 4])
                ->where('memberHours.groups.1.name', 'ROMWalks')
                ->where('memberHours.groups.1.ytd', ['scheduled_hours' => 0, 'extra_hours' => 4, 'total_hours' => 4]));
    });

    it('moves to the fiscal year in ?fy= and offers the years with hours plus the current one', function () {
        $member = Member::factory()->create();
        $group = Group::factory()->create();
        recordHours($member, $group, '202405', 9, 1);
        recordHours($member, $group, '202205', 2, 0);

        $this->actingAs(recordMemberAdmin())
            ->get("/officer/members/records/{$member->id}?fy=2025")
            ->assertInertia(fn (Assert $page) => $page
                ->where('memberHours.fiscalYear', 2025)
                ->where('memberHours.fiscalYears', [2026, 2025, 2023])
                ->where('memberHours.months.0.year_month', '202404')
                ->where('memberHours.groups.0.ytd.total_hours', 10));
    });

    it('gives a Member with no hours an empty matrix', function () {
        $member = Member::factory()->create();

        $this->actingAs(recordMemberAdmin())
            ->get("/officer/members/records/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('memberHours.groups', [])
                ->where('memberHours.fiscalYears', [2026]));
    });

    it('still refuses the record, hours and all, to anyone who cannot administer the Member', function () {
        $member = Member::factory()->create();
        recordHours($member, Group::factory()->create(), '202505', 3, 1);

        $this->actingAs(Member::factory()->create())
            ->get("/officer/members/records/{$member->id}?fy=2026")
            ->assertForbidden();
    });
});

/*
 * The renewal placements (#1283): the renewal form writes them as markup; the record reads them
 * as a list, never edits them, and the page never receives the markup.
 */

const LEGACY_CHECKLIST = "<tr><td><input type='checkbox' name='committeeName[]'  checked  /></td><td>DMV Board</td><td><input type='text' size='32' value='Treasurer' /></td></tr>";
const LEGACY_OTHER = "<tr><td><select id='pl0'><option value='0'>Select Committee</option><option value='outreach' selected >Outreach</option></select></td><td><select id='ch0'><option>Member</option><option selected >Chair</option></select></td></tr>"
    ."<tr><td  colspan='2'><input type='text' size='40' id='OtherCommittee_1' placeholder='Other Placement / Committee'  value='Bus trips'</td></tr>";

function placementsOnRecord(Member $member, ?Member $admin = null): array
{
    $placements = null;

    test()->actingAs($admin ?? recordMemberAdmin())
        ->get(route('officer.members.record', $member))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$placements) {
            $page->component('officer/members/Record')
                ->missing('member.renewal_placements')
                ->missing('member.renewal_other')
                ->missing('member.record_form_placements')
                ->missing('member.record_form_other');
            $placements = $page->toArray()['props']['renewalPlacements'];
        });

    return $placements;
}

it('sends a v2-written checklist and other placements to the record as a list', function () {
    $library = Group::factory()->create(['name' => 'Library']);
    $groups = collect([['id' => $library->id, 'name' => 'Library']]);
    $member = Member::factory()->create();
    $member->forceFill([
        'renewal_placements' => RenewalPlacements::render([
            ['name' => 'Docents', 'position' => 'Member', 'checked' => true],
            ['name' => 'Visitor Wayfinders', 'position' => 'Chair', 'checked' => false],
        ]),
        'renewal_other' => RenewalPlacements::renderOther(
            [['group_id' => $library->id, 'position' => 'Co-Chair'], ['group_id' => null, 'position' => 'Member']],
            ['Gallery talks', ''],
            $groups,
        ),
    ])->save();

    expect(placementsOnRecord($member))->toBe([
        'placements' => ['items' => [
            ['name' => 'Docents', 'position' => 'Member', 'confirmed' => true],
            ['name' => 'Visitor Wayfinders', 'position' => 'Chair', 'confirmed' => false],
        ], 'text' => null],
        'other' => ['items' => [['name' => 'Library', 'position' => 'Co-Chair']], 'texts' => ['Gallery talks'], 'text' => null],
    ]);
});

it('reads a Legacy app fragment, unclosed input included, and keeps a committee that is no longer a Group', function () {
    $member = Member::factory()->create();
    $member->forceFill(['renewal_placements' => LEGACY_CHECKLIST, 'renewal_other' => LEGACY_OTHER])->save();

    // No Outreach Group exists: the record still names it, from the option's own text.
    expect(placementsOnRecord($member))->toBe([
        'placements' => ['items' => [['name' => 'DMV Board', 'position' => 'Treasurer', 'confirmed' => true]], 'text' => null],
        'other' => ['items' => [['name' => 'Outreach', 'position' => 'Chair']], 'texts' => ['Bus trips'], 'text' => null],
    ]);
});

it('falls back to the record-form twins only when the renewal fields are empty', function () {
    $admin = recordMemberAdmin();
    $member = Member::factory()->create();
    $member->forceFill([
        'record_form_placements' => "<tr><td>Category</td><td>Active</td></tr><tr><td><input type='checkbox'  checked /> Docents</td><td>Member</td></tr>",
        'record_form_other' => '<tr><td>Outreach</td><td>Co-Chair</td></tr><tr><td colspan=2>Gallery &lt;talks&gt;</td></tr>',
    ])->save();

    expect(placementsOnRecord($member, $admin))->toBe([
        'placements' => ['items' => [['name' => 'Docents', 'position' => 'Member', 'confirmed' => true]], 'text' => null],
        'other' => ['items' => [['name' => 'Outreach', 'position' => 'Co-Chair']], 'texts' => ['Gallery <talks>'], 'text' => null],
    ]);

    $member->forceFill(['renewal_placements' => LEGACY_CHECKLIST])->save();

    expect(placementsOnRecord($member, $admin)['placements']['items'])->toBe([['name' => 'DMV Board', 'position' => 'Treasurer', 'confirmed' => true]]);
});

it('shows plain text as it is and an unreadable fragment without its tags', function () {
    $admin = recordMemberAdmin();
    $member = Member::factory()->create();
    $member->forceFill(['renewal_placements' => 'docent,gi', 'renewal_other' => '<tr><td><b>Library</b> &amp; Archives</tr>'])->save();

    $placements = placementsOnRecord($member, $admin);

    expect($placements['placements'])->toBe(['items' => [], 'text' => 'docent,gi'])
        ->and($placements['other'])->toBe(['items' => [], 'texts' => ['Library & Archives'], 'text' => null]);

    $member->forceFill(['renewal_other' => '<tr><th>Library</th></tr>'])->save();

    expect(placementsOnRecord($member, $admin)['other'])->toBe(['items' => [], 'texts' => [], 'text' => 'Library']);
});

it('says nothing is saved with no placements', function () {
    expect(placementsOnRecord(Member::factory()->create()))->toBe([
        'placements' => ['items' => [], 'text' => null],
        'other' => ['items' => [], 'texts' => [], 'text' => null],
    ]);
});

it('shows names with markup characters and accents as written', function () {
    $member = Member::factory()->create();
    $member->forceFill(['renewal_placements' => RenewalPlacements::render([
        ['name' => 'Arts & <Crafts> Société', 'position' => 'Vice-présidente', 'checked' => false],
    ])])->save();

    expect(placementsOnRecord($member)['placements']['items'])
        ->toBe([['name' => 'Arts & <Crafts> Société', 'position' => 'Vice-présidente', 'confirmed' => false]]);
});

it('leaves the stored placements untouched when the record is saved', function () {
    $member = Member::factory()->create();
    $stored = [
        'renewal_placements' => LEGACY_CHECKLIST,
        'renewal_other' => LEGACY_OTHER,
        'record_form_placements' => '<tr><td>Category</td><td>Active</td></tr>',
        'record_form_other' => '<tr><td>Outreach</td><td>Chair</td></tr>',
    ];
    $member->forceFill($stored)->save();

    $this->actingAs(recordMemberAdmin())
        ->patch("/members/{$member->id}/record", recordPayload($member, [
            'renewal_placements' => '',
            'renewal_other' => 'changed',
            'record_form_placements' => null,
            'record_form_other' => 'changed',
        ]))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->only(array_keys($stored)))->toBe($stored);
});
