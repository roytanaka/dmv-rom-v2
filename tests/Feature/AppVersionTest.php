<?php

use App\Models\Member;
use App\Support\AppVersion;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * App version in the footer (#673, #1089, ADR-0042 §15). scripts/deploy.sh writes
 * version.json with the Version the deploy workflow passed, the commit and the deploy
 * time; config reads it. Production reports the Version; staging, which runs ahead of
 * every Release, reports the Version plus the short commit. With no version file (local
 * development) the prop is null and nothing breaks.
 */

function deployedVersion(string $version = '0.4.1'): array
{
    return [
        'version' => $version,
        'commit' => 'a2b699e1f0b9d2c3a4b5c6d7e8f90a1b2c3d4e5f',
        'deployed_at' => '2026-09-26T14:05:00Z',
    ];
}

it('reports the Version alone on production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.version' => deployedVersion()]);
    $this->actingAs(Member::factory()->create());

    expect(AppVersion::label())->toBe('0.4.1');

    $this->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('appVersion.version', '0.4.1')
            ->where('appVersion.deployedAt', '2026-09-26T14:05:00Z'));
});

it('reports the Version plus the short commit on staging', function () {
    app()->detectEnvironment(fn () => 'staging');
    config(['app.version' => deployedVersion()]);
    $this->actingAs(Member::factory()->create());

    expect(AppVersion::label())->toBe('0.4.1+a2b699e');

    $this->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('appVersion.version', '0.4.1+a2b699e')
            ->where('appVersion.deployedAt', '2026-09-26T14:05:00Z'));
});

it('reports 0.0.0 plus the commit on staging before the first Release', function () {
    app()->detectEnvironment(fn () => 'staging');
    config(['app.version' => deployedVersion('0.0.0')]);

    expect(AppVersion::label())->toBe('0.0.0+a2b699e');
});

it('shares a null version and renders when no version file exists', function () {
    config(['app.version' => null]);
    $this->actingAs(Member::factory()->create());

    expect(AppVersion::label())->toBeNull();

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appVersion', null));
});
