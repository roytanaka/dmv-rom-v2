<?php

return [

    // The nightly import's switch (ADR-0035 §4, spec #1114). True on Beta only: the scheduler
    // then runs `legacy:import` at 04:30. Everywhere else the schedule does nothing, and a
    // developer runs the command by hand against the local Legacy Docker database.
    'import_enabled' => (bool) env('LEGACY_IMPORT_ENABLED', false),

    // Legacy's web root, the folder that holds `res/` (#1127). Legacy's document rows name
    // their files relative to it (`res/docent/docs/...`); after a committed run the import
    // copies each one v2 doesn't have yet to the private disk. The Member photos (#1146) are
    // under it too, and go to the public disk. Read only. Null: no copy.
    'files_path' => env('LEGACY_FILES_PATH'),

];
