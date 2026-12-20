<?php

// Footer chrome (English). The institutional copy the footer shows — land
// acknowledgement, inclusion statement, department name — lives in institutional.php
// (its own namespace, excluded from machine translation). This file holds only the
// footer's own structural strings: the copyright line and the app version. Mirrors
// lang/fr/footer.php.
return [
    // :start/:current are the copyright year range (computed at render); :org is the
    // department name, pulled from institutional.php so it stays English in both locales.
    'copyright' => '© :start–:current :org',
    // The deployed version (#673, #1089): :version is the Version, such as 0.4.1 (staging adds
    // the short commit, 0.4.1+a2b699e); :date is the deploy time, labelled so it doesn't read
    // as the current date (#1223).
    'version' => 'Version :version · Last updated: :date',
    // Local development has no deployed version.
    'version_dev' => 'Version dev',
];
