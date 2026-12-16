<?php

namespace App\Enums;

/**
 * An Object's status (ADR-0039 §3a, GLOSSARY **Object status**) — whether it can be picked now.
 * Replaces the old active flag, which ran "out for repair" and "gone for good" together.
 *
 * - `available` — listed, and a Member can reserve it.
 * - `unavailable` — out of rotation for a while (broken, at conservation). Still listed with a
 *   badge and shown disabled in the picker; the Object's comment says why.
 * - `archived` — off the list for good, restorable by an officer. Past Sign-ups keep its name.
 *
 * An Object is never deleted. Backed string enum: the stored value is the snake_case case value.
 */
enum ObjectStatus: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    case Archived = 'archived';

    /**
     * The statuses Members see listed on the Objects tab and in the picker: every one but Archived.
     *
     * @return list<self>
     */
    public static function listed(): array
    {
        return [self::Available, self::Unavailable];
    }
}
