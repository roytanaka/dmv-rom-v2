<?php

use Symfony\Component\Finder\Finder;

/*
 * Two database rules from CLAUDE.md. Only migrations and the legacy import (app/Legacy/) write
 * raw SQL; the rest uses Eloquent. Only the legacy import reads the `legacy` connection
 * (ADR-0035).
 */

/**
 * The raw SQL calls and uses of the `legacy` connection in a piece of PHP.
 *
 * @return list<string>
 */
function forbiddenDatabaseCalls(string $source): array
{
    $rules = [
        '/\bDB::(?:raw|select|selectOne|scalar|statement|unprepared|affectingStatement|insert|update|delete|cursor)\(/',
        '/->(?:select|where|orWhere|having|orHaving|orderBy|groupBy|from)Raw\(/',
        '/->(?:raw|statement|unprepared|affectingStatement)\(/',
        '/\bnew Expression\(/',
        '/\b(?:connection|on|setConnection)\(\s*[\'"]legacy[\'"]/',
        '/\$connection\s*=\s*[\'"]legacy[\'"]/',
    ];
    $calls = [];

    foreach ($rules as $rule) {
        preg_match_all($rule, $source, $matches);
        $calls = [...$calls, ...$matches[0]];
    }

    return $calls;
}

it('writes no raw SQL and reads no legacy connection outside the legacy import', function () {
    $root = dirname(__DIR__, 2);
    $files = (new Finder)->files()->name('*.php')
        ->in(["{$root}/app", "{$root}/routes", "{$root}/database/seeders", "{$root}/database/factories"])
        ->notPath('/^Legacy\//');

    $found = [];

    foreach ($files as $file) {
        foreach (forbiddenDatabaseCalls($file->getContents()) as $call) {
            $found[] = "{$call} in {$file->getRelativePathname()}";
        }
    }

    expect(iterator_count($files))->toBeGreaterThan(100)
        ->and($found)->toBe([]);
});

it('catches each forbidden call', function (string $code) {
    expect(forbiddenDatabaseCalls($code))->toHaveCount(1);
})->with([
    "DB::select('select 1')",
    "DB::raw('count(*)')",
    "\$query->whereRaw('1 = 1')",
    "\$query->orderByRaw('name')",
    "DB::connection('feedback')->statement('drop table x')",
    "DB::connection('legacy')->table('dmv_members')",
    "Member::on('legacy')",
    "protected \$connection = 'legacy';",
]);

it('allows the query builder and the feedback connection', function (string $code) {
    expect(forbiddenDatabaseCalls($code))->toBe([]);
})->with([
    'DB::transaction(fn () => null)',
    "DB::table('object_sign_up')->upsert(\$rows, ['id'])",
    "DB::connection('feedback')->transaction(fn () => null)",
    '$query->select(\'id\')->where(\'id\', 1)->update([\'name\' => \'x\'])',
]);
