<?php

namespace Database\Factories;

use App\Models\Favourite;
use App\Models\HandlingObject;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Favourite>
 */
class FavouriteFactory extends Factory
{
    /**
     * Define the model's default state. Adds no like; the poster's own like comes with posting.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'object_id' => HandlingObject::factory(),
            'member_id' => Member::factory(),
            'why' => fake()->sentence(),
        ];
    }
}
