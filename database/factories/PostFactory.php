<?php

namespace Database\Factories;

use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * An All Members Post by a fresh Member. Use `forGroup()` for a Group Post.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'author_id' => Member::factory(),
            'audience' => PostAudience::AllMembers,
            'group_id' => null,
            'title' => fake()->sentence(),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'pinned' => false,
        ];
    }

    /**
     * A Post to the given Group's Whole Group.
     */
    public function forGroup(Group $group): static
    {
        return $this->state(fn () => [
            'audience' => PostAudience::Group,
            'group_id' => $group->id,
        ]);
    }
}
