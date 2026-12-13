<?php

namespace Database\Factories;

use App\Models\GroupList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GroupList>
 */
class GroupListFactory extends Factory
{
    /**
     * Define the model's default state: a named list with no Groups. Attach Groups with
     * `hasAttached()` or `->groups()->attach()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
        ];
    }
}
