<?php

use App\Enums\FeedbackStatus;
use App\Models\FeedbackComment;
use App\Models\FeedbackCommentImage;
use App\Models\FeedbackFollower;
use App\Models\FeedbackItem;
use App\Models\FeedbackScreenshot;
use App\Models\Member;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Feedback on Beta (#1186, ADR-0035 §8, ADR-0029 §15). Beta is the production install, and
 * it writes to the same feedback database as staging. In production the Feedback page, a
 * send, an item's page, comments and the image downloads all work; each item records the
 * environment, the Tester's account name and the Version. A Tester reads only their own
 * Beta items, super-tier reads every Beta item, and only the Support-operator triages.
 *
 * Each app reads only its own side of the shared database: production never loads a
 * staging item, and staging never loads a Beta item, whoever asks, super-tier included.
 *
 * Asserted from outside: the HTTP response, the Inertia props, and the rows on the
 * feedback connection.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
});

// Switch the app to production. The feedback routes no longer depend on the environment,
// so the routes registered at boot are the ones production has.
function onBeta(): void
{
    app()->detectEnvironment(fn () => 'production');
}

// An item sent from Beta.
function betaItem(array $attributes = []): FeedbackItem
{
    return FeedbackItem::factory()->create(['environment' => 'production', ...$attributes]);
}

// An item sent from staging, on the same database.
function stagingItem(array $attributes = []): FeedbackItem
{
    return FeedbackItem::factory()->create(['environment' => 'staging', ...$attributes]);
}

// --- Turned on in production ------------------------------------------------

it('registers the feedback routes in production', function () {
    onBeta();
    $router = app('router');
    $router->setRoutes(new RouteCollection);
    Route::middleware('web')->group(base_path('routes/web.php'));
    $router->getRoutes()->refreshNameLookups();

    foreach (['feedback', 'feedback.store', 'feedback.show', 'feedback.comments.store', 'feedback.screenshots.download',
        'feedback.comment-images.download', 'feedback.status.update', 'feedback.destroy', 'feedback.comments.destroy',
        'feedback.unfollow', 'feedback.unfollow.destroy'] as $name) {
        expect(Route::has($name))->toBeTrue("{$name} is not registered in production");
    }
});

it('stores a Beta item with the environment, the account name and the Version', function () {
    config(['app.version' => ['version' => '0.1.0', 'commit' => 'abc1234def5678', 'deployed_at' => '2026-12-31T23:14:24Z']]);
    onBeta();
    $member = Member::factory()->create(['first_name' => 'Margaret', 'last_name' => 'Chen', 'email' => 'margaret@dmv.test']);

    $this->actingAs($member)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->from('/dashboard')
        ->post('/feedback', [
            'tester_name' => 'Someone Else',
            'type' => 'bug',
            'message' => 'The Save button does nothing.',
            'page_url' => '/dashboard',
        ])
        ->assertRedirect('/dashboard')
        ->assertSessionHasNoErrors();

    $item = FeedbackItem::sole();

    expect($item->environment)->toBe('production')
        ->and($item->tester_name)->toBe('Margaret Chen')
        ->and($item->member_email)->toBe('margaret@dmv.test')
        ->and($item->app_version)->toBe('0.1.0');
});

it('needs no typed name on Beta, for an item or a comment', function () {
    onBeta();
    $member = Member::factory()->create(['first_name' => 'Pat', 'last_name' => 'Lee', 'email' => 'pat@dmv.test']);
    $own = betaItem(['member_email' => 'pat@dmv.test']);

    $this->actingAs($member)->withoutMiddleware(ValidateCsrfToken::class);

    $this->post('/feedback', ['type' => 'feature-request', 'message' => 'A wish.'])->assertSessionHasNoErrors();
    $this->post("/feedback/{$own->id}/comments", ['body' => 'More detail.'])->assertSessionHasNoErrors();

    expect(FeedbackComment::sole()->tester_name)->toBe('Pat Lee');
});

it('shares the account-identity switch with the page in production', function () {
    onBeta();

    $this->actingAs(Member::factory()->create())
        ->get('/feedback')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('feedbackUsesAccountIdentity', true));
});

// --- Who reads what on Beta ------------------------------------------------

it('lists only a Tester\'s own Beta items, never another Tester\'s or a staging item', function () {
    onBeta();
    $own = betaItem(['member_email' => 'pat@dmv.test']);
    betaItem(['member_email' => 'sam@dmv.test']);
    stagingItem(['member_email' => 'pat@dmv.test']);

    $this->actingAs(Member::factory()->create(['email' => 'pat@dmv.test']))
        ->get('/feedback')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items', 1)
            ->where('items.0.id', $own->id));
});

it('lets a Tester on Beta open and comment on their own item, and refuses another Tester\'s', function () {
    onBeta();
    $own = betaItem(['member_email' => 'pat@dmv.test']);
    $other = betaItem(['member_email' => 'sam@dmv.test']);

    $this->actingAs(Member::factory()->create(['email' => 'pat@dmv.test']))
        ->withoutMiddleware(ValidateCsrfToken::class);

    $this->get("/feedback/{$own->id}")->assertOk();
    $this->get("/feedback/{$other->id}")->assertForbidden();

    $this->post("/feedback/{$own->id}/comments", ['body' => 'Here is more.'])->assertSessionHasNoErrors();
    $this->post("/feedback/{$other->id}/comments", ['body' => 'Sneaky.'])->assertForbidden();

    expect($own->comments()->count())->toBe(1)
        ->and($other->comments()->count())->toBe(0);
});

it('refuses another Tester\'s screenshot and comment image on Beta, and serves their own', function () {
    Storage::fake('local');
    onBeta();
    $own = FeedbackScreenshot::factory()->for(betaItem(['member_email' => 'pat@dmv.test']), 'feedbackItem')->create();
    $other = FeedbackScreenshot::factory()->for(betaItem(['member_email' => 'sam@dmv.test']), 'feedbackItem')->create();
    $otherImage = FeedbackCommentImage::factory()->for(
        FeedbackComment::factory()->for(betaItem(['member_email' => 'sam@dmv.test']), 'feedbackItem'),
        'feedbackComment',
    )->create();
    Storage::disk('local')->put($own->storage_path, 'png-bytes');

    $this->actingAs(Member::factory()->create(['email' => 'pat@dmv.test']));

    $this->get("/feedback/screenshots/{$own->id}")->assertOk();
    $this->get("/feedback/screenshots/{$other->id}")->assertForbidden();
    $this->get("/feedback/comment-images/{$otherImage->id}")->assertForbidden();
});

it('lets super-tier read and comment on every Beta item, but not triage', function () {
    onBeta();
    $first = betaItem(['member_email' => 'pat@dmv.test']);
    $second = betaItem(['member_email' => 'sam@dmv.test']);
    stagingItem();

    $this->actingAs(Member::factory()->superTier()->create(['email' => 'president@dmv.test']))
        ->withoutMiddleware(ValidateCsrfToken::class);

    $this->get('/feedback')->assertInertia(fn (Assert $page) => $page->has('items', 2));
    $this->get("/feedback/{$first->id}")->assertOk();
    $this->post("/feedback/{$second->id}/comments", ['body' => 'Seen.'])->assertSessionHasNoErrors();

    $this->patch("/feedback/{$first->id}/status", ['status' => 'fixed'])->assertForbidden();

    expect($first->fresh()->status)->toBe(FeedbackStatus::New);
});

it('lets the Support-operator triage a Beta item', function () {
    onBeta();
    $item = betaItem(['member_email' => 'pat@dmv.test']);

    $this->actingAs(Member::factory()->operator()->create())
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->patch("/feedback/{$item->id}/status", ['status' => 'fixed'])
        ->assertSessionHasNoErrors();

    expect($item->fresh()->status)->toBe(FeedbackStatus::Fixed);
});

// --- Each side of the shared database stays apart ----------------------------

it('answers 404 for a staging item on Beta, even to super-tier', function () {
    Storage::fake('local');
    onBeta();
    $item = stagingItem();
    $screenshot = FeedbackScreenshot::factory()->for($item, 'feedbackItem')->create();

    $this->actingAs(Member::factory()->superTier()->create());

    $this->get("/feedback/{$item->id}")->assertNotFound();
    $this->get("/feedback/screenshots/{$screenshot->id}")->assertNotFound();
});

it('never shows a Beta item on staging, even to super-tier', function () {
    Storage::fake('local');
    $beta = betaItem(['member_email' => 'pat@dmv.test']);
    $screenshot = FeedbackScreenshot::factory()->for($beta, 'feedbackItem')->create();
    $image = FeedbackCommentImage::factory()->for(
        FeedbackComment::factory()->for($beta, 'feedbackItem'),
        'feedbackComment',
    )->create();
    $staging = stagingItem();

    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/feedback')->assertInertia(fn (Assert $page) => $page
        ->has('items', 1)
        ->where('items.0.id', $staging->id));
    $this->get("/feedback/{$beta->id}")->assertNotFound();
    $this->get("/feedback/screenshots/{$screenshot->id}")->assertNotFound();
    $this->get("/feedback/comment-images/{$image->id}")->assertNotFound();
});

it('treats a Beta Follower\'s stop link on staging as already stopped', function () {
    $follower = betaItem()->follow('pat@dmv.test', 'en');
    $link = URL::signedRoute('feedback.unfollow.destroy', ['follower' => $follower->id]);

    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->post($link)
        ->assertInertia(fn (Assert $page) => $page->where('state', 'already'));

    expect(FeedbackFollower::withoutGlobalScopes()->count())->toBe(1);
});
