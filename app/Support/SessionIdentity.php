<?php

namespace App\Support;

use App\Http\Middleware\EnsureSessionIdentity;
use App\Models\Member;
use Illuminate\Contracts\Session\Session;

/**
 * Who a session belongs to, saved as the Member's id and email (#1022). Staging keeps sessions
 * across a reseed, and the reseed can put a different person under the same id; the email tells
 * them apart. {@see EnsureSessionIdentity} confirms it on each request.
 *
 * Two slots: the signed-in Member, and during an impersonation the support operator behind it.
 */
final class SessionIdentity
{
    /** The signed-in Member (a Persona, while impersonating). */
    public const MEMBER = 'signed_in_member';

    /** The support operator behind an impersonation. */
    public const OPERATOR = 'impersonator';

    public static function save(Session $session, string $slot, Member $member): void
    {
        self::put($session, $slot, $member->getKey(), $member->email);
    }

    /**
     * Whether the Member with this id is still the person the slot was saved for: same email,
     * and an email at all. A slot saved for another id, or never, comes from a sign-in that did
     * not save it (a session opened before #1022, or a test's actingAs); it is saved now and
     * confirmed.
     */
    public static function confirm(Session $session, string $slot, int|string $id, ?string $email): bool
    {
        $saved = $session->get($slot);

        if ((string) ($saved['id'] ?? '') !== (string) $id) {
            self::put($session, $slot, $id, $email);

            return true;
        }

        return $email !== null && $saved['email'] === $email;
    }

    private static function put(Session $session, string $slot, int|string $id, ?string $email): void
    {
        $session->put($slot, ['id' => $id, 'email' => $email]);
    }
}
