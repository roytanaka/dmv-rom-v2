<?php

use App\Enums\StewardshipFunction;
use App\Help\HelpManifest;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

// The Help ledger (#520, ADR-0025 §9), the Site status row's second tab at
// /officer/site-status/help ↔ /fr/officier/etat-du-site/aide (#1169). Seam A: only super-tier reaches
// it, and its props carry a row per manifest entry plus the gap list of unmapped page
// routes. Seam B: the exclusion list beside the manifest names only real routes.

it('redirects a guest to the login page', function () {
    $this->get('/officer/site-status/help')->assertRedirect('/login');
});

it('forbids an ordinary member', function () {
    $this->actingAs(Member::factory()->create());

    $this->get('/officer/site-status/help')->assertForbidden();
});

it('forbids a records member without super-tier', function () {
    // Member-administration authority buys nothing: the gate denies everyone and only the
    // super-tier short-circuit grants it (ADR-0025 §9), exactly as Mail status does.
    $records = Group::factory()->create();
    $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);

    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $records->id, 'member_id' => $member->id]);

    expect($member->hasMemberAdminAuthority())->toBeTrue();

    $this->actingAs($member);
    $this->get('/officer/site-status/help')->assertForbidden();
});

it('carries one row per manifest entry with the ledger fields', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $expected = (new HelpManifest)->all();

    $this->get('/officer/site-status/help')
        ->assertInertia(fn (Assert $page) => $page
            ->component('HelpStatus')
            ->has('rows', count($expected))
            ->has('rows.0', fn (Assert $row) => $row
                ->where('slug', $expected[0]->slug)
                ->where('section', $expected[0]->section->value)
                ->where('status', $expected[0]->status->value)
                ->where('fr', $expected[0]->fr->value)
                ->where('route', $expected[0]->route)
                ->hasAll(['requires', 'enFile', 'frFile', 'screenshotsReferenced', 'screenshotsPresent']))
            ->has('counts', fn (Assert $counts) => $counts
                ->where('articles', count($expected))
                ->hasAll(['published', 'drafts', 'frenchReviewed'])));
});

it('keeps the articles hidden in production in the ledger there, with the same counts', function () {
    // #1267: readers in production never see these three; the ledger still tracks them.
    $this->actingAs(Member::factory()->superTier()->create());

    $counts = fn () => $this->get('/officer/site-status/help')->assertOk()->inertiaProps('counts');
    $before = $counts();

    $this->app->detectEnvironment(fn () => 'production');

    expect($counts())->toBe($before)
        ->and(collect($this->get('/officer/site-status/help')->inertiaProps('rows'))->pluck('slug'))
        ->toContain('support', 'use-the-role-switcher', 'return-to-yourself');
});

it('lists an unmapped page route as a gap and omits excluded and stub routes', function () {
    // A manifest that maps nothing, so a real localized route surfaces as a gap and the
    // exclusion list is all that filters — including the help centre's own pages (#562).
    app()->instance(HelpManifest::class, new HelpManifest([]));

    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/officer/site-status/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('gaps', fn (Collection $gaps) => $gaps
                // A real localized page route the empty manifest maps nothing to.
                ->contains('directory')
                // A CSV export twin from the exclusion list — a report page's sibling.
                && ! $gaps->contains('groups.hours.report.csv')
                // A Coming Soon stub from the exclusion list.
                && ! $gaps->contains('documents')
                // The help centre's own pages, now excluded (#562).
                && ! $gaps->contains('help')
                && ! $gaps->contains('help.show')));
});

it('counts a secondary route as mapped, so no report view is a gap', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $reportViews = [
        'groups.hours.month', 'groups.hours.member', 'groups.hours.extra', 'groups.hours.meetings',
        'hours.committee-detailed', 'hours.visitor-summary', 'hours.ranked',
        'hours.zero-hours', 'hours.zero-shift-hours', 'hours.zero-extra-hours',
    ];

    $this->get('/officer/site-status/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('gaps', fn (Collection $gaps) => collect($reportViews)
                ->every(fn (string $route) => ! $gaps->contains($route))));
});

it('has no old /help-status address', function () {
    // Site status took the page over (#1169); the old address has no redirect.
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/help-status')->assertNotFound();
});

it('carries the Site status tabs with the Help ledger second, after Mail', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/officer/site-status/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('siteStatusTabs.0', ['href' => '/officer/site-status', 'labelKey' => 'site_status.tab.mail'])
            ->where('siteStatusTabs.1', ['href' => '/officer/site-status/help', 'labelKey' => 'site_status.tab.help']));
});

it('shows the ledger at the French address with French tab hrefs', function () {
    $member = Member::factory()->superTier()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)
            ->get('/fr/officier/etat-du-site/aide')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HelpStatus')
                ->where('siteStatusTabs.1.href', '/fr/officier/etat-du-site/aide'));
    });
});

it('refuses an ordinary member at the French address', function () {
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)->get('/fr/officier/etat-du-site/aide')->assertForbidden();
    });
});

it('reads its own chrome in French at the French address', function () {
    // The page renders its wording from the help_status lang file in the shared locale, so
    // the French address must boot in fr, and a heading must read differently there.
    $member = Member::factory()->superTier()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)
            ->get('/fr/officier/etat-du-site/aide')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr'));

        expect(trans('help_status.gaps.title'))->toBe('Pages sans article');
    });

    expect(__('help_status.gaps.title', [], 'en'))->toBe('Pages without an article');
});

it('names only real routes in the ledger exclusion list', function () {
    foreach (HelpManifest::ledgerRouteExclusions() as $name) {
        expect(Route::has($name))->toBeTrue("Exclusion list names a route that does not exist: '{$name}'");
    }
});
