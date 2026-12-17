<?php

namespace App\Support\Posts;

use App\Models\Member;
use App\Models\Post;
use App\Policies\PostPolicy;

/**
 * The shapes a Post takes on its way to a page (spec #980): the full `card` for the News feed and
 * the Post page, and a slim `summary` for a Group's Overview. Load `author` (and `group` for a
 * card) before calling. `can` holds the viewer's UI hints from {@see PostPolicy}; the server
 * enforces every write.
 */
final class PostPayload
{
    /**
     * @return array{id: int, title: string, body: string, audience: string, group: array{id: int, name: string, label: string, slug: string}|null, author: array{id: int|null, name: string, photo: string|null}, created_at: mixed, edited_at: mixed, pinned: bool, can: array{update: bool, delete: bool, pin: bool}}
     */
    public static function card(Post $post, Member $viewer): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'body' => $post->body,
            'audience' => $post->audience->value,
            'group' => $post->group === null ? null : [
                'id' => $post->group->id,
                'name' => $post->group->name,
                // Program-qualified, as on the Audience picker and feed chips: "Visitor
                // Wayfinders › Shadow Shift", so a sub-group is never mistaken for another.
                'label' => PostAudienceOption::groupLabel($post->group),
                'slug' => $post->group->slug,
            ],
            'author' => [
                'id' => $post->author?->id,
                'name' => self::authorName($post),
                'photo' => $post->author?->photoUrlFor($viewer),
            ],
            'created_at' => $post->created_at,
            'edited_at' => $post->edited_at,
            'pinned' => $post->pinned,
            'can' => [
                'update' => $viewer->can('update', $post),
                'delete' => $viewer->can('delete', $post),
                'pin' => $viewer->can('pin', $post),
            ],
        ];
    }

    /**
     * The headline of a Post, for a Group's Overview (#987): what the list shows and links.
     *
     * @return array{id: int, title: string, author: array{name: string}, created_at: mixed, edited_at: mixed}
     */
    public static function summary(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'author' => ['name' => self::authorName($post)],
            'created_at' => $post->created_at,
            'edited_at' => $post->edited_at,
        ];
    }

    /**
     * The byline name: the author's, or the DMV's for a Post with no author (a Legacy News item
     * that named nobody, #1128).
     */
    private static function authorName(Post $post): string
    {
        return $post->author?->fullName() ?? __('news.dmv_author');
    }
}
