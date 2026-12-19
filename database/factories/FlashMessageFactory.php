<?php

namespace Database\Factories;

use App\Enums\PostAudience;
use App\Models\FlashMessage;
use App\Models\Group;
use App\Models\Member;
use App\Support\OrgTime;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlashMessage>
 */
class FlashMessageFactory extends Factory
{
    /**
     * A live All Members message by a fresh Member, ending in 10 days. Use `forGroup()` for a
     * Group message, `ended()` or `expired()` for one no longer live.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'author_id' => Member::factory(),
            'audience' => PostAudience::AllMembers,
            'group_id' => null,
            'body' => '<p>'.fake()->paragraph().'</p>',
            'ends_on' => OrgTime::today()->addDays(10)->toDateString(),
            'ended_at' => null,
        ];
    }

    /** A message to the given Group's Whole Group. */
    public function forGroup(Group $group): static
    {
        return $this->state(fn () => [
            'audience' => PostAudience::Group,
            'group_id' => $group->id,
        ]);
    }

    /** Ended with End now. */
    public function ended(): static
    {
        return $this->state(fn () => ['ended_at' => now()]);
    }

    /** Its end date was yesterday. */
    public function expired(): static
    {
        return $this->state(fn () => ['ends_on' => OrgTime::today()->subDay()->toDateString()]);
    }
}
