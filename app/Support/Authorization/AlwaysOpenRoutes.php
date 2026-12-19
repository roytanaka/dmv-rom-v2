<?php

namespace App\Support\Authorization;

/**
 * The routes no page gate closes to a signed-in Member: Set password and saving it, sign-out, and
 * a support operator's way back from a Persona (ADR-0009). Both EnsurePasswordIsChosen (#1177) and
 * the tier None page rule ({@see NoneTierPages}, #1176) leave them open, from this one list, so
 * neither gate can trap a Member the other sends there.
 */
final class AlwaysOpenRoutes
{
    /** @var list<string> */
    public const NAMES = ['set-password', 'set-password.update', 'logout', 'impersonation.stop'];
}
