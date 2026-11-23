<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Sprint: Hub CLI.
 *
 * plugins/hub/routes.json lists every agent API route the hub CLI calls. This
 * test holds it against Laravel's route table: an /api/agent/v1 route without a
 * CLI command fails, and so does a manifest entry for a route that no longer
 * exists. The Python side checks that each entry's example command really hits
 * that route. Most agent routes are unnamed, so matching is on method + URI.
 */
class AgentCliRouteManifestTest extends TestCase
{
    /**
     * @return list<array{method: string, uri: string}>
     */
    private function manifest(): array
    {
        $entries = json_decode(file_get_contents(base_path('plugins/hub/routes.json')), true);

        return array_map(fn (array $e) => ['method' => $e['method'], 'uri' => $e['uri']], $entries);
    }

    /**
     * @return list<Route>
     */
    private function agentRoutes(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => str_starts_with($route->uri(), 'api/agent'),
        ));
    }

    public function test_every_agent_route_has_a_cli_command(): void
    {
        $manifest = $this->manifest();

        foreach ($this->agentRoutes() as $route) {
            $covered = collect($manifest)->contains(
                fn (array $e) => $e['uri'] === $route->uri() && in_array($e['method'], $route->methods(), true),
            );

            $this->assertTrue($covered, 'No hub CLI command for '.implode('|', $route->methods()).' '.$route->uri());
        }
    }

    public function test_every_manifest_entry_is_a_live_agent_route(): void
    {
        $routes = $this->agentRoutes();

        foreach ($this->manifest() as $entry) {
            $live = collect($routes)->contains(
                fn (Route $route) => $route->uri() === $entry['uri'] && in_array($entry['method'], $route->methods(), true),
            );

            $this->assertTrue($live, "Manifest entry has no live route: {$entry['method']} {$entry['uri']}");
        }
    }
}
