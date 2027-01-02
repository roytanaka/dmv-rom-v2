<?php

use Symfony\Component\Finder\Finder;

/*
 * The Beta mail-off switch holds every Notice (#1281, ADR-0035 §6, ADR-0038 Beta). The switch is
 * checked in one place, NoticeDelivery, so a Notice writer cannot skip it: this test fails when
 * any other file in app/ names the Notice kind in code. Comments are left out, and the Drain may
 * read the kind to build the mail.
 */

/** The PHP source with its comments and docblocks taken out. */
function codeWithoutComments(string $source): string
{
    return collect(PhpToken::tokenize($source))
        ->reject(fn (PhpToken $token): bool => $token->is([T_COMMENT, T_DOC_COMMENT]))
        ->map(fn (PhpToken $token): string => $token->text)
        ->implode('');
}

it('writes every Notice Delivery through NoticeDelivery, where the Beta switch is checked', function () {
    $root = dirname(__DIR__, 2);
    $files = (new Finder)->files()->name('*.php')->in("{$root}/app");

    $users = [];

    foreach ($files as $file) {
        if (preg_match('/DeliveryKind::Notice\b/', codeWithoutComments($file->getContents())) === 1) {
            $users[] = $file->getRelativePathname();
        }
    }

    sort($users);

    expect($users)->toBe(['Console/Commands/DrainDeliveries.php', 'Support/Notices/NoticeDelivery.php']);
});

it('catches the Notice kind in code but not in a comment', function () {
    expect(codeWithoutComments("<?php\n// DeliveryKind::Notice\n/** {@see DeliveryKind::Notice} */\n\$a = 1;"))
        ->not->toContain('DeliveryKind::Notice')
        ->and(codeWithoutComments("<?php\nDelivery::create(['kind' => DeliveryKind::Notice]);"))
        ->toContain('DeliveryKind::Notice');
});
