<?php

return [

    // The nightly import's switch (ADR-0035 §4, spec #1114). True on Beta only: the scheduler
    // then runs `legacy:import` at 04:30. Everywhere else the schedule does nothing, and a
    // developer runs the command by hand against the local Legacy Docker database.
    'import_enabled' => (bool) env('LEGACY_IMPORT_ENABLED', false),

];
