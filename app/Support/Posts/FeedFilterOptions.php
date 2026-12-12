<?php

namespace App\Support\Posts;

use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\Member;

/**
 * The News feed's filter chips (spec #980, ticket #984): Everything, All Members, then each
 * Group the viewer reads that has a Post ({@see PostFeed::filterGroups()}). A filter is
 * {@see PostFeed}'s: null (Everything), {@see PostAudience::AllMembers}, or a Group.
 */
final class FeedFilterOptions
{
    /**
     * Every chip for the viewer. `$url` is the feed's URL in the current locale.
     *
     * @return list<array{key: string|null, audience: string|null, group_id: int|null, label: string, href: string}>
     */
    public static function for(Member $viewer, string $url): array
    {
        return [
            self::option(null, $url),
            self::option(PostAudience::AllMembers, $url),
            ...array_map(fn (Group $group) => self::option($group, $url), PostFeed::filterGroups($viewer)),
        ];
    }

    /**
     * One chip: the Audience's {@see PostAudienceOption} (Everything has a null key) and an
     * `href` that opens its first page.
     *
     * @return array{key: string|null, audience: string|null, group_id: int|null, label: string, href: string}
     */
    public static function option(Group|PostAudience|null $filter, string $url): array
    {
        return match (true) {
            $filter === null => [
                'key' => null,
                'audience' => null,
                'group_id' => null,
                'label' => (string) __('news.filter.everything'),
                'href' => $url,
            ],
            $filter instanceof Group => [
                ...PostAudienceOption::of($filter),
                'href' => $url.'?'.http_build_query(['group' => $filter->slug]),
            ],
            default => [
                ...PostAudienceOption::of($filter),
                'href' => $url.'?'.http_build_query(['audience' => $filter->value]),
            ],
        };
    }
}
