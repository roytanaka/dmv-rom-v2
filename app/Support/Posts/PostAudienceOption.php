<?php

namespace App\Support\Posts;

use App\Enums\PostAudience;
use App\Models\Group;
use InvalidArgumentException;

/**
 * The one shape of a Post Audience as the pages name it (ADR-0040): the composer's Audience
 * picker ({@see PostAudiences::postableBy()}) and the feed's filter chips
 * ({@see FeedFilterOptions}) share it, so their `key`s always match.
 *
 * `key` is the stable value: `all_members`, or `group:<id>` for a Group.
 */
final class PostAudienceOption
{
    /**
     * All Members, or one Group's Whole Group.
     *
     * @return array{key: string, audience: string, group_id: int|null, label: string}
     */
    public static function of(Group|PostAudience $audience): array
    {
        if ($audience instanceof Group) {
            return [
                'key' => 'group:'.$audience->id,
                'audience' => PostAudience::Group->value,
                'group_id' => $audience->id,
                'label' => $audience->name,
            ];
        }

        if ($audience !== PostAudience::AllMembers) {
            throw new InvalidArgumentException('A Group Audience is named by its Group.');
        }

        return [
            'key' => PostAudience::AllMembers->value,
            'audience' => PostAudience::AllMembers->value,
            'group_id' => null,
            'label' => (string) __('audience.all_members'),
        ];
    }
}
