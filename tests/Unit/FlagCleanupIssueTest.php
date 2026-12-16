<?php

use App\Support\Flags\Flag;
use Symfony\Component\Finder\Finder;

/*
 * Every Feature flag names its cleanup issue (ADR-0042 §12). This runs in CI with the rest of
 * the suite, so a flag class in app/Features with no cleanup issue, or one that is not a Flag
 * at all, fails the pull request.
 */

/**
 * The classes in this folder that are not a Flag naming a positive cleanup issue.
 *
 * @return list<string>
 */
function flagsWithoutCleanupIssue(string $path, string $namespace): array
{
    $missing = [];

    foreach ((new Finder)->files()->name('*.php')->depth(0)->in($path) as $file) {
        $class = $namespace.'\\'.$file->getBasename('.php');

        if (! is_subclass_of($class, Flag::class) || ($class::CLEANUP_ISSUE ?? 0) < 1) {
            $missing[] = $class;
        }
    }

    sort($missing);

    return $missing;
}

it('finds every flag in app/Features naming its cleanup issue', function () {
    expect(flagsWithoutCleanupIssue(dirname(__DIR__, 2).'/app/Features', 'App\\Features'))->toBe([]);
});

it('catches a flag that names no cleanup issue', function () {
    expect(flagsWithoutCleanupIssue(dirname(__DIR__).'/Fixtures/Flags', 'Tests\\Fixtures\\Flags'))
        ->toBe(['Tests\\Fixtures\\Flags\\FlagWithoutCleanupIssue']);
});
