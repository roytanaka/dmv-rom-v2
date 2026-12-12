<?php

namespace App\Support\Posts;

use App\Models\Member;
use App\Models\Post;
use App\Policies\PostPolicy;

/**
 * The one shape a Post takes on its way to a page (spec #980): the News feed now, and the Post
 * page and a Group's Overview after. Load `author` and `group` before calling. `can` holds the
 * viewer's UI hints from {@see PostPolicy}; the server enforces every write.
 */
final class PostPayload
{
    /**
     * @return array{id: int, title: string, body: string, audience: string, group: array{id: int, name: string, slug: string}|null, author: array{id: int, name: string, photo: string|null}, created_at: mixed, edited_at: mixed, pinned: bool, can: array{update: bool, delete: bool, pin: bool}}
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
                'slug' => $post->group->slug,
            ],
            'author' => [
                'id' => $post->author->id,
                'name' => $post->author->fullName(),
                'photo' => $post->author->photoUrlFor($viewer),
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
}
