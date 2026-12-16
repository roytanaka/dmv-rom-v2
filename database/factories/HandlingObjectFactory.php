<?php

namespace Database\Factories;

use App\Enums\ObjectStatus;
use App\Models\Group;
use App\Models\HandlingObject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HandlingObject>
 */
class HandlingObjectFactory extends Factory
{
    /**
     * The model this factory builds — the class is prefixed, so it is named explicitly.
     *
     * @var class-string<HandlingObject>
     */
    protected $model = HandlingObject::class;

    /**
     * Define the model's default state.
     *
     * Wires to a Group with scheduling on, so an Object can be made standalone against a valid
     * owner; pass `group_id` to attach it to an existing Group. Available by default — use
     * {@see unavailable()} or {@see archived()} for the other statuses.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group_id' => Group::factory()->state(['has_scheduling' => true]),
            'name' => fake()->unique()->words(2, true),
            'status' => ObjectStatus::Available,
        ];
    }

    /**
     * An Unavailable Object — out of rotation for a while, still listed, not pickable.
     */
    public function unavailable(): static
    {
        return $this->state(fn () => ['status' => ObjectStatus::Unavailable]);
    }

    /**
     * An Archived Object — off the list, but still naming its old Sign-ups.
     */
    public function archived(): static
    {
        return $this->state(fn () => ['status' => ObjectStatus::Archived]);
    }
}
