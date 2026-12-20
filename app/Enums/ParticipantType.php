<?php

namespace App\Enums;

/**
 * What a meeting Participant entry names (ADR-0044 §2): a whole Group (its own roster in
 * present standing; the root DMV Group means every Member), a Group's Executive (every
 * membership holding a Role there), or one named Member.
 *
 * Backed string enum: the stored value is the snake_case case value.
 */
enum ParticipantType: string
{
    case Group = 'group';
    case Executive = 'executive';
    case Member = 'member';
}
