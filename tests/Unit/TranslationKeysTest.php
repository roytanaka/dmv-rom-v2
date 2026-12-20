<?php

use Symfony\Component\Finder\Finder;

/*
 * The two languages stay in step (ADR-0004): every key in lang/en is in lang/fr and back, and
 * every key the code asks for by its full name exists. A missing key shows its own name on
 * screen. Keys built from parts ("audience.{$reason}") are out of reach of this check.
 */

/**
 * The translation files of one locale, each under its name.
 *
 * @return array<string, array<string, mixed>>
 */
function langCatalogue(string $path): array
{
    $catalogue = [];

    foreach ((new Finder)->files()->name('*.php')->depth(0)->in($path) as $file) {
        $catalogue[$file->getBasename('.php')] = require $file->getPathname();
    }

    return $catalogue;
}

/**
 * Every full key in a catalogue, such as "nav.personal.calendar".
 *
 * @param  array<string, mixed>  $lines
 * @return list<string>
 */
function langKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $line) {
        $keys = is_array($line) && $line !== []
            ? [...$keys, ...langKeys($line, "{$prefix}{$key}.")]
            : [...$keys, "{$prefix}{$key}"];
    }

    return $keys;
}

/**
 * The full translation keys written out in a piece of PHP, Vue or TypeScript.
 *
 * @return list<string>
 */
function translationKeysIn(string $source): array
{
    preg_match_all(
        '/(?<![\w])(?:__|trans|trans_choice|transChoice|wTrans|wTransChoice|\$t|\$tChoice|Lang::get)\(\s*([\'"`])([a-z_]+\.[\w.\-]+)\1\s*[,)]/',
        $source,
        $matches,
    );

    return $matches[2];
}

/**
 * Whether a key leads to a line, or to a group of lines, in the catalogue.
 *
 * @param  array<string, mixed>  $catalogue
 */
function langHas(array $catalogue, string $key): bool
{
    foreach (explode('.', $key) as $part) {
        if (! is_array($catalogue) || ! array_key_exists($part, $catalogue)) {
            return false;
        }

        $catalogue = $catalogue[$part];
    }

    return true;
}

it('has the same keys in English and French', function () {
    $root = dirname(__DIR__, 2).'/lang';
    $english = langKeys(langCatalogue("{$root}/en"));
    $french = langKeys(langCatalogue("{$root}/fr"));

    expect($english)->not->toBeEmpty()
        ->and(array_values(array_diff($english, $french)))->toBe([], 'In lang/en, missing from lang/fr')
        ->and(array_values(array_diff($french, $english)))->toBe([], 'In lang/fr, missing from lang/en');
});

it('has a line for every key the code asks for', function () {
    $root = dirname(__DIR__, 2);
    // Laravel ships its own validation and password lines; lang/en need not repeat them. A
    // lang/en file overrides single lines of the framework's file, as Laravel's loader does.
    $catalogue = array_replace_recursive(
        langCatalogue("{$root}/vendor/laravel/framework/src/Illuminate/Translation/lang/en"),
        langCatalogue("{$root}/lang/en"),
    );

    $files = (new Finder)->files()
        ->name(['*.php', '*.vue', '*.ts'])->notName(['*.test.ts', '*.spec.ts'])
        ->in(["{$root}/app", "{$root}/routes", "{$root}/resources/js", "{$root}/resources/views"]);

    $found = 0;
    $missing = [];

    foreach ($files as $file) {
        foreach (translationKeysIn($file->getContents()) as $key) {
            $found++;

            if (! langHas($catalogue, $key)) {
                $missing[] = "{$key} in {$file->getRelativePathname()}";
            }
        }
    }

    expect($found)->toBeGreaterThan(1000)
        ->and($missing)->toBe([]);
});

it('reads keys from PHP, Vue and TypeScript, and leaves built keys alone', function () {
    $source = <<<'CODE'
        __('nav.home'); trans("auth.failed", ['x' => 1]); {{ $t('group.tabs.news') }}
        trans(
            'hours.title',
        );
        trans(`audience.${reason}`); __('audience.'.$reason); other__('not.this');
        CODE;

    expect(translationKeysIn($source))->toBe(['nav.home', 'auth.failed', 'group.tabs.news', 'hours.title']);
});
