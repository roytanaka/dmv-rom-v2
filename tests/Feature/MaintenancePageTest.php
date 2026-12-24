<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * Branded maintenance page (#1155). scripts/deploy.sh runs `artisan down --render="errors::503"`
 * around the staging reseed and pending production migrations. The page is pre-rendered and
 * served before the framework boots, so it must not load any /build/ asset. The visitor's locale is unknown then, so it shows English and French.
 */

// `down` writes a file in storage, and the parallel test processes share that folder: a request
// in another process would get a 503. So these tests go down in a storage folder of their own.
beforeEach(function () {
    $this->storage = sys_get_temp_dir().'/dmv-maintenance-'.Str::uuid();
    File::ensureDirectoryExists($this->storage.'/framework');
    $this->app->useStoragePath($this->storage);
});

afterEach(function () {
    File::deleteDirectory($this->storage);
});

function assertBrandedMaintenancePage(string $html): void
{
    expect($html)
        ->toContain('We’ll be back shortly!')
        ->toContain('We’re making improvements for our DMV volunteers. Please try again in a few minutes.')
        ->toContain('Nous serons de retour sous peu!')
        ->toContain('Nous apportons des améliorations pour nos bénévoles du DMV. Veuillez réessayer dans quelques minutes.')
        ->toContain('Try again')
        ->toContain('Réessayer')
        ->toContain('lang="fr"')
        ->toContain('<svg')
        ->toContain('noindex')
        ->not->toContain('/build/')
        ->not->toContain('<script type="module"');
}

it('shows the branded bilingual page while the app is down for a deploy', function () {
    Artisan::call('down', ['--render' => 'errors::503', '--retry' => 60, '--refresh' => 30]);

    $response = $this->get('/');

    $response->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertHeader('Refresh', '30');

    assertBrandedMaintenancePage($response->getContent());
});

it('pre-renders a self-contained page that needs no built assets', function () {
    Artisan::call('down', ['--render' => 'errors::503']);

    // The rest of the suite, in the other processes, stays up.
    expect(base_path('storage/framework/down'))->not->toBeFile();

    // The HTML public/index.php serves before the framework boots.
    $template = json_decode(file_get_contents(storage_path('framework/down')), true)['template'];

    assertBrandedMaintenancePage($template);
});

it('renders the same page for abort(503)', function () {
    Route::get('/test-abort-503', fn () => abort(503));

    $response = $this->get('/test-abort-503');

    $response->assertStatus(503);
    assertBrandedMaintenancePage($response->getContent());
});
