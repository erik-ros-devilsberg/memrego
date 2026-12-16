<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Who is calling, unwrapped (no `data`): the user, whether through a session
 * (a human at the dashboard) or a token (an agent), and for a token its
 * abilities, the slugs of the projects it reaches as they are now, and
 * which of them have a human developer send the sprint to review.
 *
 * @mixin User
 */
class WhoamiResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->resource->currentAccessToken();
        $isToken = $token instanceof PersonalAccessToken;
        $projectIds = $isToken ? TokenScope::projectIds($token) : [];
        $reviewedIds = $isToken ? TokenScope::humanReviewedProjectIds($token) : [];

        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'is_admin' => (bool) $this->is_admin,
            // Two-factor is optional; the SPA offers to set it up when off.
            'two_factor' => $this->two_factor_confirmed_at !== null,
            // Light or dark, saved on the account so every device shows it.
            'colour_mode' => $this->colour_mode,
            // The original or Memrego 2027, independent of the colour mode.
            'theme' => $this->theme,
            'auth' => $isToken ? 'token' : 'session',
            'abilities' => array_map(fn (int $id) => 'project:'.$id, $projectIds),
            'projects' => $this->slugs($projectIds),
            // The setting is per project. The single flag is for older hub
            // plugins: on when it is on for any project, or there is none.
            'human_sends_to_review' => $isToken ? ($reviewedIds !== [] || $projectIds === []) : null,
            'human_sends_to_review_on' => $this->slugs($reviewedIds),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function slugs(array $ids): array
    {
        return $ids === [] ? [] : array_values(Project::whereIn('id', $ids)->orderBy('slug')->pluck('slug')->all());
    }
}
