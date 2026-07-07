<?php

use App\Http\Controllers\Api\Agent\SprintController as AgentSprintController;
use App\Http\Controllers\Api\Agent\SubmissionController as AgentSubmissionController;
use App\Http\Controllers\Api\Agent\UserStoryController as AgentUserStoryController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\SprintController;
use App\Http\Controllers\Api\SubmissionController;
use App\Http\Controllers\Api\UserStoryController;
use App\Http\Controllers\Api\WhoamiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Human dashboard API — session (cookie) auth only.
|--------------------------------------------------------------------------
| Personal access tokens are confined to the /api/agent surface below, so
| `authvia:session` rejects any token-bearing request here (story 22 part 2:
| strict separation — even a wildcard admin token cannot reach these routes).
*/
Route::middleware(['auth:sanctum', 'authvia:session'])->group(function () {
    Route::get('/whoami', WhoamiController::class)->name('api.whoami');

    Route::get('/projects', [ProjectController::class, 'index'])->name('api.projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('api.projects.store');
    Route::get('/projects/{project:slug}', [ProjectController::class, 'show'])->name('api.projects.show');
    Route::patch('/projects/{project:slug}', [ProjectController::class, 'update'])->name('api.projects.update');
    Route::delete('/projects/{project:slug}', [ProjectController::class, 'destroy'])->name('api.projects.destroy');

    // Stories nested under a project; the project binds by its slug route key,
    // the story binds by slug scoped to that project's stories() relation.
    Route::apiResource('projects.stories', UserStoryController::class)
        ->scoped(['story' => 'slug']);

    // Sprints nested under a project. Only the actions the story asks for
    // (no destroy) plus the dedicated approve/cancel transitions.
    Route::scopeBindings()->group(function () {
        Route::get('/projects/{project:slug}/sprints', [SprintController::class, 'index']);
        Route::post('/projects/{project:slug}/sprints', [SprintController::class, 'store']);
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'update']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/approve', [SprintController::class, 'approve']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/cancel', [SprintController::class, 'cancel']);

        // Intake submissions nested under a project; {submission} binds by id
        // scoped to the project's submissions() relation. Capture only — no
        // triage (promote/decline) and no destroy.
        Route::get('/projects/{project:slug}/submissions', [SubmissionController::class, 'index']);
        Route::post('/projects/{project:slug}/submissions', [SubmissionController::class, 'store']);
        Route::get('/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'update']);
    });
});

/*
|--------------------------------------------------------------------------
| Agent API — personal-access-token auth only, scoped by token abilities.
|--------------------------------------------------------------------------
| `authvia:token` rejects session/cookie requests (the human SPA cannot
| authenticate here). Each resource route additionally requires the matching
| token ability via the `ability:` middleware, which resolves the {project}
| slug into `project:<slug>:<resource>:<action>`.
*/
Route::prefix('agent')->middleware(['auth:sanctum', 'authvia:token'])->group(function () {
    // Agent equivalent of the human whoami probe: identity + token abilities.
    Route::get('/whoami', WhoamiController::class)->name('api.agent.whoami');

    Route::prefix('projects/{project:slug}')->scopeBindings()->group(function () {
        // Full CRUD on user stories, gated read vs write by token ability.
        Route::get('stories', [AgentUserStoryController::class, 'index'])
            ->middleware('ability:project:stories:read');
        Route::post('stories', [AgentUserStoryController::class, 'store'])
            ->middleware('ability:project:stories:write');
        Route::get('stories/{story:slug}', [AgentUserStoryController::class, 'show'])
            ->middleware('ability:project:stories:read');
        Route::match(['put', 'patch'], 'stories/{story:slug}', [AgentUserStoryController::class, 'update'])
            ->middleware('ability:project:stories:write');
        Route::delete('stories/{story:slug}', [AgentUserStoryController::class, 'destroy'])
            ->middleware('ability:project:stories:write');

        // Full CRUD on submissions. Broader than the human surface: `update`
        // triages (changes status) and `destroy` hard-deletes.
        Route::get('submissions', [AgentSubmissionController::class, 'index'])
            ->middleware('ability:project:submissions:read');
        Route::post('submissions', [AgentSubmissionController::class, 'store'])
            ->middleware('ability:project:submissions:write');
        Route::get('submissions/{submission}', [AgentSubmissionController::class, 'show'])
            ->middleware('ability:project:submissions:read');
        Route::match(['put', 'patch'], 'submissions/{submission}', [AgentSubmissionController::class, 'update'])
            ->middleware('ability:project:submissions:write');
        Route::delete('submissions/{submission}', [AgentSubmissionController::class, 'destroy'])
            ->middleware('ability:project:submissions:write');

        // Full CRUD on sprints. No approve route — approval is human-only, and
        // the write requests reject `status=approved`.
        Route::get('sprints', [AgentSprintController::class, 'index'])
            ->middleware('ability:project:sprints:read');
        Route::post('sprints', [AgentSprintController::class, 'store'])
            ->middleware('ability:project:sprints:write');
        Route::get('sprints/{sprint:slug}', [AgentSprintController::class, 'show'])
            ->middleware('ability:project:sprints:read');
        Route::match(['put', 'patch'], 'sprints/{sprint:slug}', [AgentSprintController::class, 'update'])
            ->middleware('ability:project:sprints:write');
        Route::delete('sprints/{sprint:slug}', [AgentSprintController::class, 'destroy'])
            ->middleware('ability:project:sprints:write');
    });
});
