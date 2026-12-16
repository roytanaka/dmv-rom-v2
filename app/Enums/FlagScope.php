<?php

namespace App\Enums;

/**
 * Whom a Feature flag switch is for (ADR-0042 §10, §11): everyone, named Members, or the
 * Members of named Groups. The value is stored as the `scope` of each switch-log row.
 */
enum FlagScope: string
{
    case Everyone = 'everyone';
    case Members = 'members';
    case Groups = 'groups';
}
