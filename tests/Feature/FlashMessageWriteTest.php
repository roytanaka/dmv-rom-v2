<?php

use App\Enums\PostAudience;
use App\Enums\Role;
use App\Models\FlashMessage;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Writing Flash Messages on Communications (#1161, spec #1158, ADR-0043 §3–§4): create, edit and
 * End now, refused for anyone who may not send to the message's Audience. Asserted at the HTTP
 * seam: the response and what is stored.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => true]);
    // 14:00 in Toronto on 18 December 2026.
    Date::setTestNow('2026-12-18 19:00:00');
});

/** A Member holding one Role in the given Group (a new active one by default). A Chair is an org-wide sender. */
function flashRoleHolder(Role $role, ?Group $group = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => ($group ?? Group::factory()->create())->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->role($role)->create(['group_member_id' => $membership->id]);

    return $member;
}

it('lets an org-wide sender show a Flash Message to All Members', function () {
    $sender = flashRoleHolder(Role::Chair);

    $this->actingAs($sender)
        ->post('/officer/communications/flash-messages', [
            'audience' => 'all_members',
            'body' => '<p>The holiday schedule is posted.</p>',
            'ends_on' => '2026-12-28',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $message = FlashMessage::sole();
    expect($message->author_id)->toBe($sender->id)
        ->and($message->audience)->toBe(PostAudience::AllMembers)
        ->and($message->group_id)->toBeNull()
        ->and($message->body)->toBe('<p>The holiday schedule is posted.</p>')
        ->and($message->ends_on->toDateString())->toBe('2026-12-28')
        ->and($message->ended_at)->toBeNull();
});

it('lets a Chair who is an org-wide sender show one to their Group', function () {
    $group = Group::factory()->create();
    $chair = flashRoleHolder(Role::Chair, $group);

    $this->actingAs($chair)
        ->post('/officer/communications/flash-messages', [
            'audience' => 'group',
            'group_id' => $group->id,
            'body' => '<p>Training moves to Room 4.</p>',
            'ends_on' => '2026-12-28',
        ])
        ->assertSessionHasNoErrors();

    expect(FlashMessage::sole())->audience->toBe(PostAudience::Group)->group_id->toBe($group->id);
});

it('refuses a Group the org-wide sender is no Officer of', function () {
    $other = Group::factory()->create();

    $this->actingAs(flashRoleHolder(Role::Chair))
        ->post('/officer/communications/flash-messages', [
            'audience' => 'group',
            'group_id' => $other->id,
            'body' => '<p>Hello.</p>',
            'ends_on' => '2026-12-28',
        ])
        ->assertForbidden();

    expect(FlashMessage::count())->toBe(0);
});

it('refuses an Officer who is not an org-wide sender, even for their own Group', function () {
    $group = Group::factory()->create();
    $secretary = flashRoleHolder(Role::Secretary, $group);

    foreach ([['audience' => 'all_members'], ['audience' => 'group', 'group_id' => $group->id]] as $to) {
        $this->actingAs($secretary)
            ->post('/officer/communications/flash-messages', [...$to, 'body' => '<p>Hello.</p>', 'ends_on' => '2026-12-28'])
            ->assertForbidden();
    }

    expect(FlashMessage::count())->toBe(0);
});

it('lets the super-tier send to any Group', function () {
    $group = Group::factory()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->post('/officer/communications/flash-messages', [
            'audience' => 'group',
            'group_id' => $group->id,
            'body' => '<p>Hello.</p>',
            'ends_on' => '2026-12-18',
        ])
        ->assertSessionHasNoErrors();

    expect(FlashMessage::count())->toBe(1);
});

it('answers 404 while the flag is off', function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => false]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '<p>Hi.</p>', 'ends_on' => '2026-12-28'])
        ->assertNotFound();
});

it('requires a body and an end date', function () {
    $this->actingAs(flashRoleHolder(Role::Chair))
        ->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '', 'ends_on' => ''])
        ->assertSessionHasErrors(['body', 'ends_on']);

    expect(FlashMessage::count())->toBe(0);
});

it('refuses an end date before today on the org clock', function () {
    // 23:30 in Toronto on 18 December is already 19 December in UTC: the 18th is still today.
    Date::setTestNow('2026-12-19 04:30:00');
    $sender = flashRoleHolder(Role::Chair);

    $this->actingAs($sender)
        ->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '<p>Hi.</p>', 'ends_on' => '2026-12-17'])
        ->assertSessionHasErrors('ends_on');

    $this->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '<p>Hi.</p>', 'ends_on' => '2026-12-18'])
        ->assertSessionHasNoErrors();
});

it('strips images, and refuses a body that is only an image', function () {
    $sender = flashRoleHolder(Role::Chair);

    $this->actingAs($sender)
        ->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '<p><img src="https://example.com/a.png"></p>', 'ends_on' => '2026-12-28'])
        ->assertSessionHasErrors('body');

    $this->post('/officer/communications/flash-messages', ['audience' => 'all_members', 'body' => '<p>Read this <img src="https://example.com/a.png" onerror="x()"></p>', 'ends_on' => '2026-12-28'])
        ->assertSessionHasNoErrors();

    expect(FlashMessage::sole()->body)->toBe('<p>Read this </p>');
});

it('lets another org-wide sender edit an All Members message, and keeps every hidden row', function () {
    $message = FlashMessage::factory()->create(['body' => '<p>Typo.</p>']);
    $reader = Member::factory()->create();
    $message->hiddenBy()->attach($reader->id, ['created_at' => now()]);

    $this->actingAs(flashRoleHolder(Role::Chair))
        ->put("/officer/communications/flash-messages/{$message->id}", ['body' => '<p>Fixed.</p>', 'ends_on' => '2027-01-05'])
        ->assertSessionHasNoErrors();

    $message->refresh();
    expect($message->body)->toBe('<p>Fixed.</p>')
        ->and($message->ends_on->toDateString())->toBe('2027-01-05')
        ->and($message->audience)->toBe(PostAudience::AllMembers)
        ->and($message->hiddenBy()->pluck('members.id')->all())->toBe([$reader->id]);
});

it('refuses an edit or End now from someone who may not send to its Audience', function () {
    $group = Group::factory()->create();
    $message = FlashMessage::factory()->forGroup($group)->create(['body' => '<p>Original.</p>']);
    $outsider = flashRoleHolder(Role::Chair);

    $this->actingAs($outsider)
        ->put("/officer/communications/flash-messages/{$message->id}", ['body' => '<p>Changed.</p>', 'ends_on' => '2027-01-05'])
        ->assertForbidden();
    $this->post("/officer/communications/flash-messages/{$message->id}/end")->assertForbidden();

    $message->refresh();
    expect($message->body)->toBe('<p>Original.</p>')->and($message->ended_at)->toBeNull();
});

it('ends a message now for an Officer of its Group who is an org-wide sender', function () {
    $group = Group::factory()->create();
    $message = FlashMessage::factory()->forGroup($group)->create();

    $this->actingAs(flashRoleHolder(Role::Chair, $group))
        ->post("/officer/communications/flash-messages/{$message->id}/end")
        ->assertRedirect();

    expect($message->refresh()->ended_at)->not->toBeNull()
        ->and(FlashMessage::live()->count())->toBe(0);
});

it('offers All Members and each Group where the sender is an Officer, with a default end 10 days out', function () {
    // 23:30 in Toronto on 18 December: the default counts from the 18th, not UTC's 19th.
    Date::setTestNow('2026-12-19 04:30:00');
    $chairOf = Group::factory()->create(['name' => 'Docents']);
    $secretaryOf = Group::factory()->create(['name' => 'Visitor Wayfinders']);
    $sender = flashRoleHolder(Role::Chair, $chairOf);
    GroupMemberRole::factory()->role(Role::Secretary)->create([
        'group_member_id' => GroupMember::factory()->create(['group_id' => $secretaryOf->id, 'member_id' => $sender->id])->id,
    ]);
    Group::factory()->create(['name' => 'Not mine']);

    $this->actingAs($sender)
        ->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.audiences', fn ($options) => collect($options)->pluck('label')->all() === ['All members', 'Docents', 'Visitor Wayfinders'])
            ->where('flash.defaultEndsOn', '2026-12-28')
            ->where('flash.signedAs', $sender->fullName()));
});

it('lists only the live messages the viewer may change', function () {
    $mine = Group::factory()->create(['name' => 'Docents']);
    $sender = flashRoleHolder(Role::Chair, $mine);
    $author = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);

    $allMembers = FlashMessage::factory()->create(['author_id' => $author->id, 'body' => '<p>Holiday <strong>schedule</strong> posted.</p>', 'ends_on' => '2026-12-31']);
    $toMine = FlashMessage::factory()->forGroup($mine)->create(['ends_on' => '2026-12-18']);
    FlashMessage::factory()->forGroup(Group::factory()->create())->create();
    FlashMessage::factory()->ended()->create();
    FlashMessage::factory()->expired()->create();

    $this->actingAs($sender)
        ->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page
            ->has('flash.messages', 2)
            ->where('flash.messages', fn ($messages) => collect($messages)->pluck('id')->sort()->values()->all() === collect([$allMembers->id, $toMine->id])->sort()->values()->all())
            ->where('flash.messages', fn ($messages) => collect($messages)->firstWhere('id', $allMembers->id) == [
                'id' => $allMembers->id,
                'to' => 'All members',
                'excerpt' => 'Holiday schedule posted.',
                'body' => '<p>Holiday <strong>schedule</strong> posted.</p>',
                'author' => 'Ada Lovelace',
                'endsOn' => '2026-12-31',
            ]));
});

it('keeps the lines of a message apart in its list excerpt', function () {
    FlashMessage::factory()->create(['body' => '<p>Shifts are <strong>posted</strong>.<br>Please sign up.</p><p>Thank you</p>']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page->where('flash.messages.0.excerpt', 'Shifts are posted. Please sign up. Thank you'));
});

it('lists an imported message with no author as sent by the DMV', function (string $locale, string $url) {
    FlashMessage::factory()->create(['author_id' => null]);

    $this->actingAs(Member::factory()->superTier()->create());

    $this->withLocaleRoutes($locale, fn () => $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('locale', $locale)
        ->where('flash.messages.0.author', 'DMV')));
})->with([['en', '/officer/communications'], ['fr', '/fr/officier/communications']]);

it('lists every live message, Group ones included, for the super-tier', function () {
    FlashMessage::factory()->create();
    FlashMessage::factory()->forGroup(Group::factory()->create())->create();
    FlashMessage::factory()->ended()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page->has('flash.messages', 2));
});
