<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserStory>
 */
class UserStoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(4);

        return [
            'project_id' => Project::factory(),
            'slug' => Str::slug($title).'-'.fake()->unique()->randomNumber(5),
            'title' => $title,
            'description' => fake()->paragraph(),
            'acceptance_criteria' => '- '.implode("\n- ", fake()->sentences(3)),
            'status' => UserStoryStatus::BACKLOG,
            'created_by' => null,
        ];
    }
}
