<?php

namespace App\Features;

use App\Support\Flags\Flag;

/**
 * Hides Officer Tools › Communications (spec #1158, ADR-0043): the page, its rail row and its
 * write routes, and the Flash Message dialog. Off, the routes answer 404 and the row is gone.
 */
class Communications extends Flag
{
    public string $name = 'communications';

    public const ?int CLEANUP_ISSUE = 1165;
}
