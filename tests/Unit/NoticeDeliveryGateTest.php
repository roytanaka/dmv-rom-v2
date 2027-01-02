<?php

use Symfony\Component\Finder\Finder;

/*
 * The Beta mail-off switch holds every Notice (#1281, ADR-0035 §6, ADR-0038 Beta). The switch is
 * checked in one place, NoticeDelivery, so a Notice writer cannot skip it: this test fails when
 * any other file in app/ writes a Notice Delivery itself.
 */

it('writes every Notice Delivery through NoticeDelivery, where the Beta switch is checked', function () {
    $root = dirname(__DIR__, 2);
    $files = (new Finder)->files()->name('*.php')->in("{$root}/app");

    $writers = [];

    foreach ($files as $file) {
        if (preg_match("/['\"]kind['\"]\s*=>\s*DeliveryKind::Notice\b/", $file->getContents()) === 1) {
            $writers[] = $file->getRelativePathname();
        }
    }

    expect($writers)->toBe(['Support/Notices/NoticeDelivery.php']);
});
