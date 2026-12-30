<?php

use App\Enums\ArticleStatus;
use App\Enums\HelpSection;
use App\Help\HelpArticle;
use App\Help\HelpArticleRenderer;
use App\Help\HelpManifest;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

// Seam A (#517, #518, ADR-0025) — the help index and one article at the HTTP/Inertia
// boundary, in both locales, as a logged-in Member. Login is required; an unknown
// slug 404s. #518 adds the Required-role badge data, hides drafts from the index, and
// keeps a draft reachable by URL.
//
// The real manifest ships only the two Getting started drafts, so the index-listing
// tests bind a fixture manifest and renderer root (the seam the renderer already
// established) to exercise published, published-open, and draft states side by side.

function bindHelpFixtures(): void
{
    app()->instance(HelpArticleRenderer::class, new HelpArticleRenderer(base_path('tests/Fixtures/help')));
    app()->instance(HelpManifest::class, new HelpManifest([
        new HelpArticle('role-task', HelpSection::GettingStarted, isOverview: true, requires: ['scheduler', 'chair'], status: ArticleStatus::Published),
        new HelpArticle('open-task', HelpSection::GettingStarted, status: ArticleStatus::Published),
        new HelpArticle('draft-task', HelpSection::GettingStarted, status: ArticleStatus::Draft),
    ]));
}

// #623: the index — one card per section with its overview, lead line, up to three
// published tasks, and a task count.
function bindIndexFixtures(): void
{
    app()->instance(HelpArticleRenderer::class, new HelpArticleRenderer(base_path('tests/Fixtures/help')));
    app()->instance(HelpManifest::class, new HelpManifest([
        new HelpArticle('role-task', HelpSection::GettingStarted, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('open-task', HelpSection::GettingStarted, status: ArticleStatus::Published),
        new HelpArticle('link-fixture', HelpSection::Dashboard, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('figure-fixture', HelpSection::Scheduling, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('callout-fixture', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published),
        new HelpArticle('draft-task', HelpSection::Scheduling, status: ArticleStatus::Draft),
        new HelpArticle('raw-html-fixture', HelpSection::Scheduling, status: ArticleStatus::Published),
        new HelpArticle('headings-fixture', HelpSection::Scheduling, status: ArticleStatus::Published),
        new HelpArticle('extra-task', HelpSection::Scheduling, status: ArticleStatus::Published),
        new HelpArticle('draft-overview', HelpSection::Support, isOverview: true, status: ArticleStatus::Draft),
        new HelpArticle('support-task', HelpSection::Support, requires: ['support_operator'], status: ArticleStatus::Published),
    ]));
}

it('redirects a guest from the help index to login', function () {
    $this->get('/help')->assertRedirect('/login');
});

it('lists Getting started as the first card', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Index')
            ->where('locale', 'en')
            ->count('sections', 4)
            ->where('sections.0.key', 'getting-started')
            ->where('sections.0.overview', ['title' => 'Role task', 'href' => '/help/role-task'])
            ->where('sections.0.articles.0.title', 'Open task')
            ->where('sections.0.articles.0.href', '/help/open-task')
            ->where('sections.1.key', 'dashboard'));
});

it('gives each section card its overview, lead line and published task count', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections.1.overview', ['title' => 'Link fixture', 'href' => '/help/link-fixture'])
            ->where('sections.1.lead', 'Read Sign up for a shift next.')
            ->where('sections.1.count', 0)
            ->where('sections.1.articles', [])
            ->where('sections.2.key', 'scheduling')
            ->where('sections.2.lead', 'This article references a screenshot.')
            // Four published tasks; the draft is left out of the count.
            ->where('sections.2.count', 4));
});

it('lists at most three published task articles on a card, with their Required-role badge data', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help')
        ->assertInertia(fn (Assert $page) => $page
            ->count('sections.2.articles', 3)
            ->where('sections.2.articles.0', ['slug' => 'callout-fixture', 'title' => 'Callout fixture', 'requires' => ['scheduler', 'chair'], 'href' => '/help/callout-fixture'])
            ->where('sections.2.articles.1.slug', 'raw-html-fixture')
            ->where('sections.2.articles.1.requires', [])
            ->where('sections.2.articles.2.slug', 'headings-fixture'));
});

it('gives a section with a draft overview no lead line', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections.3.key', 'support')
            ->where('sections.3.lead', null)
            // The title still opens the overview by URL, like the section crumb.
            ->where('sections.3.overview.href', '/help/draft-overview')
            ->where('sections.3.count', 1)
            ->where('sections.3.articles.0.requires', ['support_operator']));
});

it('lists the index in French with French titles, leads and /fr/aide/ hrefs', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help/Index')
                ->where('locale', 'fr')
                ->where('sections.0.overview', ['title' => 'Tâche avec rôle', 'href' => '/fr/aide/role-task'])
                ->where('sections.0.articles.0.title', 'Tâche ouverte')
                ->where('sections.1.overview', ['title' => 'Lien fixture', 'href' => '/fr/aide/link-fixture'])
                ->where('sections.1.lead', "Lisez ensuite S'inscrire à un quart.")
                ->where('sections.2.articles.0.title', 'Fixture des encadrés')
                ->where('sections.2.articles.0.href', '/fr/aide/callout-fixture')
                ->where('sections.2.articles.0.requires', ['scheduler', 'chair']));
    });
});

it('carries the required roles on the article page', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/role-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->where('slug', 'role-task')
            ->where('requires', ['scheduler', 'chair']));
});

it('renders a draft by URL though it is absent from the index', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/draft-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->where('slug', 'draft-task')
            ->where('requires', []));
});

it('renders an article with its title, breadcrumb, and rendered body HTML', function () {
    $this->actingAs(Member::factory()->create())
        ->get('/help/change-your-language')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->where('slug', 'change-your-language')
            ->where('title', 'Change your language')
            ->where('breadcrumb.0', ['title' => 'Help', 'href' => '/help'])
            ->where('breadcrumb.1', ['title' => 'Getting started', 'href' => '/help#getting-started'])
            ->where('breadcrumb.2', ['title' => 'Change your language', 'href' => '/help/change-your-language'])
            ->where('html', fn (string $html) => str_contains($html, '<h2 id="') && str_contains($html, 'Switch your language')));
});

it('renders an article in French at /fr/aide/... with a French breadcrumb', function () {
    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/change-your-language')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help/Article')
                ->where('locale', 'fr')
                ->where('title', 'Changer votre langue')
                ->where('breadcrumb.0.title', 'Aide')
                ->where('breadcrumb.1.title', 'Pour commencer'));
    });
});

it('links a French article to the French articles it names', function () {
    // #618: a "What next" link resolves in the request's language, so the Member stays in French.
    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/sign-up-for-a-shift')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('html', fn (string $html) => str_contains($html, '<a href="/fr/aide/cancel-a-sign-up">Annuler une inscription</a>')));
    });
});

// #620: Previous and Next follow the manifest's published display order across the
// whole help centre. This fixture spans two sections, with a draft in each.
function bindNeighbourFixtures(): void
{
    app()->instance(HelpArticleRenderer::class, new HelpArticleRenderer(base_path('tests/Fixtures/help')));
    app()->instance(HelpManifest::class, new HelpManifest([
        new HelpArticle('role-task', HelpSection::GettingStarted, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('draft-task', HelpSection::GettingStarted, status: ArticleStatus::Draft),
        new HelpArticle('open-task', HelpSection::GettingStarted, status: ArticleStatus::Published),
        new HelpArticle('link-fixture', HelpSection::Dashboard, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('callout-fixture', HelpSection::Dashboard, status: ArticleStatus::Draft),
    ]));
}

it('links an article to its published neighbours, skipping drafts', function () {
    bindNeighbourFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/open-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('previous', ['title' => 'Role task', 'href' => '/help/role-task', 'section' => 'Getting started'])
            ->where('next', ['title' => 'Link fixture', 'href' => '/help/link-fixture', 'section' => 'Dashboard']));
});

it('gives the first article no Previous and the last no Next', function () {
    bindNeighbourFixtures();

    $this->actingAs(Member::factory()->create());

    $this->get('/help/role-task')
        ->assertInertia(fn (Assert $page) => $page
            ->where('previous', null)
            ->where('next.href', '/help/open-task'));

    $this->get('/help/link-fixture')
        ->assertInertia(fn (Assert $page) => $page
            ->where('previous', ['title' => 'Open task', 'href' => '/help/open-task', 'section' => 'Getting started'])
            ->where('next', null));
});

it('gives a draft opened by URL neither Previous nor Next', function () {
    bindNeighbourFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/draft-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('previous', null)
            ->where('next', null));
});

it('links French neighbours by French title and /fr/aide/ href', function () {
    bindNeighbourFixtures();

    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/open-task')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('previous', ['title' => 'Tâche avec rôle', 'href' => '/fr/aide/role-task', 'section' => 'Pour commencer'])
                ->where('next', ['title' => 'Lien fixture', 'href' => '/fr/aide/link-fixture', 'section' => 'Tableau de bord']));
    });
});

// #621: the "On this page" list — the article's level-two headings, in order, with
// ids the page links to.
function bindHeadingFixtures(): void
{
    app()->instance(HelpArticleRenderer::class, new HelpArticleRenderer(base_path('tests/Fixtures/help')));
    app()->instance(HelpManifest::class, new HelpManifest([
        new HelpArticle('headings-fixture', HelpSection::GettingStarted, isOverview: true, status: ArticleStatus::Published),
        new HelpArticle('open-task', HelpSection::GettingStarted, status: ArticleStatus::Published),
    ]));
}

it('carries the article headings in order with their ids', function () {
    bindHeadingFixtures();

    $this->actingAs(Member::factory()->create());

    $this->get('/help/headings-fixture')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->count('headings', 4)
            ->where('headings.0', ['text' => 'Before you start', 'id' => 'before-you-start'])
            ->where('headings.3', ['text' => 'Fix a mistake', 'id' => 'fix-a-mistake-2']));

    $this->get('/help/open-task')
        ->assertInertia(fn (Assert $page) => $page->where('headings', []));
});

it('carries French headings and ids on a French article', function () {
    bindHeadingFixtures();

    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/headings-fixture')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('headings.1', ['text' => "Ouvrir l'onglet « Quarts »", 'id' => 'ouvrir-longlet-quarts']));
    });
});

it('carries the Help topics tree with the current article marked', function () {
    // #619: published sections and articles only, overview first, tasks grouped by role.
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/open-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->count('topics', 1)
            ->where('topics.0.key', 'getting-started')
            ->where('topics.0.label', 'Getting started')
            ->where('topics.0.current', true)
            ->where('topics.0.overview', ['title' => 'Role task', 'href' => '/help/role-task', 'current' => false])
            ->count('topics.0.groups', 1)
            ->where('topics.0.groups.0.requires', [])
            ->where('topics.0.groups.0.articles', [
                ['slug' => 'open-task', 'title' => 'Open task', 'href' => '/help/open-task', 'current' => true],
            ]));
});

it('marks the overview as current on an overview article', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/role-task')
        ->assertInertia(fn (Assert $page) => $page
            ->where('topics.0.current', true)
            ->where('topics.0.overview.current', true)
            ->where('topics.0.groups.0.articles.0.current', false));
});

it('gives a draft opened by URL the Help topics tree with nothing marked', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/draft-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('topics.0.current', false)
            ->where('topics.0.overview.current', false)
            ->count('topics.0.groups.0.articles', 1)
            ->where('topics.0.groups.0.articles.0.current', false));
});

it('carries the Help topics tree in French with French titles and hrefs', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/open-task')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('topics.0.label', 'Pour commencer')
                ->where('topics.0.overview.title', 'Tâche avec rôle')
                ->where('topics.0.overview.href', '/fr/aide/role-task')
                ->where('topics.0.groups.0.articles.0.title', 'Tâche ouverte')
                ->where('topics.0.groups.0.articles.0.href', '/fr/aide/open-task'));
    });
});

it('lists the section articles on an overview, grouped by Required role, drafts left out', function () {
    // #622: no-role articles first, then each role set; the overview itself is not listed.
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/figure-fixture')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sectionArticles.label', 'Scheduling')
            ->count('sectionArticles.groups', 2)
            ->where('sectionArticles.groups.0.requires', [])
            ->where('sectionArticles.groups.0.articles', [
                ['slug' => 'raw-html-fixture', 'title' => 'Raw HTML fixture', 'href' => '/help/raw-html-fixture'],
                ['slug' => 'headings-fixture', 'title' => 'Headings fixture', 'href' => '/help/headings-fixture'],
                ['slug' => 'extra-task', 'title' => 'Extra task', 'href' => '/help/extra-task'],
            ])
            ->where('sectionArticles.groups.1.requires', ['scheduler', 'chair'])
            ->where('sectionArticles.groups.1.articles', [
                ['slug' => 'callout-fixture', 'title' => 'Callout fixture', 'href' => '/help/callout-fixture'],
            ]));
});

it('gives a task article no section articles list', function () {
    bindIndexFixtures();

    $this->actingAs(Member::factory()->create())
        ->get('/help/extra-task')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('sectionArticles', null));
});

it('lists the section articles in French with French titles and /fr/aide/ hrefs', function () {
    bindHelpFixtures();

    $this->actingAs(Member::factory()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/role-task')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sectionArticles.label', 'Pour commencer')
                ->where('sectionArticles.groups', [
                    ['requires' => [], 'articles' => [
                        ['slug' => 'open-task', 'title' => 'Tâche ouverte', 'href' => '/fr/aide/open-task'],
                    ]],
                ]));
    });
});

it('returns 404 for an unknown article slug', function () {
    $this->actingAs(Member::factory()->create())
        ->get('/help/does-not-exist')
        ->assertNotFound();
});

// #1267: an article about a tool that is off in production does not exist for readers there.
// These run on the real catalogue, where `renewing-your-membership` is the last article before
// the Support section.

const SUPPORT_SLUGS = ['support', 'use-the-role-switcher', 'return-to-yourself'];

dataset('readers', [
    'a Member' => [fn () => Member::factory()->create()],
    'a Support operator' => [fn () => Member::factory()->create(['support_operator' => true])],
    'super-tier' => [fn () => Member::factory()->superTier()->create()],
]);

it('leaves the Support section off the index and the topics list in production', function (Member $reader) {
    $this->app->detectEnvironment(fn () => 'production');
    $this->actingAs($reader);

    $this->get('/help')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections', fn ($sections) => $sections->isNotEmpty() && ! $sections->contains('key', 'support')));

    $this->get('/help/renewing-your-membership')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('topics', fn ($topics) => $topics->isNotEmpty() && ! $topics->contains('key', 'support'))
            ->where('next', null));
})->with('readers');

it('returns 404 for the Support articles in production, in both locales', function (Member $reader) {
    $this->app->detectEnvironment(fn () => 'production');
    $this->actingAs($reader);

    foreach (SUPPORT_SLUGS as $slug) {
        $this->get("/help/{$slug}")->assertNotFound();
    }

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/renewing-your-membership')->assertOk();

        foreach (SUPPORT_SLUGS as $slug) {
            $this->get("/fr/aide/{$slug}")->assertNotFound();
        }
    });
})->with('readers');

it('shows the Support section and opens its articles outside production', function () {
    $this->actingAs(Member::factory()->create());

    $this->get('/help')
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections', fn ($sections) => $sections->contains('key', 'support')));

    $this->get('/help/renewing-your-membership')
        ->assertInertia(fn (Assert $page) => $page->where('next.href', '/help/support'));

    foreach (SUPPORT_SLUGS as $slug) {
        $this->get("/help/{$slug}")->assertOk();
    }

    $this->withLocaleRoutes('fr', function () {
        foreach (SUPPORT_SLUGS as $slug) {
            $this->get("/fr/aide/{$slug}")->assertOk();
        }
    });
});
