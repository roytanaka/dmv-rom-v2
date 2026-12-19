<?php

use App\Enums\LegacyImportStatus;
use App\Enums\PostAudience;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Models\Post;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\LegacyFixture;

/*
 * News in the nightly Legacy import (spec #1114, #1128), tested through `legacy:import` on the
 * fixture Legacy schema ({@see LegacyFixture}). Each Legacy News item becomes an All Members Post.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/**
 * The imported Member Ada Byron, with a v2 password chosen: the import leaves a new Member with
 * none (#1181), and a Member with none is held on Set password (#1177).
 */
function newsReader(): Member
{
    return tap(Member::where('last_name', 'Byron')->sole(), fn (Member $member) => $member->choosePassword('a-chosen-password'));
}

/** The latest run's report. */
function newsImportRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function newsImportProblems(string $level, string $area = 'posts'): array
{
    return array_values(array_column(
        array_filter(newsImportRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

it('imports News as All Members Posts that show on the Dashboard', function () {
    $reader = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['First_Name' => 'Libby', 'Last_Name' => 'Masters']);
    LegacyFixture::news(['Headline' => ' Speakers Event ', 'createdby' => 'Libby Masters', 'Message' => '<div>Please join us.</div><div>Doors open at 5.</div>', 'Dated' => '2024-05-22', 'Active' => 0]);
    LegacyFixture::news(['Source' => 'ROM', 'Headline' => 'ROM reopens', 'Message' => '<div>Welcome back.</div>', 'Dated' => '2020-06-23']);

    $this->artisan('legacy:import')->assertSuccessful();

    $post = Post::where('title', 'Speakers Event')->sole();
    expect($post->audience)->toBe(PostAudience::AllMembers)
        ->and($post->group_id)->toBeNull()
        ->and($post->author->last_name)->toBe('Masters')
        ->and($post->body)->toBe('<p>Please join us.</p><p>Doors open at 5.</p>')
        ->and($post->created_at->toDateString())->toBe('2024-05-22')
        ->and(Post::where('title', 'ROM reopens')->sole()->audience)->toBe(PostAudience::AllMembers)
        ->and(newsImportRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(newsImportRun()->counts['posts'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    $this->actingAs(newsReader())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('recentPosts', 2)
            ->where('recentPosts.0.title', 'Speakers Event')
            ->where('recentPosts.1.title', 'ROM reopens'));

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(newsImportRun()->counts['posts'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('signs a News item with no named author as the DMV', function () {
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::news(['Headline' => 'Unsigned', 'createdby' => '']);
    LegacyFixture::news(['Headline' => 'Signed by a stranger', 'createdby' => 'Nobody Known']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::where('title', 'Unsigned')->sole()->author_id)->toBeNull()
        ->and(Post::where('title', 'Signed by a stranger')->sole()->author_id)->toBeNull()
        ->and(newsImportProblems('warning'))->toBe(['1 News items name an author Legacy has no Member for (News IDs 2): signed as the DMV.']);

    $this->actingAs(newsReader())
        ->get(route('news.show', Post::where('title', 'Unsigned')->sole()))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('post.author.name', 'DMV'));
});

it('turns Legacy link markers into links, keeping only the text of a link to a Legacy file', function () {
    LegacyFixture::news([
        'Headline' => 'Links',
        'Message' => '<div>Read [link] and [link2]. Watch [link| O Canada |https://example.com/v]. See [link<span style="x">| Mummies |https://rom.on.ca/m]</span>.</div>',
        'LinkText' => 'the release', 'Link' => 'https://rom.on.ca/release', 'isURL' => 1,
        'LinkText2' => 'the poster', 'Link2' => '../res/home/docs/poster.pdf', 'isURL2' => 0,
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::sole()->body)->toBe('<p>Read <a href="https://rom.on.ca/release">the release</a> and the poster. Watch <a href="https://example.com/v">O Canada</a>. See <a href="https://rom.on.ca/m">Mummies</a>.</p>')
        ->and(newsImportProblems('warning'))->toBe(['1 News items link to a file in Legacy\'s upload tree, which is not imported (News IDs 1): the link text is kept without the link.']);
});

it('sanitises a News body like any Post body', function () {
    LegacyFixture::news(['Headline' => 'Pasted from Word', 'Message' => '<div style="color: red" onclick="x()"><o:p>Hello</o:p><script>alert(1)</script><img src="a.png"></div>']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::sole()->body)->toBe('<p>Hello</p>');
});

it('leaves out a News item with no headline, with a warning', function () {
    LegacyFixture::news(['Headline' => ' ', 'Message' => '<div>Forgot the title</div>']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::count())->toBe(0)
        ->and(newsImportProblems('warning'))->toBe(['News 1 has no headline: not imported.']);
});

it('leaves out a News item whose date Legacy lost, with a warning', function () {
    // Legacy's form wrote 1969-12-31 when it could not read the date it was given.
    LegacyFixture::news(['Headline' => 'Speakers Series', 'Dated' => '1969-12-31']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::count())->toBe(0)
        ->and(newsImportProblems('warning'))->toBe(['News 1 has no date it was posted ("1969-12-31"): not imported.']);
});

it('deletes a Post whose News item Legacy deleted, and a Post made in v2', function () {
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $gone = LegacyFixture::news(['Headline' => 'Deleted in Legacy']);
    LegacyFixture::news(['Headline' => 'Kept']);
    $this->artisan('legacy:import')->assertSuccessful();

    LegacyFixture::table('News')->where('ID', $gone)->delete();
    Post::factory()->create(['author_id' => Member::sole()->id, 'title' => 'Made in v2']);

    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    expect(Post::pluck('title')->all())->toBe(['Kept'])
        ->and(newsImportRun()->counts['posts']['deleted'])->toBe(2);
});

it('puts back a change made in v2 to an imported Post', function () {
    LegacyFixture::news(['Headline' => 'Original', 'Message' => '<div>Body</div>']);
    $this->artisan('legacy:import')->assertSuccessful();

    Post::sole()->update(['title' => 'Edited in v2', 'pinned' => true]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Post::sole()->title)->toBe('Original')
        ->and(Post::sole()->pinned)->toBeFalse()
        ->and(newsImportRun()->counts['posts']['updated'])->toBe(1);
});
