<?php

use App\Enums\Category;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Member;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;

/*
 * Branded error pages (#1183): 403, 404 and 500 show the DMV logo and English then French copy,
 * in the maintenance page's style (#1155). They load no built assets, so a broken build or a
 * failed boot still gets a page. An Inertia visit that ends in one of them loads the full page
 * instead of Inertia's error modal.
 */

beforeEach(function () {
    // The debug screen replaces the 500 page; production runs with debug off.
    config(['app.debug' => false]);

    Route::middleware('web')->group(function () {
        Route::get('/test-abort-403', fn () => abort(403));
        Route::get('/test-policy-denial', fn () => throw new AuthorizationException);
        Route::get('/test-abort-404', fn () => abort(404));
        Route::get('/test-exception', fn () => throw new RuntimeException('Boom'));
        Route::post('/test-abort-403', fn () => abort(403));
    });
});

function assertBrandedErrorPage(string $html, int $code): void
{
    expect($html)
        ->toContain("Error {$code} <span aria-hidden=\"true\">·</span> <span lang=\"fr\">Erreur {$code}</span>")
        ->toContain('<svg')
        ->toContain('noindex')
        ->toContain('lang="fr"')
        ->toContain('Go to Dashboard')
        ->toContain('Aller au tableau de bord')
        ->toContain('href="'.route('home').'"')
        ->not->toContain('/build/')
        ->not->toContain('<script');
}

it('shows the branded 403 page for abort(403)', function () {
    $html = $this->get('/test-abort-403')->assertForbidden()->getContent();

    assertBrandedErrorPage($html, 403);
    expect($html)
        ->toContain('<title>You don’t have access to this page · Vous n’avez pas accès à cette page</title>')
        ->toContain('Your DMV account doesn’t include this page. If you think it should, please contact the DMV office.')
        ->toContain('Vous n’avez pas accès à cette page')
        ->toContain('Votre compte du DMV ne donne pas accès à cette page. Si vous croyez que c’est une erreur, veuillez communiquer avec le bureau du DMV.')
        ->not->toContain('Réessayer');
});

it('shows the 403 page for a policy denial', function () {
    $html = $this->get('/test-policy-denial')->assertForbidden()->getContent();

    assertBrandedErrorPage($html, 403);
    expect($html)->toContain('You don’t have access to this page');
});

it('shows the branded 404 page for abort(404) and for an unknown URL', function (string $url) {
    $html = $this->get($url)->assertNotFound()->getContent();

    assertBrandedErrorPage($html, 404);
    expect($html)
        ->toContain('<title>We can’t find that page · Nous ne trouvons pas cette page</title>')
        ->toContain('The link may be out of date, or the page may have moved.')
        ->toContain('Nous ne trouvons pas cette page')
        ->toContain('Le lien est peut-être périmé, ou la page a été déplacée.');
})->with(['/test-abort-404', '/no-such-page-anywhere']);

it('shows the branded 500 page with Try again for an unhandled exception', function () {
    $html = $this->get('/test-exception')->assertInternalServerError()->getContent();

    assertBrandedErrorPage($html, 500);
    expect($html)
        ->toContain('<title>Something went wrong · Un problème est survenu</title>')
        ->toContain('<h1>Something went wrong</h1>')
        ->toContain('<h1>Un problème est survenu</h1>')
        ->toContain('Something went wrong on our end. Please try again in a few minutes. If it keeps happening, please let the DMV office know.')
        ->toContain('Un problème est survenu de notre côté. Veuillez réessayer dans quelques minutes. Si le problème persiste, veuillez en aviser le bureau du DMV.')
        ->toContain('Try again')
        ->toContain('Réessayer')
        ->toContain('href=""')
        ->not->toContain('Boom');
});

it('shows the 403 page to a tier None Member on an Officer page', function () {
    $donor = Member::factory()->category(Category::Donor)->create();

    $html = $this->actingAs($donor)->get(route('officer.reports'))->assertForbidden()->getContent();

    assertBrandedErrorPage($html, 403);
});

function inertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())];
}

it('sends an Inertia GET that ends in an error to the full page', function (string $url) {
    $this->withHeaders(inertiaHeaders())
        ->get($url)
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url($url));
})->with(['/test-abort-403', '/test-policy-denial', '/test-abort-404', '/no-such-page-anywhere', '/test-exception']);

it('leaves Inertia writes and JSON requests as they are', function () {
    $this->withHeaders(inertiaHeaders())
        ->post('/test-abort-403')
        ->assertForbidden()
        ->assertHeaderMissing('X-Inertia-Location');

    $this->flushHeaders()->getJson('/test-abort-403')
        ->assertForbidden()
        ->assertJsonStructure(['message']);
});
