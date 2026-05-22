<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->projects() as $row) {
            Project::updateOrCreate(
                ['slug' => $row['slug']],
                $row + ['config' => [], 'status' => 'active'],
            );
        }
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function projects(): array
    {
        return [
            ['slug' => 'devilsberg-com',         'name' => 'devilsberg.com',         'kind' => 'brand',   'description' => 'Freelance practice — devilsberg.com.'],
            ['slug' => 'kopplr-werkt',           'name' => 'Kopplr Werkt',           'kind' => 'brand',   'description' => 'Kopplr Werkt brand.'],
            ['slug' => '1m-news',                'name' => '1m.news',                'kind' => 'brand',   'description' => '1m.news brand.'],
            ['slug' => 'crew-craft',             'name' => 'CREW-CRAFT',             'kind' => 'brand',   'description' => 'CREW-CRAFT brand.'],
            ['slug' => 'devilsberg-os',          'name' => 'DevilsbergOS',           'kind' => 'agentic', 'description' => 'First agentic client of the hub.'],
            ['slug' => 'db-content-machine',     'name' => 'db-content-machine',     'kind' => 'agentic', 'description' => 'Content generation agent.'],
            ['slug' => 'dcree',                  'name' => 'dcree',                  'kind' => 'agentic', 'description' => 'Agentic project.'],
            ['slug' => 'sollicitatie-machine',   'name' => 'Sollicitatie Machine',   'kind' => 'agentic', 'description' => 'Job-application agent.'],
        ];
    }
}
