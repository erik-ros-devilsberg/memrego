<?php

namespace Database\Factories;

use App\Models\Milestone;
use App\Models\Roadmap;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Milestone>
 */
class MilestoneFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'roadmap_id' => Roadmap::factory(),
            'position' => fake()->unique()->numberBetween(1, 1_000_000),
            'title' => fake()->sentence(4),
            'description' => null,
            'target_date' => null,
        ];
    }
}
