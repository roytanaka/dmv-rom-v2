<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// Regression guard for issue #120: the deploy script must use the
// locale-aware route cache commands. Stock `route:cache` only registers the
// default locale at cache-build time, so every `/fr/` route 404s on the
// deployed server (mcamara/laravel-localization). This footgun already
// shipped once — keep it from coming back.
class DeployScriptTest extends TestCase
{
    private function deployScript(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/scripts/deploy.sh');
    }

    public function test_deploy_script_uses_locale_aware_route_cache(): void
    {
        $script = $this->deployScript();

        $this->assertStringContainsString('route:trans:cache', $script);
        $this->assertStringContainsString('route:trans:clear', $script);
    }

    public function test_deploy_script_has_no_bare_route_cache_command(): void
    {
        $script = $this->deployScript();

        // Match a `route:cache`/`route:clear` invocation that is NOT the
        // locale-aware `route:trans:cache`/`route:trans:clear` form.
        $this->assertDoesNotMatchRegularExpression(
            '/route:(?!trans:)(cache|clear)/',
            $script,
            'scripts/deploy.sh uses stock route:cache/route:clear — use route:trans:cache/route:trans:clear (#120).',
        );
    }

    // Tester feedback (#676, ADR-0029 §1): the staging deploy migrates the feedback
    // database with a plain migrate, never a fresh, and production does not touch it.
    public function test_staging_migrates_the_feedback_database_without_resetting_it(): void
    {
        $script = $this->deployScript();
        $migrate = 'migrate --database=feedback --path=database/migrations/feedback --force';

        $this->assertStringContainsString($migrate, $script);
        $this->assertLessThan(
            strpos($script, 'Step 3: detect pending migrations'),
            strpos($script, $migrate),
            'The feedback migrate must sit in the staging branch, not the production one.',
        );
        $this->assertStringNotContainsString('feedback', substr($script, strpos($script, 'Step 3: detect pending migrations')));
        $this->assertDoesNotMatchRegularExpression('/migrate:(fresh|refresh|reset)[^\n]*feedback/', $script);
    }

    // Staging keeps "Remember me" across a reseed (#1022): the feedback migrate runs first so
    // the saved-token table exists, then save, reseed, restore. Production never calls them.
    public function test_staging_saves_remember_tokens_around_the_reseed(): void
    {
        $script = $this->deployScript();
        $production = strpos($script, 'Step 3: detect pending migrations');
        $at = fn (string $needle) => strpos($script, $needle);

        $this->assertLessThan($at('$ARTISAN remember-tokens:save'), $at('$ARTISAN migrate --database=feedback'));
        $this->assertLessThan($at('$ARTISAN migrate:fresh --seed --force'), $at('$ARTISAN remember-tokens:save'));
        $this->assertLessThan($at('$ARTISAN remember-tokens:restore'), $at('$ARTISAN migrate:fresh --seed --force'));
        $this->assertLessThan($production, $at('$ARTISAN remember-tokens:restore'));
        $this->assertStringNotContainsString('remember-tokens', substr($script, $production));
    }

    // Maintenance page (#1155): both paths go down behind the branded page, which reloads
    // itself. No bypass secret: the repo and its Actions logs are public.
    public function test_both_paths_go_down_behind_the_branded_maintenance_page(): void
    {
        $script = $this->deployScript();
        $production = strpos($script, 'Step 3: detect pending migrations');
        $down = '$ARTISAN down --render="errors::503" --retry=60 --refresh=30';

        $this->assertStringContainsString($down, substr($script, 0, $production));
        $this->assertStringContainsString($down, substr($script, $production));
        $this->assertDoesNotMatchRegularExpression('/\$ARTISAN down(?! --render="errors::503")/', $script);
        $this->assertDoesNotMatchRegularExpression('/\$ARTISAN down[^\n]*secret/', $script);
    }

    // The Version (#1089, ADR-0042 §15): the workflow passes it and the script writes it to
    // version.json with the commit and deploy time. Run for real in a scratch directory with
    // `true` standing in for PHP and Composer, so no artisan or composer step does anything.
    private function runDeploy(string ...$args): array
    {
        $dir = sys_get_temp_dir().'/deploy-script-test-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $command = 'cd '.escapeshellarg($dir).' && PHP_BIN=true COMPOSER_BIN=true bash '
            .escapeshellarg(dirname(__DIR__, 2).'/scripts/deploy.sh').' '
            .implode(' ', array_map('escapeshellarg', $args)).' 2>&1';
        exec($command, $output, $status);
        $file = $dir.'/version.json';
        $version = null;
        if (is_file($file)) {
            $version = json_decode(file_get_contents($file), true);
            unlink($file);
        }
        rmdir($dir);

        return [$status, $version];
    }

    public function test_staging_writes_the_version_the_workflow_passed(): void
    {
        [$status, $version] = $this->runDeploy('staging', 'a2b699e1f0b9d2c3a4b5c6d7e8f90a1b2c3d4e5f', '2026-12-16T14:05:00Z', '0.0.0');

        $this->assertSame(0, $status);
        $this->assertSame([
            'version' => '0.0.0',
            'commit' => 'a2b699e1f0b9d2c3a4b5c6d7e8f90a1b2c3d4e5f',
            'deployed_at' => '2026-12-16T14:05:00Z',
        ], $version);
    }

    public function test_it_refuses_a_missing_or_malformed_version(): void
    {
        foreach ([[], ['v0.4.1'], ['0.4']] as $version) {
            [$status, $written] = $this->runDeploy('production', 'a2b699e', '2026-12-16T14:05:00Z', ...$version);

            $this->assertSame(2, $status);
            $this->assertNull($written);
        }
    }

    // Atomic releases (#1090): production runs from a fresh releases/<name> folder, links
    // the shared .env and storage into it, switches `current` to it, and keeps the live
    // release plus the two newest others. Run for real with `true` standing in for PHP and
    // Composer, so `migrate:status` reports nothing pending and no artisan step does anything.
    public function test_production_links_shared_switches_current_and_keeps_three_releases(): void
    {
        $base = sys_get_temp_dir().'/deploy-release-test-'.bin2hex(random_bytes(4));
        mkdir($base.'/shared/storage', 0777, true);
        file_put_contents($base.'/shared/.env', "APP_ENV=production\n");
        foreach (['0.1.0-aaaaaaa' => '-4 days', '0.1.1-bbbbbbb' => '-3 days', '0.1.2-ccccccc' => '-2 days', '0.2.0-ddddddd' => '-1 day'] as $name => $age) {
            mkdir($base.'/releases/'.$name.'/storage', 0777, true);
            touch($base.'/releases/'.$name, strtotime($age));
        }
        symlink('releases/0.1.2-ccccccc', $base.'/current');
        $release = $base.'/releases/0.2.0-ddddddd';

        $command = 'cd '.escapeshellarg($release).' && PHP_BIN=true COMPOSER_BIN=true bash '
            .escapeshellarg(dirname(__DIR__, 2).'/scripts/deploy.sh')
            .' production a2b699e 2026-12-20T17:00:00Z 0.2.0 2>&1';
        exec($command, $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame('releases/0.2.0-ddddddd', readlink($base.'/current'));
        $this->assertSame('../../shared/.env', readlink($release.'/.env'));
        $this->assertSame('../../shared/storage', readlink($release.'/storage'));
        $this->assertSame('0.2.0', json_decode(file_get_contents($release.'/version.json'), true)['version']);
        $this->assertFileDoesNotExist($base.'/releases/0.1.0-aaaaaaa');
        $this->assertDirectoryExists($base.'/releases/0.1.1-bbbbbbb');
        $this->assertDirectoryExists($base.'/releases/0.1.2-ccccccc');

        // Deploying the live release again is refused before anything changes.
        exec($command, $output, $status);
        $this->assertSame(2, $status);

        exec('rm -rf '.escapeshellarg($base));
    }
}
