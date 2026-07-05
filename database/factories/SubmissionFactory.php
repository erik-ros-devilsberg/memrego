<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => User::factory(),
            'type' => fake()->randomElement(SubmissionType::all()),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'status' => SubmissionStatus::NEW,
        ];
    }

    public function bug(): static
    {
        return $this->state(fn () => ['type' => SubmissionType::BUG]);
    }

    public function feature(): static
    {
        return $this->state(fn () => ['type' => SubmissionType::FEATURE]);
    }
}
