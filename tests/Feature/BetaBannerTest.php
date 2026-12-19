<?php

use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

// The Beta banner (#1178, spec #1175, ADR-0035 §6). The Beta mail switch turns it on, so
// Beta has one switch. Every page carries it, the sign-in pages too; it cannot be closed,
// so the page receives no way to hide it, only the link to the Beta FAQ in its own language.

it('shows the banner on a signed-in page, linking the Beta FAQ', function () {
    config(['mail.daily_pass_off' => true]);

    $this->actingAs(Member::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('betaBanner', ['faqHref' => '/help/beta-faq']));
});

it('shows the banner on the sign-in, forgot-password and reset pages', function (string $url) {
    config(['mail.daily_pass_off' => true]);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('betaBanner', ['faqHref' => '/help/beta-faq']));
})->with([
    'sign-in' => '/login',
    'forgot password' => '/forgot-password',
    'reset' => '/reset-password/some-token',
]);

it('shows the banner on Set password', function () {
    config(['mail.daily_pass_off' => true]);

    $this->actingAs(Member::factory()->firstSignIn()->create())
        ->get('/set-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/SetPassword')
            ->where('betaBanner', ['faqHref' => '/help/beta-faq']));
});

it('links the French Beta FAQ from a French page', function () {
    config(['mail.daily_pass_off' => true]);

    $this->withLocaleRoutes('fr', function () {
        $this->actingAs(Member::factory()->create())
            ->get('/fr/tableau-de-bord')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fr')
                ->where('betaBanner', ['faqHref' => '/fr/aide/beta-faq']));
    });
});

it('shows no banner with the switch off', function () {
    config(['mail.daily_pass_off' => false]);

    $this->actingAs(Member::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('betaBanner', null));

    auth()->logout();

    $this->get('/login')
        ->assertInertia(fn (Assert $page) => $page->where('betaBanner', null));
});

// The Beta FAQ is the one help article a guest can read (ADR-0035 §6, the exception to
// ADR-0025 §1), so a Member stuck at the sign-in page can still find help.

it('lets a guest read the Beta FAQ', function () {
    $this->get('/help/beta-faq')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->where('slug', 'beta-faq')
            ->where('title', 'Beta questions and answers'));
});

it('gives a guest the Beta FAQ alone, without the help centre around it', function () {
    $this->get('/help/beta-faq')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->has('html')
            ->missing('topics')
            ->missing('breadcrumb')
            ->missing('previous')
            ->missing('next')
            ->missing('sectionArticles'));
});

it('lets a guest read the Beta FAQ in French', function () {
    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/beta-faq')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help/Article')
                ->where('locale', 'fr')
                ->where('title', 'Questions et réponses sur la version bêta'));
    });
});

it('still sends a guest to sign in for every other help article', function () {
    $this->get('/help/change-your-language')->assertRedirect('/login');
    $this->get('/help')->assertRedirect('/login');

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/aide/change-your-language')->assertRedirect('/login');
    });
});

// The banner's "Read more" works on Set password too (#1178): a Member with no password may open
// the Beta FAQ, but every other help page still sends them back to Set password.

it('lets a Member with no password read the Beta FAQ from Set password', function () {
    $this->actingAs(Member::factory()->firstSignIn()->create());

    $this->get('/help/beta-faq')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/Article')
            ->where('slug', 'beta-faq'));

    $this->get('/help/change-your-language')->assertRedirect(route('set-password'));
    $this->get('/help')->assertRedirect(route('set-password'));
});
