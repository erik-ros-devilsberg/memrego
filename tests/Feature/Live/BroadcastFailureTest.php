<?php

namespace Tests\Feature\Live;

use App\Models\Project;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * A push server that is down never fails a write, and the failure is logged
 * with what it was about, not dropped.
 */
class BroadcastFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_broadcast_is_logged_and_the_write_still_succeeds(): void
    {
        $down = Mockery::mock(Broadcaster::class);
        $down->shouldReceive('broadcast')->andThrow(new BroadcastException('Reverb is down'));
        Broadcast::extend('down', fn () => $down);
        config(['broadcasting.connections.down' => ['driver' => 'down'], 'broadcasting.default' => 'down']);

        Log::spy();
        $project = Project::factory()->create();
        $owner = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $project->users()->attach($owner->id, ['role' => 'product-owner']);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.update', $project), ['name' => 'Renamed'])
            ->assertOk();

        $this->assertSame('Renamed', $project->fresh()->name);
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'Live update not sent')
                && ($context['event'] ?? null) === 'project.changed'
                && str_contains((string) ($context['error'] ?? ''), 'Reverb is down'))
            ->atLeast()->once();
    }
}
