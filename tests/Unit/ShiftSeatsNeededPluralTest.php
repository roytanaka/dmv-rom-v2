<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;

/*
 * The Shift card's "N needed" label beside Sign up (#969): one free seat reads in the
 * singular. The front end reads the string through laravel-vue-i18n's `transChoice`, which
 * follows Laravel's plural syntax, so the translator here is the reference.
 */
it('reads one free seat in the singular and more in the plural', function (string $locale, int $count, string $expected) {
    $translator = new Translator(new FileLoader(new Filesystem, dirname(__DIR__, 2).'/lang'), $locale);

    expect($translator->choice('group.scheduling_panel.agenda.sign_up.needed', $count, ['count' => $count]))
        ->toBe($expected);
})->with([
    ['en', 1, '1 needed'],
    ['en', 2, '2 needed'],
    ['fr', 1, '1 place à pourvoir'],
    ['fr', 2, '2 places à pourvoir'],
]);
