<?php

namespace App\Enums;

/**
 * The two Audiences a News **Post** may go to (ADR-0040, GLOSSARY "Post"): All Members, or one
 * Group's Whole Group (that Group's own members, not its sub-groups). The names reuse the
 * Broadcast Audiences; Posts use no other Audience.
 *
 * Backed string enum: the value is stored on `posts.audience`.
 */
enum PostAudience: string
{
    case AllMembers = 'all_members';
    case Group = 'group';
}
